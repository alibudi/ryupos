<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { index, exportMethod as exportReport } from '@/routes/tenant/branches/pos/reports';
import { index as terminalIndex } from '@/routes/tenant/branches/pos';

interface ReportSummary {
    salesCount: number;
    returnsCount: number;
    grossSalesIdr: number;
    discountIdr: number;
    returnsBeforeTaxIdr: number;
    netSalesIdr: number;
    taxCollectedIdr: number;
    refundsIdr: number;
    netCollectedIdr: number;
    cashInIdr: number;
    cashOutIdr: number;
    cashRefundIdr: number;
}
const props = defineProps<{
    tenant: { slug: string };
    branch: { slug: string };
    filters: { from?: string; to?: string; register_id?: number };
    summary: ReportSummary;
    paymentMethods: { method: string; salesAmountIdr: number; refundAmountIdr: number }[];
    products: { productId: number; name: string; soldQuantity: string; returnedQuantity: string; salesIdr: number; refundIdr: number }[];
    shifts: { id: number; register: string; cashier: string; closedBy: string | null; closedAt: string | null; expectedCashIdr: number; countedCashIdr: number | null; varianceIdr: number | null }[];
    registers: { id: number; name: string }[];
}>();
const args = { tenant: props.tenant.slug, branch: props.branch.slug };
const filters = reactive({ from: props.filters.from ?? '', to: props.filters.to ?? '', register_id: props.filters.register_id ? String(props.filters.register_id) : '' });
const money = (amount: number): string => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(amount);
function query(): { from?: string; to?: string; register_id?: number } {
    return { from: filters.from || undefined, to: filters.to || undefined, register_id: filters.register_id ? Number(filters.register_id) : undefined };
}
function applyFilters(): void {
    router.get(index.url(args), query(), { preserveState: true, preserveScroll: true });
}
const downloadHref = exportReport.url(args, { query: query() });
</script>

<template>
    <Head title="Laporan POS" />
    <main class="space-y-5 p-4 md:p-6">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div><h1 class="text-2xl font-semibold">Laporan POS</h1><p class="text-sm text-muted-foreground">Penjualan bersih sebelum pajak, refund, metode pembayaran, produk, dan rekonsiliasi shift.</p></div>
            <div class="flex gap-2"><a :href="downloadHref" class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground">Unduh CSV</a><Link :href="terminalIndex.url(args)" class="rounded-md border px-4 py-2 text-sm">Kasir</Link></div>
        </header>
        <form class="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="applyFilters">
            <label class="space-y-1 text-sm">Dari tanggal<input v-model="filters.from" type="date" class="w-full rounded-md border bg-background px-3 py-2" /></label>
            <label class="space-y-1 text-sm">Sampai tanggal<input v-model="filters.to" type="date" class="w-full rounded-md border bg-background px-3 py-2" /></label>
            <label class="space-y-1 text-sm">Register<select v-model="filters.register_id" class="w-full rounded-md border bg-background px-3 py-2"><option value="">Semua register</option><option v-for="register in registers" :key="register.id" :value="String(register.id)">{{ register.name }}</option></select></label>
            <button class="self-end rounded-md border px-4 py-2 text-sm">Terapkan filter</button>
        </form>
        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <article v-for="card in [
                { label: 'Gross penjualan', value: summary.grossSalesIdr },
                { label: 'Diskon', value: summary.discountIdr },
                { label: 'Retur sebelum pajak', value: summary.returnsBeforeTaxIdr },
                { label: 'Net sales', value: summary.netSalesIdr },
                { label: 'Pajak setelah refund', value: summary.taxCollectedIdr },
                { label: 'Net terkumpul', value: summary.netCollectedIdr },
                { label: 'Refund', value: summary.refundsIdr },
                { label: 'Kas masuk / keluar', value: summary.cashInIdr - summary.cashOutIdr - summary.cashRefundIdr },
            ]" :key="card.label" class="rounded-xl border bg-card p-4"><p class="text-sm text-muted-foreground">{{ card.label }}</p><p class="mt-1 text-xl font-semibold">{{ money(card.value) }}</p></article>
        </section>
        <p class="text-sm text-muted-foreground">{{ summary.salesCount }} penjualan · {{ summary.returnsCount }} retur</p>
        <div class="grid gap-5 xl:grid-cols-2">
            <section class="space-y-3 rounded-xl border p-4"><h2 class="font-semibold">Metode pembayaran</h2><div class="overflow-x-auto"><table class="w-full text-sm"><thead class="text-left text-muted-foreground"><tr><th class="py-2">Metode</th><th class="py-2">Penjualan</th><th class="py-2">Refund</th><th class="py-2">Net</th></tr></thead><tbody><tr v-for="method in paymentMethods" :key="method.method" class="border-t"><td class="py-2 font-medium">{{ method.method.toUpperCase() }}</td><td class="py-2">{{ money(method.salesAmountIdr) }}</td><td class="py-2">{{ money(method.refundAmountIdr) }}</td><td class="py-2">{{ money(method.salesAmountIdr - method.refundAmountIdr) }}</td></tr><tr v-if="paymentMethods.length === 0"><td colspan="4" class="py-5 text-center text-muted-foreground">Belum ada pembayaran.</td></tr></tbody></table></div></section>
            <section class="space-y-3 rounded-xl border p-4"><h2 class="font-semibold">Produk terjual dan diretur</h2><div class="max-h-80 overflow-auto"><table class="w-full text-sm"><thead class="sticky top-0 bg-card text-left text-muted-foreground"><tr><th class="py-2">Produk</th><th class="py-2">Terjual</th><th class="py-2">Retur</th><th class="py-2">Penjualan</th></tr></thead><tbody><tr v-for="product in products" :key="product.productId" class="border-t"><td class="py-2">{{ product.name }}</td><td class="py-2">{{ product.soldQuantity }}</td><td class="py-2">{{ product.returnedQuantity }}</td><td class="py-2">{{ money(product.salesIdr - product.refundIdr) }}</td></tr><tr v-if="products.length === 0"><td colspan="4" class="py-5 text-center text-muted-foreground">Belum ada penjualan.</td></tr></tbody></table></div></section>
        </div>
        <section class="space-y-3 rounded-xl border p-4"><h2 class="font-semibold">Rekonsiliasi shift tertutup</h2><div class="overflow-x-auto"><table class="w-full min-w-[720px] text-sm"><thead class="bg-muted/40 text-left"><tr><th class="p-2">Register / Kasir</th><th class="p-2">Ditutup</th><th class="p-2">Kas sistem</th><th class="p-2">Kas aktual</th><th class="p-2">Selisih</th><th class="p-2">Oleh</th></tr></thead><tbody><tr v-for="shift in shifts" :key="shift.id" class="border-t"><td class="p-2">{{ shift.register }} · {{ shift.cashier }}</td><td class="p-2">{{ shift.closedAt ? new Date(shift.closedAt).toLocaleString('id-ID') : '—' }}</td><td class="p-2">{{ money(shift.expectedCashIdr) }}</td><td class="p-2">{{ shift.countedCashIdr === null ? '—' : money(shift.countedCashIdr) }}</td><td class="p-2" :class="(shift.varianceIdr ?? 0) < 0 ? 'text-destructive' : ''">{{ shift.varianceIdr === null ? '—' : money(shift.varianceIdr) }}</td><td class="p-2">{{ shift.closedBy ?? '—' }}</td></tr><tr v-if="shifts.length === 0"><td colspan="6" class="p-5 text-center text-muted-foreground">Belum ada shift tertutup pada filter ini.</td></tr></tbody></table></div></section>
    </main>
</template>
