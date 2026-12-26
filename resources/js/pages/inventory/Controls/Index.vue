<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { store as storeAdjustment } from '@/routes/tenant/branches/inventory/adjustments';
import { approve, index as controlsIndex, reject } from '@/routes/tenant/branches/inventory/controls';
import { store as startOpname, submit as submitOpname } from '@/routes/tenant/branches/inventory/opnames';

interface Product { id: number; name: string; sku: string }
interface Warehouse { id: number; name: string }
interface ControlItem { productId: number; product: string; sku: string; snapshotQuantity: string | null; countedQuantity: string | null; adjustmentQuantity: string | null }
interface WorkflowEvent { type: string; actor: string; reason: string | null; createdAt: string | null }
interface Document { id: number; number: string; type: string; status: string; warehouse: string; createdBy: string; reason: string; items: ControlItem[]; submittedByUserId: number | null; events: WorkflowEvent[] }

const props = defineProps<{
    tenant: { slug: string };
    branch: { slug: string };
    products: Product[];
    warehouses: Warehouse[];
    documents: Document[];
    permissions: { submitAdjustments: boolean; approveAdjustments: boolean; submitOpnames: boolean; approveOpnames: boolean };
}>();

const adjustmentForm = useForm({ warehouse_id: '', product_id: '', direction: 'increase', quantity: '1', reason: '', reference: '', idempotency_key: crypto.randomUUID(), items: [] as Array<{ product_id: number; direction: string; quantity: string }> });
const opnameForm = useForm({ warehouse_id: '', reason: 'Stock opname berkala', idempotency_key: crypto.randomUUID() });
const countForm = useForm<{ items: Array<{ product_id: number; counted_quantity: string }> }>({ items: [] });
const countingDocument = ref<Document | null>(null);
const args = { tenant: props.tenant.slug, branch: props.branch.slug };

function submitAdjustment(): void {
    adjustmentForm.transform((data) => ({ ...data, warehouse_id: Number(data.warehouse_id), items: [{ product_id: Number(data.product_id), direction: data.direction, quantity: data.quantity }] }))
        .post(storeAdjustment.url(args), { preserveScroll: true, onSuccess: () => { adjustmentForm.reset('quantity', 'reason', 'reference'); adjustmentForm.idempotency_key = crypto.randomUUID(); } });
}

function createOpname(): void {
    opnameForm.transform((data) => ({ ...data, warehouse_id: Number(data.warehouse_id) }))
        .post(startOpname.url(args), { preserveScroll: true, onSuccess: () => { opnameForm.reset('reason'); opnameForm.idempotency_key = crypto.randomUUID(); } });
}

function editCounts(document: Document): void {
    countingDocument.value = document;
    countForm.items = document.items.map((item) => ({ product_id: item.productId, counted_quantity: item.countedQuantity ?? item.snapshotQuantity ?? '0.000' }));
}

function submitCounts(): void {
    if (countingDocument.value === null) return;
    countForm.post(submitOpname.url({ ...args, document: countingDocument.value.id }), { preserveScroll: true, onSuccess: () => { countingDocument.value = null; countForm.reset(); } });
}

function approveDocument(document: Document): void {
    router.post(approve.url({ ...args, document: document.id }), {}, { preserveScroll: true });
}

function rejectDocument(document: Document): void {
    const reason = window.prompt('Alasan penolakan dokumen:');
    if (reason?.trim()) router.post(reject.url({ ...args, document: document.id }), { reason }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Adjustment dan stock opname" />
    <main class="space-y-6 p-4 md:p-6">
        <header><h1 class="text-2xl font-semibold">Adjustment & stock opname</h1><p class="text-sm text-muted-foreground">Perubahan saldo harus diajukan dan disetujui pengguna lain.</p></header>

        <div class="grid gap-5 xl:grid-cols-2">
            <form v-if="permissions.submitAdjustments" class="space-y-3 rounded-xl border p-5" @submit.prevent="submitAdjustment">
                <h2 class="font-semibold">Ajukan adjustment</h2>
                <label class="block space-y-1 text-sm">Gudang<select v-model="adjustmentForm.warehouse_id" required class="w-full rounded-md border bg-background px-3 py-2"><option value="">Pilih gudang</option><option v-for="warehouse in warehouses" :key="warehouse.id" :value="String(warehouse.id)">{{ warehouse.name }}</option></select></label>
                <label class="block space-y-1 text-sm">Produk<select v-model="adjustmentForm.product_id" required class="w-full rounded-md border bg-background px-3 py-2"><option value="">Pilih produk</option><option v-for="product in products" :key="product.id" :value="String(product.id)">{{ product.name }} · {{ product.sku }}</option></select></label>
                <div class="grid grid-cols-2 gap-3"><label class="space-y-1 text-sm">Arah<select v-model="adjustmentForm.direction" class="w-full rounded-md border bg-background px-3 py-2"><option value="increase">Tambah</option><option value="decrease">Kurangi</option></select></label><label class="space-y-1 text-sm">Jumlah<input v-model="adjustmentForm.quantity" required inputmode="decimal" class="w-full rounded-md border bg-background px-3 py-2" /></label></div>
                <label class="block space-y-1 text-sm">Alasan<input v-model="adjustmentForm.reason" required maxlength="255" class="w-full rounded-md border bg-background px-3 py-2" /></label>
                <label class="block space-y-1 text-sm">Referensi<input v-model="adjustmentForm.reference" maxlength="120" class="w-full rounded-md border bg-background px-3 py-2" /></label>
                <p v-if="adjustmentForm.errors.items || adjustmentForm.errors.reason" class="text-sm text-destructive">{{ adjustmentForm.errors.items || adjustmentForm.errors.reason }}</p>
                <button :disabled="adjustmentForm.processing || warehouses.length === 0 || products.length === 0" class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground">Ajukan adjustment</button>
            </form>

            <form v-if="permissions.submitOpnames" class="space-y-3 rounded-xl border p-5" @submit.prevent="createOpname">
                <h2 class="font-semibold">Mulai stock opname</h2>
                <p class="text-sm text-muted-foreground">Sistem menyimpan snapshot seluruh produk aktif di gudang. Pergerakan setelah snapshot membuat approval ditolak agar hitungan diperiksa ulang.</p>
                <label class="block space-y-1 text-sm">Gudang<select v-model="opnameForm.warehouse_id" required class="w-full rounded-md border bg-background px-3 py-2"><option value="">Pilih gudang</option><option v-for="warehouse in warehouses" :key="warehouse.id" :value="String(warehouse.id)">{{ warehouse.name }}</option></select></label>
                <label class="block space-y-1 text-sm">Alasan<input v-model="opnameForm.reason" required maxlength="255" class="w-full rounded-md border bg-background px-3 py-2" /></label>
                <button :disabled="opnameForm.processing || warehouses.length === 0 || products.length === 0" class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground">Buat snapshot opname</button>
            </form>
        </div>

        <section v-if="countingDocument" class="space-y-4 rounded-xl border p-5">
            <h2 class="font-semibold">Hitung fisik · {{ countingDocument.number }}</h2>
            <form class="space-y-3" @submit.prevent="submitCounts">
                <label v-for="(item, index) in countForm.items" :key="item.product_id" class="grid grid-cols-2 items-center gap-3 text-sm">
                    <span>{{ countingDocument.items[index]?.product }} · snapshot {{ countingDocument.items[index]?.snapshotQuantity }}</span>
                    <input v-model="item.counted_quantity" required inputmode="decimal" :aria-label="`Hitung fisik ${countingDocument.items[index]?.product}`" class="rounded-md border bg-background px-3 py-2" />
                </label>
                <button :disabled="countForm.processing" class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground">Kirim hitungan untuk approval</button>
            </form>
        </section>

        <section class="space-y-3">
            <h2 class="text-lg font-semibold">Dokumen terbaru</h2>
            <p v-if="documents.length === 0" class="rounded-xl border p-5 text-sm text-muted-foreground">Belum ada adjustment atau opname.</p>
            <article v-for="document in documents" :key="document.id" class="space-y-3 rounded-xl border p-4">
                <div class="flex flex-wrap items-start justify-between gap-3"><div><h3 class="font-medium">{{ document.number }} · {{ document.type === 'adjustment' ? 'Adjustment' : 'Stock opname' }}</h3><p class="text-sm text-muted-foreground">{{ document.warehouse }} · {{ document.createdBy }} · {{ document.reason }}</p></div><span class="rounded-full border px-2 py-1 text-xs">{{ document.status }}</span></div>
                <ul class="grid gap-1 text-sm sm:grid-cols-2"><li v-for="item in document.items" :key="item.productId">{{ item.product }} · {{ document.type === 'adjustment' ? item.adjustmentQuantity : `${item.snapshotQuantity} → ${item.countedQuantity ?? 'belum dihitung'}` }}</li></ul>
                <ol v-if="document.events.length" class="space-y-1 border-l pl-3 text-xs text-muted-foreground"><li v-for="(event, index) in document.events" :key="`${document.id}-${index}`">{{ event.type }} · {{ event.actor }} · {{ event.createdAt }}<span v-if="event.reason"> · {{ event.reason }}</span></li></ol>
                <div class="flex flex-wrap gap-2">
                    <button v-if="document.type === 'opname' && document.status === 'draft' && permissions.submitOpnames" type="button" class="rounded-md border px-3 py-2 text-sm" @click="editCounts(document)">Isi hitungan</button>
                    <button v-if="document.status === 'submitted' && document.submittedByUserId !== $page.props.auth.user.id && (document.type === 'adjustment' ? permissions.approveAdjustments : permissions.approveOpnames)" type="button" class="rounded-md bg-primary px-3 py-2 text-sm text-primary-foreground" @click="approveDocument(document)">Setujui & posting</button>
                    <button v-if="document.status === 'submitted' && document.submittedByUserId !== $page.props.auth.user.id && (document.type === 'adjustment' ? permissions.approveAdjustments : permissions.approveOpnames)" type="button" class="rounded-md border px-3 py-2 text-sm" @click="rejectDocument(document)">Tolak</button>
                </div>
            </article>
        </section>
    </main>
</template>
