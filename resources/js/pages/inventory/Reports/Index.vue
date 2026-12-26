<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import { exportMethod, index } from '@/routes/tenant/branches/inventory/reports';
import balanceRoutes from '@/routes/tenant/branches/inventory/reports/balances';

interface Warehouse { id: number; name: string }
interface Category { id: number; name: string }
interface Movement { id: number; postedAt: string; warehouse: string; product: string; sku: string; type: string; direction: string; quantity: string; reference: string; actor: string }
const props = defineProps<{
    tenant: { slug: string };
    branch: { slug: string };
    warehouses: Warehouse[];
    categories: Category[];
    filters: { from?: string; to?: string; warehouse_id?: string | number; category_id?: string | number };
    balances: Array<{ warehouse: string; product: string; sku: string; quantity: string; indicativeValueIdr: string }>;
    movements: { data: Movement[]; links: Array<{ url: string | null; label: string; active: boolean }> };
    canExport: boolean;
}>();
const args = { tenant: props.tenant.slug, branch: props.branch.slug };
const filters = reactive({ from: String(props.filters.from ?? ''), to: String(props.filters.to ?? ''), warehouse_id: String(props.filters.warehouse_id ?? ''), category_id: String(props.filters.category_id ?? '') });
const query = computed(() => ({ from: filters.from || undefined, to: filters.to || undefined, warehouse_id: filters.warehouse_id || undefined, category_id: filters.category_id || undefined }));
const money = (amount: string): string => `Rp ${BigInt(amount).toLocaleString('id-ID')}`;

function applyFilters(): void {
    router.get(index.url(args), query.value, { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <Head title="Laporan inventory" />
    <main class="space-y-6 p-4 md:p-6">
        <header><h1 class="text-2xl font-semibold">Laporan inventory</h1><p class="text-sm text-muted-foreground">Saldo saat ini dan histori pergerakan berdasarkan ledger.</p></header>
        <form class="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 xl:grid-cols-5" @submit.prevent="applyFilters">
            <label class="space-y-1 text-sm">Dari tanggal<input v-model="filters.from" type="date" class="w-full rounded-md border bg-background px-3 py-2" /></label>
            <label class="space-y-1 text-sm">Sampai tanggal<input v-model="filters.to" type="date" class="w-full rounded-md border bg-background px-3 py-2" /></label>
            <label class="space-y-1 text-sm">Gudang<select v-model="filters.warehouse_id" class="w-full rounded-md border bg-background px-3 py-2"><option value="">Semua gudang</option><option v-for="warehouse in warehouses" :key="warehouse.id" :value="String(warehouse.id)">{{ warehouse.name }}</option></select></label>
            <label class="space-y-1 text-sm">Kategori<select v-model="filters.category_id" class="w-full rounded-md border bg-background px-3 py-2"><option value="">Semua kategori</option><option v-for="category in categories" :key="category.id" :value="String(category.id)">{{ category.name }}</option></select></label>
            <div class="flex flex-wrap items-end gap-2"><button class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground">Terapkan</button><a v-if="canExport" :href="exportMethod.url(args, { query: query })" class="rounded-md border px-4 py-2 text-sm">Export movement</a><a v-if="canExport" :href="balanceRoutes.export.url(args, { query: { warehouse_id: query.warehouse_id, category_id: query.category_id } })" class="rounded-md border px-4 py-2 text-sm">Export saldo</a></div>
        </form>
        <section class="space-y-3">
            <h2 class="text-lg font-semibold">Saldo stok saat ini</h2>
            <div class="overflow-x-auto rounded-xl border"><table class="w-full min-w-[680px] text-left text-sm"><thead class="bg-muted/50"><tr><th class="p-3">Gudang</th><th class="p-3">Produk</th><th class="p-3">SKU</th><th class="p-3">Saldo</th><th class="p-3">Nilai indikatif*</th></tr></thead><tbody><tr v-for="(balance, index) in balances" :key="`${balance.warehouse}-${balance.sku}-${index}`" class="border-t"><td class="p-3">{{ balance.warehouse }}</td><td class="p-3">{{ balance.product }}</td><td class="p-3">{{ balance.sku }}</td><td class="p-3">{{ balance.quantity }}</td><td class="p-3">{{ money(balance.indicativeValueIdr) }}</td></tr><tr v-if="balances.length === 0"><td colspan="5" class="p-8 text-center text-muted-foreground">Belum ada saldo untuk filter ini.</td></tr></tbody></table></div>
            <p class="text-xs text-muted-foreground">* Perkiraan saldo × harga beli referensi; bukan nilai persediaan akuntansi atau COGS.</p>
        </section>
        <section class="overflow-x-auto rounded-xl border">
            <table class="w-full min-w-[850px] text-left text-sm"><thead class="bg-muted/50"><tr><th class="p-3">Waktu</th><th class="p-3">Gudang</th><th class="p-3">Produk</th><th class="p-3">Tipe</th><th class="p-3">Masuk</th><th class="p-3">Keluar</th><th class="p-3">Referensi</th><th class="p-3">Pengguna</th></tr></thead>
                <tbody><tr v-for="movement in movements.data" :key="movement.id" class="border-t"><td class="p-3">{{ movement.postedAt }}</td><td class="p-3">{{ movement.warehouse }}</td><td class="p-3">{{ movement.product }} · {{ movement.sku }}</td><td class="p-3">{{ movement.type }}</td><td class="p-3">{{ movement.direction === 'in' ? movement.quantity : '—' }}</td><td class="p-3">{{ movement.direction === 'out' ? movement.quantity : '—' }}</td><td class="p-3">{{ movement.reference }}</td><td class="p-3">{{ movement.actor }}</td></tr><tr v-if="movements.data.length === 0"><td colspan="8" class="p-8 text-center text-muted-foreground">Belum ada pergerakan stok pada periode ini.</td></tr></tbody>
            </table>
            <nav v-if="movements.links.length > 3" class="flex flex-wrap gap-1 border-t p-3"><a v-for="link in movements.links" :key="link.label" :href="link.url ?? undefined" :aria-current="link.active ? 'page' : undefined" class="rounded border px-3 py-2 text-sm" :class="{ 'bg-primary text-primary-foreground': link.active, 'pointer-events-none opacity-50': link.url === null }" v-html="link.label" /></nav>
        </section>
    </main>
</template>
