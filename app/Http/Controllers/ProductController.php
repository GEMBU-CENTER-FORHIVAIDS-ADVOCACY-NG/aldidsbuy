<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ShopAccess;
use App\Jobs\ImportProducts;
use App\Models\Brand;
use App\Models\Category;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\Unit;
use App\Services\ProductImageOptimizer;
use App\ShopContext;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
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
        $product->load(['barcodes', 'variants', 'priceTiers']);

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
        $products = Product::query()->with(['stockLevel', 'unit', 'variants', 'priceTiers'])->where('is_active', true)
            ->when($term !== '', fn ($q) => $q->search($term))
            ->orderBy('name')->limit($request->integer('limit', 30))->get()
            ->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'barcode' => $p->barcode,
                'image_path' => $p->image_path,
                'selling_price' => $p->selling_price, 'cost_price' => $p->cost_price,
                'tax_rate_bps' => $p->tax_rate_bps, 'track_stock' => $p->track_stock,
                'quantity' => (float) ($p->stockLevel?->quantity ?? 0),
                'unit' => $p->unit?->name,
                'variants' => $p->variants->map(fn ($v) => [
                    'id' => $v->id, 'name' => $v->name, 'sku' => $v->sku,
                    'selling_price' => $v->selling_price, 'cost_price' => $v->cost_price,
                ])->values(),
                'price_tiers' => $p->priceTiers->map(fn ($t) => [
                    'id' => $t->id, 'name' => $t->name,
                    'min_quantity' => (float) $t->min_quantity, 'price' => $t->price,
                ])->values(),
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
        $report = Cache::get(ImportProducts::cacheKeyFor($this->user($request)->id, $this->shop($request)->id))
            ?? session('import_report');
        $queued = (bool) session('import_queued', false)
            || in_array($report['status'] ?? null, ['queued', 'processing'], true);

        return Inertia::render('products/import', [
            'report' => $report,
            'queued' => $queued,
            'importToken' => $report['token'] ?? session('import_token'),
        ]);
    }

    /** Polled by React while the import job runs: queued -> processing -> done|failed. */
    public function importStatus(Request $request): JsonResponse
    {
        $this->ensureShopPermission($request, 'products.manage');
        $report = Cache::get(ImportProducts::cacheKeyFor($this->user($request)->id, $this->shop($request)->id));

        return response()->json([
            'status' => $report['status'] ?? 'pending',
            'report' => $report,
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'products.manage');
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);
        $shopId = $this->shop($request)->id;
        $userId = $this->user($request)->id;
        $token = (string) Str::uuid();

        $path = $request->file('file')->storeAs(
            "imports/{$shopId}",
            $userId.'-'.Str::random(10).'.csv',
            'local',
        );
        // Seed the pollable status row before dispatch so React sees `queued` instantly.
        Cache::put(ImportProducts::cacheKeyFor($userId, $shopId), [
            'status' => 'queued', 'token' => $token, 'imported' => 0, 'errors' => [], 'processed' => 0,
            'updated_at' => now()->toIso8601String(),
        ], now()->addHour());
        ImportProducts::dispatch($shopId, $userId, $path, $token);

        return redirect()->route('products.import')
            ->with('import_queued', true)
            ->with('import_token', $token);
    }

    public function export(Request $request): mixed
    {
        $this->ensureShopPermission($request, 'products.manage');
        $shopId = $this->shop($request)->id;
        $products = Product::query()->with(['category', 'brand', 'unit'])->where('shop_id', $shopId)->orderBy('name')->get();

        $header = ['name', 'sku', 'barcode', 'category', 'brand', 'unit', 'cost_price', 'selling_price', 'tax_rate', 'reorder_level'];
        $rows = $products->map(fn ($p) => [
            $p->name, $p->sku, $p->barcode, $p->category?->name, $p->brand?->name, $p->unit?->name,
            number_format($p->cost_price / 100, 2, '.', ''), number_format($p->selling_price / 100, 2, '.', ''),
            number_format($p->tax_rate_bps / 100, 2, '.', ''), $p->reorder_level,
        ])->all();

        if ($request->query('format') === 'xlsx') {
            $writer = new Writer;
            $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
            $writer->openToFile($tmp);
            $writer->addRow(Row::fromValues($header));
            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues(array_map(fn ($v) => $v ?? '', $row)));
            }
            $writer->close();

            return response()->download($tmp, 'products.xlsx')->deleteFileAfterSend(true);
        }

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, $row);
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

    /** Reject 12/13-digit codes with a bad UPC-A/EAN-13 check digit (scanners would reject them too). */
    private function barcodeChecksumRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (is_string($value) && $value !== '' && ! Product::hasValidBarcodeChecksum($value)) {
                $fail('The :attribute is a 12/13-digit number with an invalid check digit — scanners will reject it.');
            }
        };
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
                Rule::unique('products', 'barcode')->where('shop_id', $shopId)->ignore($product?->id),
                $this->barcodeChecksumRule()],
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
            'barcodes.*' => ['string', 'max:64', $this->barcodeChecksumRule()],
            'variants' => ['nullable', 'array'],
            'variants.*.name' => ['nullable', 'string', 'max:255'],
            'variants.*.sku' => ['nullable', 'string', 'max:64'],
            'variants.*.selling_price' => ['nullable', 'integer', 'min:0'],
            'variants.*.cost_price' => ['nullable', 'integer', 'min:0'],
            'price_tiers' => ['nullable', 'array'],
            'price_tiers.*.name' => ['nullable', 'string', 'max:255'],
            'price_tiers.*.price' => ['nullable', 'integer', 'min:0'],
            'price_tiers.*.min_quantity' => ['nullable', 'numeric', 'min:0'],
        ]);
    }

    private function saveProduct(Request $request, ?Product $product, array $data, int $shopId): Product
    {
        $barcodes = $data['barcodes'] ?? [];
        $variants = $data['variants'] ?? null;
        $priceTiers = $data['price_tiers'] ?? null;
        unset($data['barcodes'], $data['image'], $data['variants'], $data['price_tiers']);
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
        // Variants & price tiers: replace the whole set when submitted.
        if ($variants !== null) {
            ProductVariant::withoutGlobalScope('shop')->where('product_id', $product->id)->delete();
            foreach ($variants as $variant) {
                if (trim((string) ($variant['name'] ?? '')) === '') {
                    continue;
                }
                ProductVariant::withoutGlobalScope('shop')->create([
                    'shop_id' => $shopId, 'product_id' => $product->id,
                    'name' => $variant['name'], 'sku' => $variant['sku'] ?? null,
                    'selling_price' => (int) ($variant['selling_price'] ?? 0),
                    'cost_price' => (int) ($variant['cost_price'] ?? 0),
                ]);
            }
        }
        if ($priceTiers !== null) {
            PriceTier::withoutGlobalScope('shop')->where('product_id', $product->id)->delete();
            foreach ($priceTiers as $tier) {
                if (trim((string) ($tier['name'] ?? '')) === '') {
                    continue;
                }
                PriceTier::withoutGlobalScope('shop')->create([
                    'shop_id' => $shopId, 'product_id' => $product->id,
                    'name' => $tier['name'], 'price' => (int) ($tier['price'] ?? 0),
                    'min_quantity' => (float) ($tier['min_quantity'] ?? 1),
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
