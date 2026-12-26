<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { index as terminalIndex } from '@/routes/tenant/branches/pos';
import { index as salesIndex } from '@/routes/tenant/branches/pos/sales';
import { store as storeReturn } from '@/routes/tenant/branches/pos/sales/returns';

interface ReceiptSale {
    id: number;
    saleNumber: string;
    soldAt: string;
    cashier: string;
    register: string;
    subtotalIdr: number;
    discountIdr: number;
    taxIdr: number;
    totalIdr: number;
    returns: {
        returnNumber: string;
        reason: string;
        actor: string;
        returnedAt: string;
        refundMethod: string;
        refundAmountIdr: number;
        refundReference: string | null;
    }[];
    items: {
        id: number;
        name: string;
        sku: string;
        quantity: string;
        remainingQuantity: string;
        unitPriceIdr: number;
        discountIdr: number;
        taxIdr: number;
        taxRateBasisPoints: number;
        lineTotalIdr: number;
    }[];
    payments: {
        method: string;
        amountIdr: number;
        cashReceivedIdr: number | null;
        changeIdr: number;
        reference: string | null;
    }[];
}
const props = defineProps<{
    tenant: { slug: string };
    branch: { slug: string };
    sale: ReceiptSale;
    canManageReturns: boolean;
    canRestockReturns: boolean;
}>();
const args = { tenant: props.tenant.slug, branch: props.branch.slug };
const originalMethod = computed(() => props.sale.payments[0]?.method ?? '');
const refundError = computed(() => (returnForm.errors as Record<string, string>).refund);
const returnForm = useForm({
    reason: '',
    idempotency_key: crypto.randomUUID(),
    payment_confirmed: false,
    refund_reference: '',
    items: props.sale.items.filter((item) => Number(item.remainingQuantity) > 0).map((item) => ({
        sale_item_id: item.id,
        quantity: '0',
        restock: false,
    })),
});
const money = (amount: number): string =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(amount);
function printReceipt(): void {
    window.print();
}
function submitReturn(): void {
    returnForm.items = returnForm.items.filter((item) => Number(item.quantity) > 0);
    returnForm.post(storeReturn.url({ ...args, sale: props.sale.id }), {
        onSuccess: () => {
            returnForm.reset();
            returnForm.idempotency_key = crypto.randomUUID();
        },
    });
}
</script>

<template>
    <Head :title="`Struk ${sale.saleNumber}`" />
    <main class="space-y-5 p-4 md:p-6">
        <header
            class="flex flex-wrap items-center justify-between gap-3 print:hidden"
        >
            <div>
                <h1 class="text-2xl font-semibold">Transaksi selesai</h1>
                <p class="text-sm text-muted-foreground">
                    Struk {{ sale.saleNumber }}
                </p>
            </div>
            <div class="flex gap-2">
                <Link
                    :href="salesIndex.url(args)"
                    class="rounded-md border px-4 py-2 text-sm"
                    >Riwayat</Link
                ><Link
                    :href="terminalIndex.url(args)"
                    class="rounded-md border px-4 py-2 text-sm"
                    >Kasir</Link
                ><button
                    class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground"
                    @click="printReceipt"
                >
                    Cetak struk
                </button>
            </div>
        </header>
        <article
            class="mx-auto max-w-lg space-y-5 rounded-xl border bg-card p-6 print:max-w-none print:border-0 print:p-0"
        >
            <header class="border-b pb-4 text-center">
                <h2 class="text-xl font-bold">RyuPOS</h2>
                <p class="mt-1 text-sm">{{ sale.register }}</p>
                <p class="mt-2 text-xs text-muted-foreground">
                    {{ new Date(sale.soldAt).toLocaleString('id-ID') }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ sale.saleNumber }} · {{ sale.cashier }}
                </p>
            </header>
            <div class="space-y-3">
                <div
                    v-for="(item, index) in sale.items"
                    :key="`${item.sku}-${index}`"
                    class="flex justify-between gap-4 text-sm"
                >
                    <div>
                        <p>{{ item.name }}</p>
                        <p class="text-xs text-muted-foreground">
                            {{ item.quantity }} × {{ money(item.unitPriceIdr) }}
                        </p>
                        <p
                            v-if="item.discountIdr > 0"
                            class="text-xs text-muted-foreground"
                        >
                            Diskon {{ money(item.discountIdr) }}
                        </p>
                        <p
                            v-if="item.taxRateBasisPoints > 0"
                            class="text-xs text-muted-foreground"
                        >
                            Pajak
                            {{ (item.taxRateBasisPoints / 100).toFixed(2) }}% ·
                            {{ money(item.taxIdr) }}
                        </p>
                    </div>
                    <span>{{ money(item.lineTotalIdr) }}</span>
                </div>
            </div>
            <div class="space-y-1 border-t pt-3 text-sm">
                <p class="flex justify-between">
                    <span>Subtotal</span
                    ><span>{{ money(sale.subtotalIdr) }}</span>
                </p>
                <p class="flex justify-between">
                    <span>Diskon</span
                    ><span>{{ money(sale.discountIdr) }}</span>
                </p>
                <p class="flex justify-between">
                    <span>Pajak</span><span>{{ money(sale.taxIdr) }}</span>
                </p>
                <p
                    class="flex justify-between border-t pt-2 text-base font-semibold"
                >
                    <span>Total</span><span>{{ money(sale.totalIdr) }}</span>
                </p>
            </div>
            <div
                v-for="payment in sale.payments"
                :key="payment.method"
                class="space-y-1 border-t pt-3 text-sm"
            >
                <p class="flex justify-between">
                    <span>Pembayaran · {{ payment.method.toUpperCase() }}</span
                    ><span>{{ money(payment.amountIdr) }}</span>
                </p>
                <p
                    v-if="payment.cashReceivedIdr !== null"
                    class="flex justify-between text-muted-foreground"
                >
                    <span>Tunai diterima</span
                    ><span>{{ money(payment.cashReceivedIdr) }}</span>
                </p>
                <p
                    v-if="payment.changeIdr > 0"
                    class="flex justify-between text-muted-foreground"
                >
                    <span>Kembalian</span
                    ><span>{{ money(payment.changeIdr) }}</span>
                </p>
                <p
                    v-if="payment.reference"
                    class="text-xs text-muted-foreground"
                >
                    Referensi: {{ payment.reference }}
                </p>
            </div>
            <p class="border-t pt-3 text-center text-xs text-muted-foreground">
                Terima kasih telah berbelanja.
            </p>
        </article>
        <section v-if="sale.returns.length" class="mx-auto max-w-lg space-y-3 rounded-xl border p-5 print:hidden">
            <h2 class="font-semibold">Riwayat retur</h2>
            <article v-for="saleReturn in sale.returns" :key="saleReturn.returnNumber" class="rounded-lg bg-muted/40 p-3 text-sm">
                <div class="flex justify-between gap-3"><strong>{{ saleReturn.returnNumber }}</strong><span>{{ money(saleReturn.refundAmountIdr) }}</span></div>
                <p>{{ saleReturn.reason }} · {{ saleReturn.refundMethod.toUpperCase() }}</p>
                <p class="text-xs text-muted-foreground">{{ saleReturn.actor }} · {{ new Date(saleReturn.returnedAt).toLocaleString('id-ID') }}<span v-if="saleReturn.refundReference"> · Ref {{ saleReturn.refundReference }}</span></p>
            </article>
        </section>
        <form v-if="canManageReturns && sale.items.some((item) => Number(item.remainingQuantity) > 0)" class="mx-auto max-w-lg space-y-4 rounded-xl border p-5 print:hidden" @submit.prevent="submitReturn">
            <div><h2 class="text-lg font-semibold">Proses retur</h2><p class="text-sm text-muted-foreground">Refund mengikuti metode pembayaran awal: {{ originalMethod.toUpperCase() }}.</p></div>
            <label class="block space-y-1 text-sm">Alasan retur<textarea v-model="returnForm.reason" required maxlength="500" class="w-full rounded-md border bg-background px-3 py-2" /></label>
            <div v-for="(returnItem, index) in returnForm.items" :key="returnItem.sale_item_id" class="grid gap-2 rounded-lg border p-3 sm:grid-cols-[1fr_7rem]">
                <div><p class="text-sm font-medium">{{ sale.items.find((item) => item.id === returnItem.sale_item_id)?.name }}</p><p class="text-xs text-muted-foreground">Sisa bisa diretur: {{ sale.items.find((item) => item.id === returnItem.sale_item_id)?.remainingQuantity }}</p></div>
                <label class="space-y-1 text-sm">Jumlah<input v-model="returnForm.items[index].quantity" type="number" min="0" :max="sale.items.find((item) => item.id === returnItem.sale_item_id)?.remainingQuantity" step="0.001" class="w-full rounded-md border bg-background px-2 py-1.5" /></label>
                <label v-if="canRestockReturns" class="flex items-center gap-2 text-sm sm:col-span-2"><input v-model="returnForm.items[index].restock" type="checkbox" /> Barang layak jual, masukkan kembali ke stok</label>
            </div>
            <template v-if="originalMethod !== 'cash'"><label class="flex items-center gap-2 text-sm"><input v-model="returnForm.payment_confirmed" type="checkbox" /> Refund non-tunai sudah dikonfirmasi manual</label><label class="block space-y-1 text-sm">Referensi refund<input v-model="returnForm.refund_reference" required maxlength="120" class="w-full rounded-md border bg-background px-3 py-2" /></label></template>
            <p v-if="returnForm.errors.items" class="text-sm text-destructive">{{ returnForm.errors.items }}</p>
            <p v-if="refundError" class="text-sm text-destructive">{{ refundError }}</p>
            <button :disabled="returnForm.processing || !returnForm.items.some((item) => Number(item.quantity) > 0)" class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground disabled:opacity-50">{{ returnForm.processing ? 'Memproses…' : 'Simpan retur' }}</button>
        </form>
    </main>
</template>
