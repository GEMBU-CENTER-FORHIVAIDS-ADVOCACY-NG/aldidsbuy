<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ShopAccess;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Unit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    use ShopAccess;

    public function index(Request $request): Response
    {
        $shopId = $this->shop($request)->id;

        return Inertia::render('catalog/index', [
            'categories' => Category::withoutGlobalScope('shop')->where('shop_id', $shopId)
                ->withCount('products')->orderBy('name')->get(),
            'brands' => Brand::withoutGlobalScope('shop')->where('shop_id', $shopId)
                ->withCount('products')->orderBy('name')->get(),
            'units' => Unit::withoutGlobalScope('shop')->where('shop_id', $shopId)
                ->withCount('products')->orderBy('name')->get(),
            'canManage' => $this->can($request, 'catalog.manage'),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'catalog.manage');
        $shopId = $this->shop($request)->id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('categories')->where('shop_id', $shopId)],
            'parent_id' => ['nullable', Rule::exists('categories', 'id')->where('shop_id', $shopId)],
        ]);
        Category::withoutGlobalScope('shop')->create($data + ['shop_id' => $shopId]);

        return back()->with('success', 'Category created.');
    }

    public function destroyCategory(Request $request, Category $category): RedirectResponse
    {
        $this->ensureShopPermission($request, 'catalog.manage');
        abort_unless($category->shop_id === $this->shop($request)->id, 404);
        $category->delete();

        return back()->with('success', 'Category deleted.');
    }

    public function storeBrand(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'catalog.manage');
        $shopId = $this->shop($request)->id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('brands')->where('shop_id', $shopId)],
        ]);
        Brand::withoutGlobalScope('shop')->create($data + ['shop_id' => $shopId]);

        return back()->with('success', 'Brand created.');
    }

    public function destroyBrand(Request $request, Brand $brand): RedirectResponse
    {
        $this->ensureShopPermission($request, 'catalog.manage');
        abort_unless($brand->shop_id === $this->shop($request)->id, 404);
        $brand->delete();

        return back()->with('success', 'Brand deleted.');
    }

    public function storeUnit(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'catalog.manage');
        $shopId = $this->shop($request)->id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('units')->where('shop_id', $shopId)],
            'symbol' => ['nullable', 'string', 'max:16'],
            'base_unit_id' => ['nullable', Rule::exists('units', 'id')->where('shop_id', $shopId)],
            'conversion_factor' => ['nullable', 'integer', 'min:1'],
        ]);
        $data['conversion_factor'] ??= 1;
        Unit::withoutGlobalScope('shop')->create($data + ['shop_id' => $shopId]);

        return back()->with('success', 'Unit created.');
    }

    public function destroyUnit(Request $request, Unit $unit): RedirectResponse
    {
        $this->ensureShopPermission($request, 'catalog.manage');
        abort_unless($unit->shop_id === $this->shop($request)->id, 404);
        $unit->delete();

        return back()->with('success', 'Unit deleted.');
    }
}
