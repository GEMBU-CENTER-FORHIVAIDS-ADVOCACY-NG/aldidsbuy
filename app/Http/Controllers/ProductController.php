<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ShopAccess;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\StockLevel;
use App\Models\Unit;
use App\Services\ProductImageOptimizer;
use App\ShopContext;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductController extends Controller
{
    use ShopAccess;

    public function __construct(private ProductImageOptimizer $images) {}

    public function index(Request $request): Response
    {
        $shop = $this->shop($request);
        $this->ensureCanViewProducts($request);
        $query = Product::query()->with(['category', 'brand', 'unit', 'stockLevel'])->where('shop_id', $shop->id);
        if ($request->filled('search')) {
            $query->search($request->input('search'));
        }
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }
        if ($request->input('active') === '0') {
            $query->where('is_active', false);
        } elseif ($request->input('active') === '1') {
            $query->where('is_active', true);
        }
        if ($request->boolean('low_stock')) {
            $query->whereHas('stockLevel', fn ($q) => $q->whereColumn('stock_levels.quantity', '<=', 'products.reorder_level'));
        }
        $sort = in_array($request->input('sort'), ['name', 'selling_price', 'cost_price'], true)
            ? $request->input('sort') : 'name';
        $query->orderBy($sort);

        // Grand totals across the whole filtered set (not just the current page).
        $filteredIds = (clone $query)->pluck('products.id');
        $stockTotals = StockLevel::withoutGlobalScope('shop')
            ->where('stock_levels.shop_id', $shop->id)
            ->whereIn('stock_levels.product_id', $filteredIds)
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->selectRaw('coalesce(sum(case when products.track_stock then stock_levels.quantity else 0 end), 0) as total_quantity,
                coalesce(sum(case when products.track_stock then stock_levels.quantity * products.cost_price else 0 end), 0) as cost_value,
                coalesce(sum(case when products.track_stock then stock_levels.quantity * products.selling_price else 0 end), 0) as selling_value')
            ->first();

        $products = $query->paginate($request->integer('per_page', 20))->withQueryString();

        return Inertia::render('products/index', [
            'products' => $products,
            'totals' => [
                'product_count' => $filteredIds->count(),
                'total_quantity' => (float) $stockTotals->total_quantity,
                'cost_value' => (int) round((float) $stockTotals->cost_value),
                'selling_value' => (int) round((float) $stockTotals->selling_value),
            ],
            'filters' => $request->only(['search', 'category_id', 'active', 'low_stock', 'sort']),
            'categories' => Category::query()->where('shop_id', $shop->id)->orderBy('name')->get(['id', 'name']),
            'canManage' => $this->can($request, 'products.manage'),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->ensureShopPermission($request, 'products.manage');

        return Inertia::render('products/form', ['product' => null] + $this->formOptions());
    }

    public function edit(Request $request, Product $product): Response
    {
        $this->ensureShopPermission($request, 'products.manage');
        abort_unless($product->shop_id === $this->shop($request)->id, 404);
        $product->load(['barcodes']);

        return Inertia::render('products/form', ['product' => $product] + $this->formOptions());
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'products.manage');
        $data = $this->validateProduct($request);
        $shop = $this->shop($request);

        $product = $this->saveProduct($request, null, $data, $shop->id);

        return redirect()->route('products.index')->with('success', "Product {$product->name} created.");
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $this->ensureShopPermission($request, 'products.manage');
        abort_unless($product->shop_id === $this->shop($request)->id, 404);
        $data = $this->validateProduct($request, $product);
        $this->saveProduct($request, $product, $data, $product->shop_id);

        return redirect()->route('products.index')->with('success', 'Product updated.');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $this->ensureShopPermission($request, 'products.manage');
        abort_unless($product->shop_id === $this->shop($request)->id, 404);
        $product->delete(); // soft delete: history & audit preserved
        Audit::log('product.deleted', $product, $this->user($request));

        return redirect()->route('products.index')->with('success', 'Product deleted.');
    }

    /** JSON search for POS (global shop scope already applied). */
    public function search(Request $request): JsonResponse
    {
        $this->ensureCanViewProducts($request);
        $term = trim((string) $request->input('q', ''));
        $products = Product::query()->with(['stockLevel', 'unit'])->where('is_active', true)
            ->when($term !== '', fn ($q) => $q->search($term))
            ->orderBy('name')->limit($request->integer('limit', 30))->get()
            ->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'barcode' => $p->barcode,
                'image_path' => $p->image_path,
                'selling_price' => $p->selling_price, 'cost_price' => $p->cost_price,
                'tax_rate_bps' => $p->tax_rate_bps, 'track_stock' => $p->track_stock,
                'quantity' => (float) ($p->stockLevel?->quantity ?? 0),
                'unit' => $p->unit?->name,
            ]);

        return response()->json(['data' => $products]);
    }

    public function generateBarcode(Request $request): JsonResponse
    {
        return response()->json([
            'barcode' => Product::generateBarcode($this->shop($request)->id),
            'sku' => Product::generateSku($this->shop($request)->id),
        ]);
    }

    public function importPage(Request $request): Response
    {
        $this->ensureShopPermission($request, 'products.manage');

        return Inertia::render('products/import', [
            'report' => session('import_report'),
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'products.manage');
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);
        $shopId = $this->shop($request)->id;
        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $header = array_map(fn ($h) => strtolower(trim($h)), fgetcsv($handle) ?: []);
        $imported = 0;
        $errors = [];
        $rowNo = 1;
        while (($row = fgetcsv($handle)) !== false) {
            $rowNo++;
            if (count(array_filter($row)) === 0) {
                continue;
            }
            $data = array_combine($header, array_pad($row, count($header), null)) ?: [];
            try {
                DB::transaction(function () use ($data, $shopId, &$imported, &$errors) {
                    $name = trim((string) ($data['name'] ?? ''));
                    if ($name === '') {
                        throw new \DomainException('name is required');
                    }
                    $sku = trim((string) ($data['sku'] ?? '')) ?: Product::generateSku($shopId);
                    if (Product::withoutGlobalScope('shop')->where('shop_id', $shopId)->where('sku', $sku)->exists()) {
                        throw new \DomainException("duplicate SKU {$sku}");
                    }
                    $barcode = trim((string) ($data['barcode'] ?? '')) ?: null;
                    if ($barcode && Product::withoutGlobalScope('shop')->where('shop_id', $shopId)->where('barcode', $barcode)->exists()) {
                        throw new \DomainException("duplicate barcode {$barcode}");
                    }
                    Product::withoutGlobalScope('shop')->create([
                        'shop_id' => $shopId, 'name' => $name, 'sku' => $sku, 'barcode' => $barcode,
                        'category_id' => $this->lookupId(Category::class, $shopId, $data['category'] ?? null),
                        'brand_id' => $this->lookupId(Brand::class, $shopId, $data['brand'] ?? null),
                        'unit_id' => $this->lookupId(Unit::class, $shopId, $data['unit'] ?? null),
                        'cost_price' => isset($data['cost_price']) ? Money::parse((string) $data['cost_price']) : 0,
                        'selling_price' => isset($data['selling_price']) ? Money::parse((string) $data['selling_price']) : 0,
                        'tax_rate_bps' => isset($data['tax_rate']) ? (int) round(((float) $data['tax_rate']) * 100) : 750,
                        'reorder_level' => (float) ($data['reorder_level'] ?? 0),
                        'is_active' => true, 'track_stock' => true,
                    ]);
                    $imported++;
                });
            } catch (\Throwable $e) {
                $errors[] = ['row' => $rowNo, 'error' => $e->getMessage()];
            }
        }
        fclose($handle);

        return redirect()->route('products.import')->with('import_report', [
            'imported' => $imported, 'errors' => $errors,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->ensureShopPermission($request, 'products.manage');
        $shopId = $this->shop($request)->id;
        $products = Product::query()->with(['category', 'brand', 'unit'])->where('shop_id', $shopId)->orderBy('name')->get();

        return response()->streamDownload(function () use ($products) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['name', 'sku', 'barcode', 'category', 'brand', 'unit', 'cost_price', 'selling_price', 'tax_rate', 'reorder_level']);
            foreach ($products as $p) {
                fputcsv($out, [
                    $p->name, $p->sku, $p->barcode, $p->category?->name, $p->brand?->name, $p->unit?->name,
                    number_format($p->cost_price / 100, 2, '.', ''), number_format($p->selling_price / 100, 2, '.', ''),
                    number_format($p->tax_rate_bps / 100, 2, '.', ''), $p->reorder_level,
                ]);
            }
            fclose($out);
        }, 'products.csv', ['Content-Type' => 'text/csv']);
    }

    public function sampleCsv(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['name', 'sku', 'barcode', 'category', 'brand', 'unit', 'cost_price', 'selling_price', 'tax_rate', 'reorder_level']);
            fputcsv($out, ['Example Rice 5kg', 'RICE5', '1234567890128', 'Groceries', 'ExampleBrand', 'piece', '3500.00', '4200.00', '7.5', '10']);
            fclose($out);
        }, 'products-sample.csv', ['Content-Type' => 'text/csv']);
    }

    private function formOptions(): array
    {
        $shopId = app(ShopContext::class)->id();

        return [
            'categories' => Category::withoutGlobalScope('shop')->where('shop_id', $shopId)->orderBy('name')->get(['id', 'name', 'parent_id']),
            'brands' => Brand::withoutGlobalScope('shop')->where('shop_id', $shopId)->orderBy('name')->get(['id', 'name']),
            'units' => Unit::withoutGlobalScope('shop')->where('shop_id', $shopId)->orderBy('name')->get(['id', 'name', 'symbol', 'base_unit_id', 'conversion_factor']),
            'defaultTaxBps' => $this->shop(request())->tax_rate_bps,
        ];
    }

    private function ensureCanViewProducts(Request $request): void
    {
        abort_unless($this->can($request, 'products.view') || $this->can($request, 'products.manage'), 403);
    }

    private function validateProduct(Request $request, ?Product $product = null): array
    {
        $shopId = $this->shop($request)->id;

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:64',
                Rule::unique('products', 'sku')->where('shop_id', $shopId)->ignore($product?->id)],
            'barcode' => ['nullable', 'string', 'max:64',
                Rule::unique('products', 'barcode')->where('shop_id', $shopId)->ignore($product?->id)],
            'category_id' => ['nullable', Rule::exists('categories', 'id')->where('shop_id', $shopId)],
            'brand_id' => ['nullable', Rule::exists('brands', 'id')->where('shop_id', $shopId)],
            'unit_id' => ['nullable', Rule::exists('units', 'id')->where('shop_id', $shopId)],
            'cost_price' => ['required', 'integer', 'min:0'], // minor units
            'selling_price' => ['required', 'integer', 'min:0'],
            'tax_rate_bps' => ['required', 'integer', 'min:0', 'max:10000'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['required', 'boolean'],
            'track_stock' => ['required', 'boolean'],
            'image' => ['nullable', 'image', 'max:4096'],
            'barcodes' => ['nullable', 'array'],
            'barcodes.*' => ['string', 'max:64'],
        ]);
    }

    private function saveProduct(Request $request, ?Product $product, array $data, int $shopId): Product
    {
        $barcodes = $data['barcodes'] ?? [];
        unset($data['barcodes'], $data['image']);
        $data['shop_id'] = $shopId;
        if ($request->hasFile('image')) {
            $oldPath = $product?->image_path;
            // Resize (max 800px) + WebP-encode for fast POS/list loading.
            $data['image_path'] = $this->images->store($request->file('image'), $shopId);
            if ($oldPath && $oldPath !== $data['image_path']) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        $product = $product ? tap($product)->update($data) : Product::withoutGlobalScope('shop')->create($data);

        // Extra barcodes: replace set (primary barcode stays on products.barcode).
        ProductBarcode::withoutGlobalScope('shop')->where('product_id', $product->id)->delete();
        foreach (array_unique(array_filter($barcodes)) as $barcode) {
            if ($barcode !== $product->barcode) {
                ProductBarcode::withoutGlobalScope('shop')->create([
                    'shop_id' => $shopId, 'product_id' => $product->id, 'barcode' => $barcode,
                ]);
            }
        }
        Audit::log($product->wasRecentlyCreated ? 'product.created' : 'product.updated', $product, $this->user($request));

        return $product;
    }

    private function lookupId(string $model, int $shopId, mixed $name): ?int
    {
        $name = trim((string) ($name ?? ''));
        if ($name === '') {
            return null;
        }
        $record = $model::withoutGlobalScope('shop')->firstOrCreate(
            ['shop_id' => $shopId, 'name' => $name],
        );

        return $record->id;
    }
}
