<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { index as inventoryIndex } from '@/routes/tenant/branches/inventory';
import {
    store as storeProduct,
    update as updateProduct,
    archive as archiveProduct,
} from '@/routes/tenant/branches/inventory/products';
import { store as storeCategory } from '@/routes/tenant/branches/inventory/categories';
import categoryRoutes from '@/routes/tenant/branches/inventory/categories';
import { store as storeUnit } from '@/routes/tenant/branches/inventory/units';
import unitRoutes from '@/routes/tenant/branches/inventory/units';
import { store as storeWarehouse } from '@/routes/tenant/branches/inventory/warehouses';
import warehouseRoutes from '@/routes/tenant/branches/inventory/warehouses';
import { store as storeDocument } from '@/routes/tenant/branches/inventory/documents';
import { store as storeThreshold } from '@/routes/tenant/branches/inventory/thresholds';
import { importMethod as importProducts } from '@/routes/tenant/branches/inventory/products';
import inventoryProductRoutes from '@/routes/tenant/branches/inventory/products';
import { index as controlsIndex } from '@/routes/tenant/branches/inventory/controls';
import { index as reportsIndex } from '@/routes/tenant/branches/inventory/reports';
import { index as transfersIndex } from '@/routes/tenant/branches/inventory/transfers';
import { dashboard as tenantInventoryDashboard } from '@/routes/tenant/inventory';

interface Product {
    id: number;
    name: string;
    sku: string;
    barcode: string | null;
    category: string | null;
    unit: string;
    unitCode: string;
    decimalPlaces: number;
    purchasePriceIdr: number;
    sellingPriceIdr: number;
    taxRateBasisPoints: number;
    stockQuantity: string;
    status: string;
}
interface Paginator<T> {
    data: T[];
    current_page: number;
    last_page: number;
    links: { url: string | null; label: string; active: boolean }[];
}
interface Warehouse {
    id: number;
    code: string;
    name: string;
    isDefault: boolean;
    status: string;
}
interface BranchMember {
    id: number;
    name: string;
}
interface WarehouseAssignment {
    warehouseId: number;
    membershipId: number;
    name: string;
}
interface Movement {
    id: number;
    product: string;
    sku: string;
    warehouse: string;
    type: string;
    direction: string;
    quantity: string;
    balanceAfter: string;
    reference: string | null;
    actor: string;
    postedAt: string;
}
interface CsvPreview {
    created: number;
    total: number;
    errors: string[];
    preview: {
        line: number;
        name: string;
        sku: string;
        unit_code: string;
        selling_price_idr: string;
    }[];
}
const props = defineProps<{
    tenant: { slug: string; name: string };
    branch: { slug: string; name: string };
    inventoryNavigation: {
        controls: boolean;
        reports: boolean;
        transfers: boolean;
        multiOutletDashboard: boolean;
    };
    search: string;
    filters: { warehouseId: number | null; productId: number | null };
    products: Paginator<Product>;
    categories: { id: number; name: string; slug: string }[];
    allCategories: { id: number; name: string; slug: string; status: string }[];
    units: { id: number; code: string; name: string; decimal_places: number }[];
    allUnits: {
        id: number;
        code: string;
        name: string;
        decimal_places: number;
        status: string;
    }[];
    warehouses: Warehouse[];
    branchMembers: BranchMember[];
    warehouseAssignments: WarehouseAssignment[];
    lowStock: {
        product: string;
        sku: string;
        warehouse: string;
        quantity: string;
        minimumQuantity: string;
    }[];
    recentMovements: Movement[];
    csvPreview: CsvPreview | null;
}>();
const productForm = useForm({
    name: '',
    sku: '',
    barcode: '',
    product_category_id: '',
    inventory_unit_id: '',
    purchase_price_idr: 0,
    selling_price_idr: 0,
    tax_rate_basis_points: 0,
});
const categoryForm = useForm({ name: '', slug: '' });
const unitForm = useForm({ code: '', name: '', decimal_places: 0 });
const warehouseForm = useForm({ code: '', name: '', is_default: false });
const categoryEditForm = useForm({ name: '', slug: '' });
const unitEditForm = useForm({ code: '', name: '', decimal_places: 0 });
const warehouseEditForm = useForm({ code: '', name: '', warehouse: '' });
const stockForm = useForm({
    warehouse_id: '',
    type: 'opening',
    reference: '',
    source_name: '',
    reason: '',
    idempotency_key: crypto.randomUUID(),
    items: [{ product_id: '', quantity: '1' }],
});
const thresholdForm = useForm({
    warehouse_id: '',
    product_id: '',
    minimum_quantity: '0',
});
const warehouseMemberForm = useForm({ tenant_membership_id: '' });
const importForm = useForm<{ file: File | null }>({ file: null });
const editForm = useForm({
    name: '',
    sku: '',
    barcode: '',
    product_category_id: '',
    inventory_unit_id: '',
    purchase_price_idr: 0,
    selling_price_idr: 0,
    tax_rate_basis_points: 0,
});
const editingProductId = ref<number | null>(null);
const editingCategoryId = ref<number | null>(null);
const editingUnitId = ref<number | null>(null);
const editingWarehouseId = ref<number | null>(null);
const query = ref(props.search);
const movementWarehouseId = ref(
    props.filters.warehouseId === null ? '' : String(props.filters.warehouseId),
);
const movementProductId = ref(
    props.filters.productId === null ? '' : String(props.filters.productId),
);
const money = (amount: number): string =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(amount);

function searchProducts(): void {
    router.get(
        inventoryIndex.url({
            tenant: props.tenant.slug,
            branch: props.branch.slug,
        }),
        { search: query.value },
        { preserveState: true, preserveScroll: true },
    );
}

function filterMovements(): void {
    router.get(
        inventoryIndex.url({
            tenant: props.tenant.slug,
            branch: props.branch.slug,
        }),
        {
            search: query.value,
            warehouse_id: movementWarehouseId.value || undefined,
            product_id: movementProductId.value || undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function saveStock(): void {
    stockForm
        .transform((data) => ({
            ...data,
            warehouse_id: Number(data.warehouse_id),
            items: data.items.map((item) => ({
                product_id: Number(item.product_id),
                quantity: item.quantity,
            })),
        }))
        .post(
            storeDocument.url({
                tenant: props.tenant.slug,
                branch: props.branch.slug,
            }),
            {
                preserveScroll: true,
                onSuccess: () => {
                    stockForm.reset('reference', 'reason');
                    stockForm.idempotency_key = crypto.randomUUID();
                },
            },
        );
}

function editProduct(product: Product): void {
    editingProductId.value = product.id;
    editForm.name = product.name;
    editForm.sku = product.sku;
    editForm.barcode = product.barcode ?? '';
    editForm.product_category_id = String(
        props.categories.find((category) => category.name === product.category)
            ?.id ?? '',
    );
    editForm.inventory_unit_id = String(
        props.units.find((unit) => unit.code === product.unitCode)?.id ?? '',
    );
    editForm.purchase_price_idr = product.purchasePriceIdr;
    editForm.selling_price_idr = product.sellingPriceIdr;
    editForm.tax_rate_basis_points = product.taxRateBasisPoints;
}

function saveProductUpdate(): void {
    if (editingProductId.value === null) return;

    editForm.put(
        updateProduct.url({
            tenant: props.tenant.slug,
            branch: props.branch.slug,
            product: editingProductId.value,
        }),
        {
            preserveScroll: true,
            onSuccess: () => {
                editingProductId.value = null;
                editForm.reset();
            },
        },
    );
}

function archiveProductRecord(product: Product): void {
    if (
        window.confirm(
            `Nonaktifkan ${product.name}? Histori stok akan tetap tersimpan.`,
        )
    ) {
        router.post(
            archiveProduct.url({
                tenant: props.tenant.slug,
                branch: props.branch.slug,
                product: product.id,
            }),
            {},
            { preserveScroll: true },
        );
    }
}

function assignMemberToWarehouse(warehouse: Warehouse): void {
    if (warehouseMemberForm.tenant_membership_id === '') return;

    warehouseMemberForm.post(
        warehouseRoutes.members.store.url({
            tenant: props.tenant.slug,
            branch: props.branch.slug,
            warehouse: warehouse.id,
        }),
        {
            preserveScroll: true,
            onSuccess: () => warehouseMemberForm.reset(),
        },
    );
}

function removeMemberFromWarehouse(
    warehouse: Warehouse,
    membershipId: number,
): void {
    router.delete(
        warehouseRoutes.members.destroy.url({
            tenant: props.tenant.slug,
            branch: props.branch.slug,
            warehouse: warehouse.id,
            membership: membershipId,
        }),
        { preserveScroll: true },
    );
}

function editCategory(category: (typeof props.allCategories)[number]): void {
    editingCategoryId.value = category.id;
    categoryEditForm.name = category.name;
    categoryEditForm.slug = category.slug;
}

function saveCategory(categoryId: number): void {
    categoryEditForm.put(
        categoryRoutes.update.url({
            tenant: props.tenant.slug,
            branch: props.branch.slug,
            category: categoryId,
        }),
        {
            preserveScroll: true,
            onSuccess: () => {
                editingCategoryId.value = null;
            },
        },
    );
}

function editUnit(unit: (typeof props.allUnits)[number]): void {
    editingUnitId.value = unit.id;
    unitEditForm.code = unit.code;
    unitEditForm.name = unit.name;
    unitEditForm.decimal_places = unit.decimal_places;
}

function saveUnit(unitId: number): void {
    unitEditForm.put(
        unitRoutes.update.url({
            tenant: props.tenant.slug,
            branch: props.branch.slug,
            unit: unitId,
        }),
        {
            preserveScroll: true,
            onSuccess: () => {
                editingUnitId.value = null;
            },
        },
    );
}

function editWarehouse(warehouse: Warehouse): void {
    editingWarehouseId.value = warehouse.id;
    warehouseEditForm.code = warehouse.code;
    warehouseEditForm.name = warehouse.name;
}

function saveWarehouse(warehouseId: number): void {
    warehouseEditForm.put(
        warehouseRoutes.update.url({
            tenant: props.tenant.slug,
            branch: props.branch.slug,
            warehouse: warehouseId,
        }),
        {
            preserveScroll: true,
            onSuccess: () => {
                editingWarehouseId.value = null;
            },
        },
    );
}

function archiveWarehouse(warehouse: Warehouse): void {
    if (
        window.confirm(
            `Nonaktifkan ${warehouse.name}? Histori yang sudah tercatat akan dipertahankan.`,
        )
    ) {
        warehouseEditForm.post(
            warehouseRoutes.archive.url({
                tenant: props.tenant.slug,
                branch: props.branch.slug,
                warehouse: warehouse.id,
            }),
            { preserveScroll: true },
        );
    }
}

function archiveMaster(url: string, label: string): void {
    if (
        window.confirm(
            `Nonaktifkan ${label}? Histori yang sudah tercatat akan dipertahankan.`,
        )
    ) {
        router.post(url, {}, { preserveScroll: true });
    }
}

function previewCsv(): void {
    importForm.post(
        inventoryProductRoutes.import.preview.url({
            tenant: props.tenant.slug,
            branch: props.branch.slug,
        }),
        {
            forceFormData: true,
            preserveScroll: true,
        },
    );
}
</script>

<template>
    <Head title="Inventory" />
    <main class="mx-auto max-w-7xl space-y-7 p-5 sm:p-8">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-sm text-muted-foreground">
                    {{ tenant.name }} · {{ branch.name }}
                </p>
                <h1 class="text-3xl font-semibold tracking-tight">Inventory</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Produk, saldo gudang, dan pergerakan stok.
                </p>
            </div>
            <Link
                :href="`/app/${tenant.slug}/branches/${branch.slug}/dashboard`"
                class="text-sm underline"
                >Kembali ke dashboard</Link
            >
        </header>
        <nav aria-label="Menu inventory" class="flex flex-wrap gap-2">
            <Link
                v-if="inventoryNavigation.controls"
                :href="
                    controlsIndex.url({
                        tenant: tenant.slug,
                        branch: branch.slug,
                    })
                "
                class="rounded-md border px-3 py-2 text-sm"
                >Adjustment & opname</Link
            >
            <Link
                v-if="inventoryNavigation.reports"
                :href="
                    reportsIndex.url({
                        tenant: tenant.slug,
                        branch: branch.slug,
                    })
                "
                class="rounded-md border px-3 py-2 text-sm"
                >Laporan</Link
            >
            <Link
                v-if="inventoryNavigation.transfers"
                :href="
                    transfersIndex.url({
                        tenant: tenant.slug,
                        branch: branch.slug,
                    })
                "
                class="rounded-md border px-3 py-2 text-sm"
                >Transfer stok</Link
            >
            <Link
                v-if="inventoryNavigation.multiOutletDashboard"
                :href="tenantInventoryDashboard.url({ tenant: tenant.slug })"
                class="rounded-md border px-3 py-2 text-sm"
                >Ringkasan lintas outlet</Link
            >
        </nav>

        <section class="grid gap-5 xl:grid-cols-3">
            <form
                class="space-y-3 rounded-xl border bg-card p-5"
                @submit.prevent="
                    productForm.post(
                        storeProduct.url({
                            tenant: tenant.slug,
                            branch: branch.slug,
                        }),
                        {
                            preserveScroll: true,
                            onSuccess: () => productForm.reset(),
                        },
                    )
                "
            >
                <h2 class="font-semibold">Tambah produk</h2>
                <label class="block space-y-1 text-sm"
                    >Nama<input
                        v-model="productForm.name"
                        required
                        maxlength="180"
                        class="w-full rounded-md border bg-background px-3 py-2"
                /></label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="space-y-1 text-sm"
                        >SKU<input
                            v-model="productForm.sku"
                            required
                            maxlength="100"
                            class="w-full rounded-md border bg-background px-3 py-2" /></label
                    ><label class="space-y-1 text-sm"
                        >Barcode<input
                            v-model="productForm.barcode"
                            class="w-full rounded-md border bg-background px-3 py-2"
                    /></label>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <label class="space-y-1 text-sm"
                        >Kategori<select
                            v-model="productForm.product_category_id"
                            class="w-full rounded-md border bg-background px-3 py-2"
                        >
                            <option value="">Tanpa kategori</option>
                            <option
                                v-for="category in categories"
                                :key="category.id"
                                :value="String(category.id)"
                            >
                                {{ category.name }}
                            </option>
                        </select></label
                    ><label class="space-y-1 text-sm"
                        >Satuan<select
                            v-model="productForm.inventory_unit_id"
                            required
                            class="w-full rounded-md border bg-background px-3 py-2"
                        >
                            <option value="">Pilih satuan</option>
                            <option
                                v-for="unit in units"
                                :key="unit.id"
                                :value="String(unit.id)"
                            >
                                {{ unit.name }} ({{ unit.code }})
                            </option>
                        </select></label
                    >
                </div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="space-y-1 text-sm"
                        >Harga beli (IDR)<input
                            v-model.number="productForm.purchase_price_idr"
                            type="number"
                            min="0"
                            class="w-full rounded-md border bg-background px-3 py-2" /></label
                    ><label class="space-y-1 text-sm"
                        >Harga jual sebelum pajak (IDR)<input
                            v-model.number="productForm.selling_price_idr"
                            type="number"
                            min="0"
                            class="w-full rounded-md border bg-background px-3 py-2" /></label
                    ><label class="space-y-1 text-sm"
                        >Pajak (basis poin; 1100 = 11%)<input
                            v-model.number="productForm.tax_rate_basis_points"
                            type="number"
                            min="0"
                            max="10000"
                            step="1"
                            class="w-full rounded-md border bg-background px-3 py-2"
                    /></label>
                </div>
                <p
                    v-if="
                        productForm.errors.name ||
                        productForm.errors.sku ||
                        productForm.errors.inventory_unit_id
                    "
                    class="text-sm text-destructive"
                >
                    {{
                        productForm.errors.name ||
                        productForm.errors.sku ||
                        productForm.errors.inventory_unit_id
                    }}
                </p>
                <button
                    :disabled="productForm.processing || units.length === 0"
                    class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground"
                >
                    Simpan produk
                </button>
            </form>

            <form
                class="space-y-3 rounded-xl border bg-card p-5"
                @submit.prevent="
                    categoryForm.post(
                        storeCategory.url({
                            tenant: tenant.slug,
                            branch: branch.slug,
                        }),
                        {
                            preserveScroll: true,
                            onSuccess: () => categoryForm.reset(),
                        },
                    )
                "
            >
                <h2 class="font-semibold">Kategori produk</h2>
                <label class="block space-y-1 text-sm"
                    >Nama<input
                        v-model="categoryForm.name"
                        required
                        class="w-full rounded-md border bg-background px-3 py-2" /></label
                ><label class="block space-y-1 text-sm"
                    >Slug (opsional)<input
                        v-model="categoryForm.slug"
                        class="w-full rounded-md border bg-background px-3 py-2"
                /></label>
                <p
                    v-if="categoryForm.errors.name || categoryForm.errors.slug"
                    class="text-sm text-destructive"
                >
                    {{ categoryForm.errors.name || categoryForm.errors.slug }}
                </p>
                <button
                    :disabled="categoryForm.processing"
                    class="rounded-md border px-4 py-2 text-sm"
                >
                    Tambah kategori
                </button>
            </form>

            <form
                class="space-y-3 rounded-xl border bg-card p-5"
                @submit.prevent="
                    unitForm.post(
                        storeUnit.url({
                            tenant: tenant.slug,
                            branch: branch.slug,
                        }),
                        {
                            preserveScroll: true,
                            onSuccess: () => unitForm.reset(),
                        },
                    )
                "
            >
                <h2 class="font-semibold">Satuan persediaan</h2>
                <div class="grid grid-cols-2 gap-3">
                    <label class="space-y-1 text-sm"
                        >Kode<input
                            v-model="unitForm.code"
                            required
                            maxlength="32"
                            class="w-full rounded-md border bg-background px-3 py-2" /></label
                    ><label class="space-y-1 text-sm"
                        >Nama<input
                            v-model="unitForm.name"
                            required
                            class="w-full rounded-md border bg-background px-3 py-2"
                    /></label>
                </div>
                <label class="block space-y-1 text-sm"
                    >Digit desimal<input
                        v-model.number="unitForm.decimal_places"
                        type="number"
                        min="0"
                        max="3"
                        class="w-full rounded-md border bg-background px-3 py-2"
                /></label>
                <p
                    v-if="unitForm.errors.code || unitForm.errors.name"
                    class="text-sm text-destructive"
                >
                    {{ unitForm.errors.code || unitForm.errors.name }}
                </p>
                <button
                    :disabled="unitForm.processing"
                    class="rounded-md border px-4 py-2 text-sm"
                >
                    Tambah satuan
                </button>
            </form>
        </section>

        <section class="grid gap-5 lg:grid-cols-2">
            <article class="rounded-xl border p-5">
                <h2 class="font-semibold">Kelola kategori</h2>
                <ul class="mt-3 divide-y">
                    <li
                        v-for="category in allCategories"
                        :key="category.id"
                        class="py-3 text-sm"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <span
                                >{{ category.name }}
                                <span class="text-xs text-muted-foreground"
                                    >{{ category.slug }} ·
                                    {{ category.status }}</span
                                ></span
                            >
                            <div class="flex gap-3">
                                <button
                                    v-if="category.status === 'active'"
                                    type="button"
                                    class="underline"
                                    @click="editCategory(category)"
                                >
                                    Ubah</button
                                ><button
                                    v-if="category.status === 'active'"
                                    type="button"
                                    class="text-destructive underline"
                                    @click="
                                        archiveMaster(
                                            categoryRoutes.archive.url({
                                                tenant: tenant.slug,
                                                branch: branch.slug,
                                                category: category.id,
                                            }),
                                            category.name,
                                        )
                                    "
                                >
                                    Nonaktifkan
                                </button>
                            </div>
                        </div>
                        <form
                            v-if="editingCategoryId === category.id"
                            class="mt-3 flex flex-wrap gap-2"
                            @submit.prevent="saveCategory(category.id)"
                        >
                            <input
                                v-model="categoryEditForm.name"
                                required
                                aria-label="Nama kategori"
                                class="min-w-36 flex-1 rounded border bg-background px-2 py-1"
                            /><input
                                v-model="categoryEditForm.slug"
                                required
                                aria-label="Slug kategori"
                                class="min-w-36 flex-1 rounded border bg-background px-2 py-1"
                            /><button
                                :disabled="categoryEditForm.processing"
                                class="rounded border px-3 py-1"
                            >
                                Simpan
                            </button>
                        </form>
                    </li>
                    <li
                        v-if="allCategories.length === 0"
                        class="py-4 text-sm text-muted-foreground"
                    >
                        Belum ada kategori.
                    </li>
                </ul>
            </article>
            <article class="rounded-xl border p-5">
                <h2 class="font-semibold">Kelola satuan</h2>
                <ul class="mt-3 divide-y">
                    <li
                        v-for="unit in allUnits"
                        :key="unit.id"
                        class="py-3 text-sm"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <span
                                >{{ unit.name }}
                                <span class="text-xs text-muted-foreground"
                                    >{{ unit.code }} ·
                                    {{ unit.decimal_places }} desimal ·
                                    {{ unit.status }}</span
                                ></span
                            >
                            <div class="flex gap-3">
                                <button
                                    v-if="unit.status === 'active'"
                                    type="button"
                                    class="underline"
                                    @click="editUnit(unit)"
                                >
                                    Ubah</button
                                ><button
                                    v-if="unit.status === 'active'"
                                    type="button"
                                    class="text-destructive underline"
                                    @click="
                                        archiveMaster(
                                            unitRoutes.archive.url({
                                                tenant: tenant.slug,
                                                branch: branch.slug,
                                                unit: unit.id,
                                            }),
                                            unit.name,
                                        )
                                    "
                                >
                                    Nonaktifkan
                                </button>
                            </div>
                        </div>
                        <form
                            v-if="editingUnitId === unit.id"
                            class="mt-3 grid gap-2 sm:grid-cols-4"
                            @submit.prevent="saveUnit(unit.id)"
                        >
                            <input
                                v-model="unitEditForm.code"
                                required
                                aria-label="Kode satuan"
                                class="rounded border bg-background px-2 py-1"
                            /><input
                                v-model="unitEditForm.name"
                                required
                                aria-label="Nama satuan"
                                class="rounded border bg-background px-2 py-1"
                            /><input
                                v-model.number="unitEditForm.decimal_places"
                                type="number"
                                min="0"
                                max="3"
                                aria-label="Digit desimal"
                                class="rounded border bg-background px-2 py-1"
                            /><button
                                :disabled="unitEditForm.processing"
                                class="rounded border px-3 py-1"
                            >
                                Simpan
                            </button>
                        </form>
                    </li>
                    <li
                        v-if="allUnits.length === 0"
                        class="py-4 text-sm text-muted-foreground"
                    >
                        Belum ada satuan.
                    </li>
                </ul>
            </article>
        </section>

        <section class="grid gap-5 lg:grid-cols-2">
            <form
                class="space-y-3 rounded-xl border p-5"
                @submit.prevent="
                    warehouseForm.post(
                        storeWarehouse.url({
                            tenant: tenant.slug,
                            branch: branch.slug,
                        }),
                        {
                            preserveScroll: true,
                            onSuccess: () => warehouseForm.reset(),
                        },
                    )
                "
            >
                <h2 class="font-semibold">Gudang outlet</h2>
                <div class="grid grid-cols-2 gap-3">
                    <label class="space-y-1 text-sm"
                        >Kode<input
                            v-model="warehouseForm.code"
                            required
                            class="w-full rounded-md border bg-background px-3 py-2" /></label
                    ><label class="space-y-1 text-sm"
                        >Nama<input
                            v-model="warehouseForm.name"
                            required
                            class="w-full rounded-md border bg-background px-3 py-2"
                    /></label>
                </div>
                <label class="flex items-center gap-2 text-sm"
                    ><input
                        v-model="warehouseForm.is_default"
                        type="checkbox"
                    />
                    Jadikan gudang utama</label
                >
                <p
                    v-if="
                        warehouseForm.errors.code || warehouseForm.errors.name
                    "
                    class="text-sm text-destructive"
                >
                    {{ warehouseForm.errors.code || warehouseForm.errors.name }}
                </p>
                <button
                    :disabled="warehouseForm.processing"
                    class="rounded-md border px-4 py-2 text-sm"
                >
                    Tambah gudang
                </button>
                <ul class="mt-2 divide-y">
                    <li
                        v-for="warehouse in warehouses"
                        :key="warehouse.id"
                        class="space-y-2 py-3 text-sm"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <span
                                >{{ warehouse.name }}
                                <span class="text-muted-foreground"
                                    >({{ warehouse.code }})</span
                                ><span
                                    v-if="warehouse.isDefault"
                                    class="ml-2 text-xs text-primary"
                                    >Utama</span
                                ></span
                            >
                            <div class="flex gap-3">
                                <button
                                    v-if="warehouse.status === 'active'"
                                    type="button"
                                    class="underline"
                                    @click="editWarehouse(warehouse)"
                                >
                                    Ubah</button
                                ><button
                                    v-if="warehouse.status === 'active'"
                                    type="button"
                                    class="text-destructive underline"
                                    @click="archiveWarehouse(warehouse)"
                                >
                                    Nonaktifkan</button
                                ><button
                                    v-if="
                                        !warehouse.isDefault &&
                                        warehouse.status === 'active'
                                    "
                                    type="button"
                                    class="underline"
                                    @click="
                                        router.post(
                                            warehouseRoutes.default.url({
                                                tenant: tenant.slug,
                                                branch: branch.slug,
                                                warehouse: warehouse.id,
                                            }),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    "
                                >
                                    Jadikan utama
                                </button>
                            </div>
                        </div>
                        <form
                            v-if="editingWarehouseId === warehouse.id"
                            class="flex flex-wrap gap-2"
                            @submit.prevent="saveWarehouse(warehouse.id)"
                        >
                            <input
                                v-model="warehouseEditForm.code"
                                required
                                aria-label="Kode gudang"
                                class="min-w-32 flex-1 rounded border bg-background px-2 py-1"
                            /><input
                                v-model="warehouseEditForm.name"
                                required
                                aria-label="Nama gudang"
                                class="min-w-32 flex-1 rounded border bg-background px-2 py-1"
                            /><button
                                :disabled="warehouseEditForm.processing"
                                class="rounded border px-3 py-1"
                            >
                                Simpan
                            </button>
                        </form>
                        <p
                            v-if="
                                warehouseEditForm.errors.warehouse ||
                                warehouseEditForm.errors.code
                            "
                            class="text-xs text-destructive"
                        >
                            {{
                                warehouseEditForm.errors.warehouse ||
                                warehouseEditForm.errors.code
                            }}
                        </p>
                        <div
                            v-if="
                                branchMembers.length &&
                                warehouse.status === 'active'
                            "
                            class="flex flex-wrap items-center gap-2"
                        >
                            <select
                                v-model="
                                    warehouseMemberForm.tenant_membership_id
                                "
                                class="rounded-md border bg-background px-2 py-1 text-xs"
                                aria-label="Pilih anggota outlet untuk gudang"
                            >
                                <option value="">Pilih anggota outlet</option>
                                <option
                                    v-for="member in branchMembers"
                                    :key="member.id"
                                    :value="String(member.id)"
                                >
                                    {{ member.name }}
                                </option></select
                            ><button
                                type="button"
                                :disabled="
                                    warehouseMemberForm.processing ||
                                    !warehouseMemberForm.tenant_membership_id
                                "
                                class="underline"
                                @click="assignMemberToWarehouse(warehouse)"
                            >
                                Beri akses gudang</button
                            ><span
                                v-for="assignment in warehouseAssignments.filter(
                                    (item) => item.warehouseId === warehouse.id,
                                )"
                                :key="assignment.membershipId"
                                class="rounded bg-muted px-2 py-1 text-xs"
                                >{{ assignment.name }}
                                <button
                                    type="button"
                                    aria-label="Cabut akses gudang"
                                    class="ml-1 underline"
                                    @click="
                                        removeMemberFromWarehouse(
                                            warehouse,
                                            assignment.membershipId,
                                        )
                                    "
                                >
                                    ×
                                </button></span
                            >
                        </div>
                    </li>
                </ul>
            </form>
            <form
                class="space-y-3 rounded-xl border p-5"
                @submit.prevent="saveStock"
            >
                <h2 class="font-semibold">Posting stok</h2>
                <div class="grid grid-cols-2 gap-3">
                    <label class="space-y-1 text-sm"
                        >Gudang<select
                            v-model="stockForm.warehouse_id"
                            required
                            class="w-full rounded-md border bg-background px-3 py-2"
                        >
                            <option value="">Pilih gudang</option>
                            <option
                                v-for="warehouse in warehouses"
                                :key="warehouse.id"
                                :value="String(warehouse.id)"
                                :disabled="warehouse.status !== 'active'"
                            >
                                {{ warehouse.name
                                }}<span v-if="warehouse.status !== 'active'">
                                    (nonaktif)</span
                                >
                            </option>
                        </select></label
                    ><label class="space-y-1 text-sm"
                        >Jenis<select
                            v-model="stockForm.type"
                            class="w-full rounded-md border bg-background px-3 py-2"
                        >
                            <option value="opening">Saldo awal</option>
                            <option value="receipt">Barang masuk</option>
                            <option value="issue">Barang keluar</option>
                        </select></label
                    >
                </div>
                <label class="block space-y-1 text-sm"
                    >Produk<select
                        v-model="stockForm.items[0].product_id"
                        required
                        class="w-full rounded-md border bg-background px-3 py-2"
                    >
                        <option value="">Pilih produk</option>
                        <option
                            v-for="product in products.data"
                            :key="product.id"
                            :value="String(product.id)"
                        >
                            {{ product.name }} · {{ product.sku }}
                        </option>
                    </select></label
                >
                <div class="grid grid-cols-2 gap-3">
                    <label class="space-y-1 text-sm"
                        >Jumlah<input
                            v-model="stockForm.items[0].quantity"
                            required
                            inputmode="decimal"
                            class="w-full rounded-md border bg-background px-3 py-2" /></label
                    ><label class="space-y-1 text-sm"
                        >Referensi<input
                            v-model="stockForm.reference"
                            class="w-full rounded-md border bg-background px-3 py-2"
                    /></label>
                </div>
                <label
                    v-if="stockForm.type === 'receipt'"
                    class="block space-y-1 text-sm"
                    >Supplier / sumber barang<input
                        v-model="stockForm.source_name"
                        maxlength="160"
                        class="w-full rounded-md border bg-background px-3 py-2" /></label
                ><label
                    v-if="stockForm.type === 'issue'"
                    class="block space-y-1 text-sm"
                    >Alasan<input
                        v-model="stockForm.reason"
                        required
                        class="w-full rounded-md border bg-background px-3 py-2"
                /></label>
                <p
                    v-if="
                        stockForm.errors.items ||
                        stockForm.errors.warehouse_id ||
                        stockForm.errors.reason ||
                        stockForm.errors.source_name
                    "
                    class="text-sm text-destructive"
                >
                    {{
                        stockForm.errors.items ||
                        stockForm.errors.warehouse_id ||
                        stockForm.errors.reason ||
                        stockForm.errors.source_name
                    }}
                </p>
                <button
                    :disabled="
                        stockForm.processing ||
                        products.data.length === 0 ||
                        warehouses.length === 0
                    "
                    class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground"
                >
                    Posting dokumen stok
                </button>
            </form>
        </section>

        <section class="rounded-xl border p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold">Produk dan saldo</h2>
                <form class="flex gap-2" @submit.prevent="searchProducts">
                    <label class="sr-only" for="inventory-search"
                        >Cari produk</label
                    ><input
                        id="inventory-search"
                        v-model="query"
                        placeholder="Nama, SKU, atau barcode"
                        class="rounded-md border bg-background px-3 py-2 text-sm"
                    /><button class="rounded-md border px-3 py-2 text-sm">
                        Cari
                    </button>
                </form>
            </div>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[860px] text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="py-2">Produk</th>
                            <th>SKU / Barcode</th>
                            <th>Kategori</th>
                            <th>Harga jual</th>
                            <th>Saldo outlet</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="product in products.data" :key="product.id">
                            <td class="py-3 font-medium">
                                {{ product.name
                                }}<span
                                    class="ml-2 text-xs text-muted-foreground"
                                    >{{ product.unit }}</span
                                >
                            </td>
                            <td>
                                {{ product.sku
                                }}<span
                                    v-if="product.barcode"
                                    class="block text-xs text-muted-foreground"
                                    >{{ product.barcode }}</span
                                >
                            </td>
                            <td>{{ product.category || '—' }}</td>
                            <td>{{ money(product.sellingPriceIdr) }}</td>
                            <td>{{ product.stockQuantity }}</td>
                            <td>
                                <span
                                    :class="
                                        product.status === 'active'
                                            ? 'text-emerald-700'
                                            : 'text-muted-foreground'
                                    "
                                    >{{
                                        product.status === 'active'
                                            ? 'Aktif'
                                            : 'Nonaktif'
                                    }}</span
                                >
                            </td>
                            <td>
                                <div class="flex gap-2">
                                    <button
                                        v-if="product.status === 'active'"
                                        type="button"
                                        class="underline"
                                        @click="editProduct(product)"
                                    >
                                        Ubah</button
                                    ><button
                                        v-if="product.status === 'active'"
                                        type="button"
                                        class="text-destructive underline"
                                        @click="archiveProductRecord(product)"
                                    >
                                        Nonaktifkan
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="products.data.length === 0">
                            <td
                                colspan="7"
                                class="py-8 text-center text-muted-foreground"
                            >
                                Belum ada produk.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <nav
                v-if="products.last_page > 1"
                class="mt-4 flex flex-wrap gap-2"
            >
                <Link
                    v-for="link in products.links"
                    :key="link.label"
                    :href="link.url || '# '"
                    :class="[
                        'rounded border px-3 py-1 text-sm',
                        link.active ? 'bg-primary text-primary-foreground' : '',
                        !link.url ? 'pointer-events-none opacity-40' : '',
                    ]"
                    v-html="link.label"
                />
            </nav>
        </section>

        <form
            v-if="editingProductId !== null"
            class="space-y-3 rounded-xl border bg-card p-5"
            @submit.prevent="saveProductUpdate"
        >
            <div class="flex items-center justify-between">
                <h2 class="font-semibold">Ubah produk</h2>
                <button
                    type="button"
                    class="text-sm underline"
                    @click="editingProductId = null"
                >
                    Tutup
                </button>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <label class="space-y-1 text-sm"
                    >Nama<input
                        v-model="editForm.name"
                        required
                        class="w-full rounded-md border bg-background px-3 py-2" /></label
                ><label class="space-y-1 text-sm"
                    >SKU<input
                        v-model="editForm.sku"
                        required
                        class="w-full rounded-md border bg-background px-3 py-2" /></label
                ><label class="space-y-1 text-sm"
                    >Barcode<input
                        v-model="editForm.barcode"
                        class="w-full rounded-md border bg-background px-3 py-2" /></label
                ><label class="space-y-1 text-sm"
                    >Kategori<select
                        v-model="editForm.product_category_id"
                        class="w-full rounded-md border bg-background px-3 py-2"
                    >
                        <option value="">Tanpa kategori</option>
                        <option
                            v-for="category in categories"
                            :key="category.id"
                            :value="String(category.id)"
                        >
                            {{ category.name }}
                        </option>
                    </select></label
                ><label class="space-y-1 text-sm"
                    >Satuan<select
                        v-model="editForm.inventory_unit_id"
                        required
                        class="w-full rounded-md border bg-background px-3 py-2"
                    >
                        <option
                            v-for="unit in units"
                            :key="unit.id"
                            :value="String(unit.id)"
                        >
                            {{ unit.name }}
                        </option>
                    </select></label
                ><label class="space-y-1 text-sm"
                    >Harga jual sebelum pajak (IDR)<input
                        v-model.number="editForm.selling_price_idr"
                        type="number"
                        min="0"
                        class="w-full rounded-md border bg-background px-3 py-2" /></label
                ><label class="space-y-1 text-sm"
                    >Pajak (basis poin; 1100 = 11%)<input
                        v-model.number="editForm.tax_rate_basis_points"
                        type="number"
                        min="0"
                        max="10000"
                        step="1"
                        class="w-full rounded-md border bg-background px-3 py-2"
                /></label>
            </div>
            <p
                v-if="
                    editForm.errors.name ||
                    editForm.errors.sku ||
                    editForm.errors.inventory_unit_id ||
                    editForm.errors.tax_rate_basis_points
                "
                class="text-sm text-destructive"
            >
                {{
                    editForm.errors.name ||
                    editForm.errors.sku ||
                    editForm.errors.inventory_unit_id ||
                    editForm.errors.tax_rate_basis_points
                }}
            </p>
            <button
                :disabled="editForm.processing"
                class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground"
            >
                Simpan perubahan
            </button>
        </form>

        <section class="grid gap-5 lg:grid-cols-2">
            <article class="rounded-xl border p-5">
                <h2 class="font-semibold">Stok menipis</h2>
                <ul class="mt-3 divide-y">
                    <li
                        v-for="item in lowStock"
                        :key="item.sku + item.warehouse"
                        class="flex justify-between gap-3 py-3 text-sm"
                    >
                        <span
                            >{{ item.product
                            }}<span class="block text-xs text-muted-foreground"
                                >{{ item.sku }} · {{ item.warehouse }}</span
                            ></span
                        ><span
                            >{{ item.quantity }} / min
                            {{ item.minimumQuantity }}</span
                        >
                    </li>
                    <li
                        v-if="lowStock.length === 0"
                        class="py-4 text-sm text-muted-foreground"
                    >
                        Belum ada ambang stok yang terpenuhi.
                    </li>
                </ul>
            </article>
            <article class="space-y-3 rounded-xl border p-5">
                <header>
                    <h2 class="font-semibold">Kartu stok</h2>
                    <p class="text-xs text-muted-foreground">
                        Saldo sesudah setiap movement; maksimal 100 movement
                        terbaru.
                    </p>
                </header>
                <form
                    class="grid gap-2 sm:grid-cols-[1fr_1fr_auto]"
                    @submit.prevent="filterMovements"
                >
                    <label class="space-y-1 text-xs"
                        >Gudang<select
                            v-model="movementWarehouseId"
                            class="w-full rounded-md border bg-background px-2 py-2 text-sm"
                        >
                            <option value="">Semua gudang outlet</option>
                            <option
                                v-for="warehouse in warehouses"
                                :key="warehouse.id"
                                :value="String(warehouse.id)"
                            >
                                {{ warehouse.name }}
                            </option>
                        </select></label
                    ><label class="space-y-1 text-xs"
                        >Produk<select
                            v-model="movementProductId"
                            class="w-full rounded-md border bg-background px-2 py-2 text-sm"
                        >
                            <option value="">Semua produk</option>
                            <option
                                v-for="product in products.data"
                                :key="product.id"
                                :value="String(product.id)"
                            >
                                {{ product.name }}
                            </option>
                        </select></label
                    ><button
                        class="self-end rounded-md border px-3 py-2 text-sm"
                    >
                        Filter
                    </button>
                </form>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[680px] text-left text-xs">
                        <thead class="border-b text-muted-foreground">
                            <tr>
                                <th class="py-2">Waktu / produk</th>
                                <th>Jenis / referensi</th>
                                <th>Masuk / keluar</th>
                                <th>Saldo sesudah</th>
                                <th>Pengguna</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="movement in recentMovements"
                                :key="movement.id"
                            >
                                <td class="py-2">
                                    {{ movement.product
                                    }}<span
                                        class="block text-muted-foreground"
                                        >{{ movement.postedAt }}</span
                                    >
                                </td>
                                <td>
                                    {{ movement.type
                                    }}<span
                                        class="block text-muted-foreground"
                                        >{{ movement.reference || '—' }}</span
                                    >
                                </td>
                                <td>
                                    {{ movement.direction === 'in' ? '+' : '−'
                                    }}{{ movement.quantity
                                    }}<span
                                        class="block text-muted-foreground"
                                        >{{ movement.warehouse }}</span
                                    >
                                </td>
                                <td>{{ movement.balanceAfter }}</td>
                                <td>{{ movement.actor }}</td>
                            </tr>
                            <tr v-if="recentMovements.length === 0">
                                <td
                                    colspan="5"
                                    class="py-5 text-center text-muted-foreground"
                                >
                                    Belum ada pergerakan stok.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </article>
        </section>

        <form
            class="space-y-3 rounded-xl border p-5"
            @submit.prevent="
                thresholdForm.post(
                    storeThreshold.url({
                        tenant: tenant.slug,
                        branch: branch.slug,
                    }),
                    {
                        preserveScroll: true,
                        onSuccess: () =>
                            thresholdForm.reset('minimum_quantity'),
                    },
                )
            "
        >
            <h2 class="font-semibold">Ambang stok minimum</h2>
            <div class="grid gap-3 sm:grid-cols-3">
                <label class="space-y-1 text-sm"
                    >Gudang<select
                        v-model="thresholdForm.warehouse_id"
                        required
                        class="w-full rounded-md border bg-background px-3 py-2"
                    >
                        <option value="">Pilih gudang</option>
                        <option
                            v-for="warehouse in warehouses"
                            :key="warehouse.id"
                            :value="String(warehouse.id)"
                        >
                            {{ warehouse.name }}
                        </option>
                    </select></label
                ><label class="space-y-1 text-sm"
                    >Produk<select
                        v-model="thresholdForm.product_id"
                        required
                        class="w-full rounded-md border bg-background px-3 py-2"
                    >
                        <option value="">Pilih produk</option>
                        <option
                            v-for="product in products.data"
                            :key="product.id"
                            :value="String(product.id)"
                        >
                            {{ product.name }}
                        </option>
                    </select></label
                ><label class="space-y-1 text-sm"
                    >Jumlah minimum<input
                        v-model="thresholdForm.minimum_quantity"
                        required
                        inputmode="decimal"
                        class="w-full rounded-md border bg-background px-3 py-2"
                /></label>
            </div>
            <p
                v-if="
                    thresholdForm.errors.minimum_quantity ||
                    thresholdForm.errors.product_id ||
                    thresholdForm.errors.warehouse_id
                "
                class="text-sm text-destructive"
            >
                {{
                    thresholdForm.errors.minimum_quantity ||
                    thresholdForm.errors.product_id ||
                    thresholdForm.errors.warehouse_id
                }}
            </p>
            <button
                :disabled="
                    thresholdForm.processing ||
                    products.data.length === 0 ||
                    warehouses.length === 0
                "
                class="rounded-md border px-4 py-2 text-sm"
            >
                Simpan ambang
            </button>
        </form>

        <form
            class="space-y-3 rounded-xl border p-5"
            @submit.prevent="
                importForm.post(
                    importProducts.url({
                        tenant: tenant.slug,
                        branch: branch.slug,
                    }),
                    {
                        forceFormData: true,
                        preserveScroll: true,
                        onSuccess: () => importForm.reset(),
                    },
                )
            "
        >
            <h2 class="font-semibold">Impor produk CSV</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Kolom:
                name,sku,barcode,product_category_slug,unit_code,purchase_price_idr,selling_price_idr.
                Maksimal 1.000 baris.
            </p>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <input
                    type="file"
                    accept=".csv,text/csv"
                    @change="
                        importForm.file =
                            ($event.target as HTMLInputElement).files?.[0] ??
                            null
                    "
                /><button
                    type="button"
                    :disabled="importForm.processing || !importForm.file"
                    class="rounded-md border px-4 py-2 text-sm"
                    @click="previewCsv"
                >
                    Tinjau CSV</button
                ><button
                    :disabled="
                        importForm.processing ||
                        !importForm.file ||
                        !csvPreview ||
                        csvPreview.errors.length > 0
                    "
                    class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground"
                >
                    Impor semua baris
                </button>
            </div>
            <p v-if="importForm.errors.file" class="text-sm text-destructive">
                {{ importForm.errors.file }}
            </p>
            <section
                v-if="csvPreview"
                aria-live="polite"
                class="space-y-2 rounded-lg bg-muted/50 p-3"
            >
                <p class="text-sm font-medium">
                    Pratinjau {{ csvPreview.preview.length }} dari
                    {{ csvPreview.total }} baris valid
                </p>
                <ul
                    v-if="csvPreview.errors.length"
                    class="max-h-36 list-inside list-disc overflow-auto text-sm text-destructive"
                >
                    <li v-for="error in csvPreview.errors" :key="error">
                        {{ error }}
                    </li>
                </ul>
                <div v-if="csvPreview.preview.length" class="overflow-x-auto">
                    <table class="w-full min-w-[520px] text-left text-xs">
                        <thead>
                            <tr>
                                <th class="py-1">Baris</th>
                                <th>Nama</th>
                                <th>SKU</th>
                                <th>Satuan</th>
                                <th>Harga jual</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in csvPreview.preview"
                                :key="row.line"
                            >
                                <td>{{ row.line }}</td>
                                <td>{{ row.name }}</td>
                                <td>{{ row.sku }}</td>
                                <td>{{ row.unit_code }}</td>
                                <td>
                                    {{ money(Number(row.selling_price_idr)) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </form>
    </main>
</template>
