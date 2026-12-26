<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Inventory\StoreInventoryUnitRequest;
use App\Http\Requests\Modules\Inventory\StoreProductCategoryRequest;
use App\Http\Requests\Modules\Inventory\StoreProductRequest;
use App\Http\Requests\Modules\Inventory\UpdateInventoryUnitRequest;
use App\Http\Requests\Modules\Inventory\UpdateProductCategoryRequest;
use App\Http\Requests\Modules\Inventory\UpdateProductRequest;
use App\Models\Modules\Inventory\Models\InventoryUnit;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\ProductCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function store(StoreProductRequest $request, TenantContext $context): RedirectResponse
    {
        $data = $request->validated();
        $category = isset($data['product_category_id'])
            ? ProductCategory::query()->where('status', 'active')->findOrFail($data['product_category_id'])
            : null;
        $unit = InventoryUnit::query()->where('status', 'active')->findOrFail($data['inventory_unit_id']);

        Product::query()->create([
            'tenant_id' => $context->tenantId(),
            'product_category_id' => $category?->getKey(),
            'inventory_unit_id' => $unit->getKey(),
            'name' => $data['name'],
            'sku' => strtoupper($data['sku']),
            'barcode' => ! isset($data['barcode']) || trim($data['barcode']) === '' ? null : trim($data['barcode']),
            'purchase_price_idr' => $data['purchase_price_idr'],
            'selling_price_idr' => $data['selling_price_idr'],
            'tax_rate_basis_points' => $data['tax_rate_basis_points'] ?? 0,
            'status' => 'active',
        ]);

        return back()->with('success', 'Produk berhasil ditambahkan.');
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->validated();
        $product->fill([
            'product_category_id' => $data['product_category_id'] ?? null,
            'inventory_unit_id' => $data['inventory_unit_id'],
            'name' => $data['name'],
            'sku' => strtoupper($data['sku']),
            'barcode' => ! isset($data['barcode']) || trim($data['barcode']) === '' ? null : trim($data['barcode']),
            'purchase_price_idr' => $data['purchase_price_idr'],
            'selling_price_idr' => $data['selling_price_idr'],
            'tax_rate_basis_points' => $data['tax_rate_basis_points'] ?? $product->tax_rate_basis_points,
        ])->save();

        return back()->with('success', 'Produk berhasil diperbarui.');
    }

    public function archive(Product $product): RedirectResponse
    {
        Gate::authorize('tenant.permission', 'inventory.products.manage');
        $product->update(['status' => 'inactive']);

        return back()->with('success', 'Produk dinonaktifkan dan histori stok tetap disimpan.');
    }

    public function storeCategory(StoreProductCategoryRequest $request, TenantContext $context): RedirectResponse
    {
        $data = $request->validated();
        $slug = Str::slug(($data['slug'] ?? '') ?: $data['name']);

        if ($slug === '') {
            throw ValidationException::withMessages(['slug' => 'Nama kategori harus menghasilkan slug yang valid.']);
        }

        ProductCategory::query()->create([
            'tenant_id' => $context->tenantId(),
            'name' => $data['name'],
            'slug' => $slug,
            'status' => 'active',
        ]);

        return back()->with('success', 'Kategori produk berhasil ditambahkan.');
    }

    public function updateCategory(UpdateProductCategoryRequest $request): RedirectResponse
    {
        $record = ProductCategory::query()->findOrFail($request->route('category'));
        $data = $request->validated();
        $slug = Str::slug($data['slug']);

        if ($slug === '') {
            throw ValidationException::withMessages(['slug' => 'Slug kategori harus valid.']);
        }

        $record->update(['name' => $data['name'], 'slug' => $slug]);

        return back()->with('success', 'Kategori produk diperbarui.');
    }

    public function archiveCategory(Request $request): RedirectResponse
    {
        Gate::authorize('tenant.permission', 'inventory.products.manage');
        ProductCategory::query()->findOrFail($request->route('category'))->update(['status' => 'inactive']);

        return back()->with('success', 'Kategori dinonaktifkan. Histori produk tetap tersimpan.');
    }

    public function storeUnit(StoreInventoryUnitRequest $request, TenantContext $context): RedirectResponse
    {
        $data = $request->validated();
        InventoryUnit::query()->create([
            'tenant_id' => $context->tenantId(),
            'code' => strtoupper($data['code']),
            'name' => $data['name'],
            'decimal_places' => $data['decimal_places'],
            'status' => 'active',
        ]);

        return back()->with('success', 'Satuan produk berhasil ditambahkan.');
    }

    public function updateUnit(UpdateInventoryUnitRequest $request): RedirectResponse
    {
        $record = InventoryUnit::query()->findOrFail($request->route('unit'));
        $data = $request->validated();

        if ((int) $data['decimal_places'] !== $record->decimal_places && $record->products()->exists()) {
            throw ValidationException::withMessages(['decimal_places' => 'Presisi tidak dapat diubah setelah satuan dipakai produk.']);
        }

        $record->update([
            'code' => strtoupper($data['code']),
            'name' => $data['name'],
            'decimal_places' => $data['decimal_places'],
        ]);

        return back()->with('success', 'Satuan persediaan diperbarui.');
    }

    public function archiveUnit(Request $request): RedirectResponse
    {
        Gate::authorize('tenant.permission', 'inventory.products.manage');
        $record = InventoryUnit::query()->findOrFail($request->route('unit'));

        if ($record->products()->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['unit' => 'Nonaktifkan atau ubah satuan pada produk aktif terlebih dahulu.']);
        }

        $record->update(['status' => 'inactive']);

        return back()->with('success', 'Satuan persediaan dinonaktifkan.');
    }
}
