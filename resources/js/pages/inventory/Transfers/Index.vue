<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { store, dispatch, receive, reject } from '@/routes/tenant/branches/inventory/transfers';

interface Warehouse { id: number; name: string }
interface Product { id: number; name: string; sku: string }
interface TransferItem { product: string; sku: string; quantity: string }
interface WorkflowEvent { type: string; actor: string; reason: string | null; createdAt: string | null }
interface Transfer { id: number; number: string; status: string; source: string; destination: string; reason: string; rejectionReason: string | null; items: TransferItem[]; events: WorkflowEvent[] }

const props = defineProps<{ tenant: { slug: string }; branch: { slug: string }; warehouses: Warehouse[]; products: Product[]; transfers: Transfer[]; canManageTransfers: boolean }>();
const form = useForm({ source_warehouse_id: '', destination_warehouse_id: '', product_id: '', quantity: '1', reason: '', reference: '', idempotency_key: crypto.randomUUID(), items: [] as Array<{ product_id: number; quantity: string }> });
const args = { tenant: props.tenant.slug, branch: props.branch.slug };

function submit(): void {
    form.transform((data) => ({ ...data, source_warehouse_id: Number(data.source_warehouse_id), destination_warehouse_id: Number(data.destination_warehouse_id), items: [{ product_id: Number(data.product_id), quantity: data.quantity }] }))
        .post(store.url(args), { preserveScroll: true, onSuccess: () => { form.reset('quantity', 'reason', 'reference'); form.idempotency_key = crypto.randomUUID(); } });
}

function dispatchTransfer(transfer: Transfer): void {
    router.post(dispatch.url({ ...args, transfer: transfer.id }), {}, { preserveScroll: true });
}

function receiveTransfer(transfer: Transfer): void {
    router.post(receive.url({ ...args, transfer: transfer.id }), {}, { preserveScroll: true });
}

function rejectTransfer(transfer: Transfer): void {
    const reason = window.prompt('Alasan penolakan transfer:');
    if (reason?.trim()) router.post(reject.url({ ...args, transfer: transfer.id }), { reason }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Transfer stok" />
    <main class="space-y-6 p-4 md:p-6">
        <header><h1 class="text-2xl font-semibold">Transfer stok</h1><p class="text-sm text-muted-foreground">Stok sumber berkurang saat transfer disetujui dan dikirim. Saldo tujuan bertambah saat barang diterima.</p></header>
        <form v-if="canManageTransfers" class="grid gap-3 rounded-xl border p-5 md:grid-cols-2" @submit.prevent="submit">
            <h2 class="font-semibold md:col-span-2">Ajukan transfer</h2>
            <label class="space-y-1 text-sm">Gudang sumber<select v-model="form.source_warehouse_id" required class="w-full rounded-md border bg-background px-3 py-2"><option value="">Pilih gudang</option><option v-for="warehouse in warehouses" :key="warehouse.id" :value="String(warehouse.id)">{{ warehouse.name }}</option></select></label>
            <label class="space-y-1 text-sm">Gudang tujuan<select v-model="form.destination_warehouse_id" required class="w-full rounded-md border bg-background px-3 py-2"><option value="">Pilih gudang</option><option v-for="warehouse in warehouses" :key="warehouse.id" :value="String(warehouse.id)" :disabled="form.source_warehouse_id === String(warehouse.id)">{{ warehouse.name }}</option></select></label>
            <label class="space-y-1 text-sm">Produk<select v-model="form.product_id" required class="w-full rounded-md border bg-background px-3 py-2"><option value="">Pilih produk</option><option v-for="product in products" :key="product.id" :value="String(product.id)">{{ product.name }} · {{ product.sku }}</option></select></label>
            <label class="space-y-1 text-sm">Jumlah<input v-model="form.quantity" required inputmode="decimal" class="w-full rounded-md border bg-background px-3 py-2" /></label>
            <label class="space-y-1 text-sm md:col-span-2">Alasan<input v-model="form.reason" required maxlength="255" class="w-full rounded-md border bg-background px-3 py-2" /></label>
            <label class="space-y-1 text-sm md:col-span-2">Referensi<input v-model="form.reference" maxlength="120" class="w-full rounded-md border bg-background px-3 py-2" /></label>
            <p v-if="form.errors.items || form.errors.source_warehouse_id" class="text-sm text-destructive md:col-span-2">{{ form.errors.items || form.errors.source_warehouse_id }}</p>
            <button :disabled="form.processing || warehouses.length < 2" class="w-fit rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground">Ajukan transfer</button>
        </form>
        <section class="space-y-3">
            <h2 class="text-lg font-semibold">Riwayat transfer</h2>
            <p v-if="transfers.length === 0" class="rounded-xl border p-5 text-sm text-muted-foreground">Belum ada transfer.</p>
            <article v-for="transfer in transfers" :key="transfer.id" class="space-y-3 rounded-xl border p-4">
                <div class="flex flex-wrap items-center justify-between gap-3"><div><h3 class="font-medium">{{ transfer.number }} · {{ transfer.source }} → {{ transfer.destination }}</h3><p class="text-sm text-muted-foreground">{{ transfer.reason }}</p></div><span class="rounded-full border px-2 py-1 text-xs">{{ transfer.status }}</span></div>
                <ul class="text-sm"><li v-for="item in transfer.items" :key="item.sku">{{ item.product }} · {{ item.sku }} · {{ item.quantity }}</li></ul>
                <ol v-if="transfer.events.length" class="space-y-1 border-l pl-3 text-xs text-muted-foreground"><li v-for="(event, index) in transfer.events" :key="`${transfer.id}-${index}`">{{ event.type }} · {{ event.actor }} · {{ event.createdAt }}<span v-if="event.reason"> · {{ event.reason }}</span></li></ol>
                <p v-if="transfer.rejectionReason" class="text-sm text-destructive">Ditolak: {{ transfer.rejectionReason }}</p>
                <div v-if="canManageTransfers" class="flex flex-wrap gap-2">
                    <button v-if="transfer.status === 'submitted'" type="button" class="rounded-md bg-primary px-3 py-2 text-sm text-primary-foreground" @click="dispatchTransfer(transfer)">Setujui & dispatch</button>
                    <button v-if="transfer.status === 'submitted'" type="button" class="rounded-md border px-3 py-2 text-sm" @click="rejectTransfer(transfer)">Tolak</button>
                    <button v-if="transfer.status === 'in_transit'" type="button" class="rounded-md bg-primary px-3 py-2 text-sm text-primary-foreground" @click="receiveTransfer(transfer)">Terima penuh</button>
                </div>
            </article>
        </section>
    </main>
</template>
