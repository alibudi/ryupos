<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import posRoutes, {
    checkout,
    index as terminalIndex,
} from '@/routes/tenant/branches/pos';
import { index as salesIndex } from '@/routes/tenant/branches/pos/sales';
import { open as openShiftRoute } from '@/routes/tenant/branches/pos/shifts';

interface Register {
    id: number;
    name: string;
    code: string;
    warehouseName: string;
}
interface Product {
    id: number;
    name: string;
    sku: string;
    barcode: string | null;
    unit: string;
    decimalPlaces: number;
    priceIdr: number;
    taxRateBasisPoints: number;
    stockQuantity: string;
}
const props = defineProps<{
    tenant: { slug: string; name: string };
    branch: { slug: string; name: string };
    registers: Register[];
    warehouses: { id: number; name: string }[];
    selectedRegisterId: number | null;
    activeShift: {
        id: number;
        registerId: number;
        registerName: string;
        openingCashIdr: number;
    } | null;
    products: Product[];
    search: string;
    canOpenShift: boolean;
    canCheckout: boolean;
    canApplyDiscount: boolean;
    canManageRegisters: boolean;
}>();
const args = { tenant: props.tenant.slug, branch: props.branch.slug };
const query = ref(props.search);
const selectedRegisterId = ref(
    props.selectedRegisterId === null ? '' : String(props.selectedRegisterId),
);
const openingCash = useForm({
    register_id: selectedRegisterId.value,
    opening_cash_idr: 0,
});
const registerForm = useForm({ code: '', name: '', warehouse_id: '' });
const cart = ref<{ product: Product; quantity: string; discountIdr: number }[]>(
    [],
);
const paymentMethod = ref<'cash' | 'qris' | 'debit' | 'transfer'>('cash');
const cashReceivedIdr = ref(0);
const paymentConfirmed = ref(false);
const paymentReference = ref('');
const saleForm = useForm({
    shift_id: props.activeShift?.id ?? 0,
    idempotency_key: crypto.randomUUID(),
    items: [] as {
        product_id: number;
        quantity: string;
        discount_idr: number;
    }[],
    payment_method: paymentMethod.value,
    cash_received_idr: cashReceivedIdr.value as number | undefined,
    payment_confirmed: false,
    payment_reference: '',
});
function quantityInMilliUnits(quantity: string): bigint {
    const [whole = '0', fraction = ''] = quantity.split('.');
    return (
        BigInt(whole || '0') * 1000n +
        BigInt(fraction.padEnd(3, '0').slice(0, 3) || '0')
    );
}

const cartAmounts = computed(() =>
    cart.value.map((item) => {
        const milliUnits = quantityInMilliUnits(item.quantity);
        const subtotalIdr = Number(
            (BigInt(item.product.priceIdr) * milliUnits + 500n) / 1000n,
        );
        const discountIdr = Math.min(
            Math.max(0, item.discountIdr),
            subtotalIdr,
        );
        const taxBaseIdr = subtotalIdr - discountIdr;
        const taxIdr = Number(
            (BigInt(taxBaseIdr) * BigInt(item.product.taxRateBasisPoints) +
                5000n) /
                10000n,
        );

        return {
            subtotalIdr,
            discountIdr,
            taxIdr,
            totalIdr: taxBaseIdr + taxIdr,
        };
    }),
);
const subtotalIdr = computed(() =>
    cartAmounts.value.reduce((sum, item) => sum + item.subtotalIdr, 0),
);
const discountTotalIdr = computed(() =>
    cartAmounts.value.reduce((sum, item) => sum + item.discountIdr, 0),
);
const taxTotalIdr = computed(() =>
    cartAmounts.value.reduce((sum, item) => sum + item.taxIdr, 0),
);
const totalIdr = computed(() =>
    cartAmounts.value.reduce((sum, item) => sum + item.totalIdr, 0),
);
const changeIdr = computed(() =>
    paymentMethod.value === 'cash'
        ? Math.max(0, cashReceivedIdr.value - totalIdr.value)
        : 0,
);
const money = (amount: number): string =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(amount);

function searchProducts(): void {
    router.get(
        terminalIndex.url(args),
        {
            search: query.value,
            register_id: selectedRegisterId.value || undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function selectRegister(): void {
    searchProducts();
}

function addProduct(product: Product): void {
    if (Number(product.stockQuantity) <= 0) return;
    const existing = cart.value.find((item) => item.product.id === product.id);
    if (existing) existing.quantity = String(Number(existing.quantity) + 1);
    else cart.value.push({ product, quantity: '1', discountIdr: 0 });
}

function openShift(): void {
    openingCash.register_id = selectedRegisterId.value;
    openingCash.post(openShiftRoute.url(args), { preserveScroll: true });
}

function createRegister(): void {
    registerForm
        .transform((data) => ({
            ...data,
            warehouse_id: Number(data.warehouse_id),
        }))
        .post(posRoutes.registers.store.url(args), {
            preserveScroll: true,
            onSuccess: () => registerForm.reset(),
        });
}

function completeCheckout(): void {
    if (!props.activeShift || cart.value.length === 0 || !props.canCheckout)
        return;
    saleForm.shift_id = props.activeShift.id;
    saleForm.items = cart.value.map((item) => ({
        product_id: item.product.id,
        quantity: item.quantity,
        discount_idr: item.discountIdr,
    }));
    saleForm.payment_method = paymentMethod.value;
    saleForm.cash_received_idr =
        paymentMethod.value === 'cash' ? cashReceivedIdr.value : undefined;
    saleForm.payment_confirmed = paymentConfirmed.value;
    saleForm.payment_reference = paymentReference.value;
    saleForm.post(checkout.url(args));
}
</script>

<template>
    <Head title="POS Kasir" />
    <main class="space-y-5 p-4 md:p-6">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold">Kasir</h1>
                <p class="text-sm text-muted-foreground">
                    {{ tenant.name }} · {{ branch.name }}
                </p>
            </div>
            <Link
                :href="salesIndex.url(args)"
                class="rounded-md border px-4 py-2 text-sm"
                >Riwayat transaksi</Link
            >
        </header>

        <section
            v-if="registers.length === 0 || canManageRegisters"
            class="max-w-xl space-y-3 rounded-xl border bg-card p-5"
        >
            <div>
                <h2 class="font-semibold">
                    {{
                        registers.length === 0
                            ? 'Siapkan register kasir'
                            : 'Tambah register'
                    }}
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Setiap register memakai satu gudang outlet untuk pengurangan
                    stok.
                </p>
            </div>
            <form
                v-if="canManageRegisters && warehouses.length"
                class="grid gap-3 sm:grid-cols-2"
                @submit.prevent="createRegister"
            >
                <label class="space-y-1 text-sm"
                    >Kode<input
                        v-model="registerForm.code"
                        required
                        maxlength="64"
                        class="w-full rounded-md border bg-background px-3 py-2" /></label
                ><label class="space-y-1 text-sm"
                    >Nama<input
                        v-model="registerForm.name"
                        required
                        maxlength="120"
                        class="w-full rounded-md border bg-background px-3 py-2" /></label
                ><label class="space-y-1 text-sm sm:col-span-2"
                    >Gudang<select
                        v-model="registerForm.warehouse_id"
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
                >
                <p
                    v-if="
                        registerForm.errors.code ||
                        registerForm.errors.name ||
                        registerForm.errors.warehouse_id
                    "
                    class="text-sm text-destructive sm:col-span-2"
                >
                    {{
                        registerForm.errors.code ||
                        registerForm.errors.name ||
                        registerForm.errors.warehouse_id
                    }}
                </p>
                <button
                    :disabled="
                        registerForm.processing || !registerForm.warehouse_id
                    "
                    class="w-fit rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground disabled:opacity-50"
                >
                    Buat register
                </button>
            </form>
            <p v-else class="text-sm text-muted-foreground">
                Minta administrator outlet memberi izin kelola register POS atau
                menyiapkan gudang aktif untuk outlet.
            </p>
        </section>

        <section
            v-else-if="!activeShift"
            class="max-w-xl space-y-4 rounded-xl border bg-card p-5"
        >
            <div>
                <h2 class="text-lg font-semibold">Buka shift</h2>
                <p class="text-sm text-muted-foreground">
                    Pilih register dan catat uang awal di laci kas.
                </p>
            </div>
            <label class="block space-y-1 text-sm"
                >Register<select
                    v-model="selectedRegisterId"
                    class="w-full rounded-md border bg-background px-3 py-2"
                    @change="selectRegister"
                >
                    <option
                        v-for="register in registers"
                        :key="register.id"
                        :value="String(register.id)"
                    >
                        {{ register.name }} · {{ register.warehouseName }}
                    </option>
                </select></label
            >
            <label class="block space-y-1 text-sm"
                >Saldo kas awal (Rp)<input
                    v-model.number="openingCash.opening_cash_idr"
                    type="number"
                    min="0"
                    step="1"
                    class="w-full rounded-md border bg-background px-3 py-2"
            /></label>
            <p
                v-if="
                    openingCash.errors.register_id ||
                    openingCash.errors.opening_cash_idr
                "
                class="text-sm text-destructive"
            >
                {{
                    openingCash.errors.register_id ||
                    openingCash.errors.opening_cash_idr
                }}
            </p>
            <button
                :disabled="!canOpenShift || openingCash.processing"
                class="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                @click="openShift"
            >
                {{ openingCash.processing ? 'Membuka…' : 'Buka shift' }}
            </button>
        </section>

        <div v-else class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_420px]">
            <section class="space-y-4">
                <div
                    class="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4"
                >
                    <div>
                        <p class="text-sm text-muted-foreground">Shift aktif</p>
                        <p class="font-medium">
                            {{ activeShift.registerName }} ·
                            {{ money(activeShift.openingCashIdr) }} saldo awal
                        </p>
                    </div>
                    <span
                        class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-medium text-emerald-800"
                        >Buka</span
                    >
                </div>
                <form class="flex gap-2" @submit.prevent="searchProducts">
                    <label for="product-search" class="sr-only"
                        >Cari nama, SKU, atau barcode</label
                    ><input
                        id="product-search"
                        v-model="query"
                        autofocus
                        type="search"
                        placeholder="Cari nama, SKU, atau scan barcode lalu Enter"
                        class="min-w-0 flex-1 rounded-md border bg-background px-3 py-2"
                    /><button
                        class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground"
                    >
                        Cari
                    </button>
                </form>
                <div class="overflow-x-auto rounded-xl border">
                    <table class="w-full min-w-[620px] text-left text-sm">
                        <thead class="bg-muted/50">
                            <tr>
                                <th class="p-3">Produk</th>
                                <th class="p-3">Stok</th>
                                <th class="p-3">Harga</th>
                                <th class="p-3"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="product in products"
                                :key="product.id"
                                class="border-t"
                            >
                                <td class="p-3">
                                    <p class="font-medium">
                                        {{ product.name }}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ product.sku
                                        }}<span v-if="product.barcode">
                                            · {{ product.barcode }}</span
                                        >
                                    </p>
                                </td>
                                <td class="p-3">
                                    {{ product.stockQuantity }}
                                    {{ product.unit }}
                                </td>
                                <td class="p-3">
                                    {{ money(product.priceIdr) }}
                                    <span
                                        v-if="product.taxRateBasisPoints > 0"
                                        class="block text-xs text-muted-foreground"
                                    >
                                        + pajak
                                        {{
                                            (
                                                product.taxRateBasisPoints / 100
                                            ).toFixed(2)
                                        }}%
                                    </span>
                                </td>
                                <td class="p-3 text-right">
                                    <button
                                        :disabled="
                                            Number(product.stockQuantity) <= 0
                                        "
                                        class="rounded-md border px-3 py-1.5 disabled:opacity-40"
                                        @click="addProduct(product)"
                                    >
                                        Tambah
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="products.length === 0">
                                <td
                                    colspan="4"
                                    class="p-8 text-center text-muted-foreground"
                                >
                                    {{
                                        search
                                            ? 'Produk tidak ditemukan.'
                                            : 'Cari produk berdasarkan nama, SKU, atau barcode.'
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <aside
                class="h-fit space-y-4 rounded-xl border bg-card p-4 xl:sticky xl:top-4"
            >
                <h2 class="text-lg font-semibold">Keranjang</h2>
                <div
                    v-if="cart.length === 0"
                    class="rounded-lg bg-muted/40 p-6 text-center text-sm text-muted-foreground"
                >
                    Belum ada produk.
                </div>
                <div v-else class="max-h-72 space-y-3 overflow-auto">
                    <div
                        v-for="(item, index) in cart"
                        :key="item.product.id"
                        class="space-y-2 border-b pb-3"
                    >
                        <div class="flex items-start gap-2">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium">
                                    {{ item.product.name }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ money(item.product.priceIdr) }} /
                                    {{ item.product.unit }}
                                </p>
                            </div>
                            <input
                                v-model="item.quantity"
                                aria-label="Jumlah produk"
                                type="number"
                                min="0.001"
                                :step="item.product.decimalPlaces ? 0.001 : 1"
                                class="w-20 rounded-md border px-2 py-1 text-sm"
                            />
                            <button
                                class="px-2 text-sm text-destructive"
                                aria-label="Hapus produk"
                                @click="cart.splice(index, 1)"
                            >
                                Hapus
                            </button>
                        </div>
                        <label
                            v-if="canApplyDiscount"
                            class="flex items-center justify-between gap-2 text-xs text-muted-foreground"
                        >
                            Diskon item (IDR)
                            <input
                                v-model.number="item.discountIdr"
                                aria-label="Diskon item dalam rupiah"
                                type="number"
                                min="0"
                                step="1"
                                class="w-28 rounded-md border bg-background px-2 py-1 text-sm text-foreground"
                            />
                        </label>
                        <p
                            v-if="item.product.taxRateBasisPoints > 0"
                            class="text-xs text-muted-foreground"
                        >
                            Pajak
                            {{
                                (item.product.taxRateBasisPoints / 100).toFixed(
                                    2,
                                )
                            }}%: {{ money(cartAmounts[index]?.taxIdr ?? 0) }}
                        </p>
                    </div>
                </div>
                <div class="space-y-1 border-t pt-3 text-sm">
                    <p class="flex justify-between">
                        <span>Subtotal</span
                        ><span>{{ money(subtotalIdr) }}</span>
                    </p>
                    <p class="flex justify-between">
                        <span>Diskon</span
                        ><span>{{ money(discountTotalIdr) }}</span>
                    </p>
                    <p class="flex justify-between">
                        <span>Pajak</span><span>{{ money(taxTotalIdr) }}</span>
                    </p>
                    <p class="flex justify-between border-t pt-2 font-semibold">
                        <span>Total</span><span>{{ money(totalIdr) }}</span>
                    </p>
                </div>
                <label class="block space-y-1 text-sm"
                    >Metode pembayaran<select
                        v-model="paymentMethod"
                        class="w-full rounded-md border bg-background px-3 py-2"
                    >
                        <option value="cash">Tunai</option>
                        <option value="qris">QRIS (manual)</option>
                        <option value="debit">Debit (manual)</option>
                        <option value="transfer">Transfer (manual)</option>
                    </select></label
                >
                <label
                    v-if="paymentMethod === 'cash'"
                    class="block space-y-1 text-sm"
                    >Uang diterima (Rp)<input
                        v-model.number="cashReceivedIdr"
                        type="number"
                        min="0"
                        step="1"
                        class="w-full rounded-md border bg-background px-3 py-2"
                    /><span
                        v-if="cashReceivedIdr >= totalIdr && totalIdr > 0"
                        class="block text-xs text-muted-foreground"
                        >Kembalian {{ money(changeIdr) }}</span
                    ></label
                >
                <template v-else
                    ><label class="block space-y-1 text-sm"
                        >Referensi pembayaran<input
                            v-model="paymentReference"
                            maxlength="120"
                            class="w-full rounded-md border bg-background px-3 py-2" /></label
                    ><label class="flex items-start gap-2 text-xs"
                        ><input
                            v-model="paymentConfirmed"
                            type="checkbox"
                            class="mt-0.5"
                        /><span
                            >Saya sudah memeriksa dan menerima pembayaran
                            non-tunai ini.</span
                        ></label
                    ></template
                >
                <p
                    v-if="
                        saleForm.errors.items ||
                        saleForm.errors.payment_method ||
                        saleForm.errors.cash_received_idr ||
                        saleForm.errors.payment_confirmed
                    "
                    class="text-sm text-destructive"
                >
                    {{
                        saleForm.errors.items ||
                        saleForm.errors.payment_method ||
                        saleForm.errors.cash_received_idr ||
                        saleForm.errors.payment_confirmed
                    }}
                </p>
                <button
                    :disabled="
                        !canCheckout ||
                        cart.length === 0 ||
                        saleForm.processing ||
                        (paymentMethod === 'cash' &&
                            cashReceivedIdr < totalIdr) ||
                        (paymentMethod !== 'cash' && !paymentConfirmed)
                    "
                    class="w-full rounded-md bg-primary px-4 py-3 font-medium text-primary-foreground disabled:opacity-50"
                    @click="completeCheckout"
                >
                    {{
                        saleForm.processing
                            ? 'Menyimpan transaksi…'
                            : 'Bayar dan selesaikan'
                    }}
                </button>
            </aside>
        </div>
    </main>
</template>
