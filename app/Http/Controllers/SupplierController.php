<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ShopAccess;
use App\Models\Supplier;
use App\Models\SupplierBill;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    use ShopAccess;

    public function index(Request $request): Response
    {
        $shopId = $this->shop($request)->id;
        $suppliers = Supplier::query()->where('shop_id', $shopId)
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%'.$request->input('search').'%'))
            ->withSum('bills as outstanding', 'due_amount')
            ->orderBy('name')->paginate($request->integer('per_page', 20))->withQueryString();

        $filteredIds = Supplier::query()->where('shop_id', $shopId)
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%'.$request->input('search').'%'))
            ->pluck('id');

        return Inertia::render('suppliers/index', [
            'suppliers' => $suppliers,
            'totals' => [
                'count' => $filteredIds->count(),
                'outstanding' => (int) SupplierBill::withoutGlobalScope('shop')
                    ->where('shop_id', $shopId)->whereIn('supplier_id', $filteredIds)->sum('due_amount'),
            ],
            'canManage' => $this->can($request, 'suppliers.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'suppliers.manage');
        $shopId = $this->shop($request)->id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('suppliers')->where('shop_id', $shopId)],
            'phone' => ['nullable', 'string', 'max:64'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'],
        ]);
        Supplier::withoutGlobalScope('shop')->create($data + ['shop_id' => $shopId, 'payment_terms_days' => $data['payment_terms_days'] ?? 30]);

        return redirect()->route('suppliers.index')->with('success', 'Supplier created.');
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $this->ensureShopPermission($request, 'suppliers.manage');
        abort_unless($supplier->shop_id === $this->shop($request)->id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255',
                Rule::unique('suppliers')->where('shop_id', $supplier->shop_id)->ignore($supplier->id)],
            'phone' => ['nullable', 'string', 'max:64'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $supplier->update($data);

        return redirect()->route('suppliers.index')->with('success', 'Supplier updated.');
    }

    public function show(Request $request, Supplier $supplier): Response
    {
        abort_unless($supplier->shop_id === $this->shop($request)->id, 404);
        $supplier->load(['bills' => fn ($q) => $q->latest(), 'payments' => fn ($q) => $q->latest('paid_at')]);

        return Inertia::render('suppliers/show', [
            'supplier' => array_merge($supplier->toArray(), [
                'balance_owed' => (int) SupplierBill::withoutGlobalScope('shop')
                    ->where('supplier_id', $supplier->id)->sum('due_amount'),
            ]),
        ]);
    }

    public function destroy(Request $request, Supplier $supplier): RedirectResponse
    {
        $this->ensureShopPermission($request, 'suppliers.manage');
        abort_unless($supplier->shop_id === $this->shop($request)->id, 404);
        $supplier->delete();

        return redirect()->route('suppliers.index')->with('success', 'Supplier deleted.');
    }
}
