<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { index as terminalIndex } from '@/routes/tenant/branches/pos';
import { index as salesIndex, show } from '@/routes/tenant/branches/pos/sales';

interface Sale {
    id: number;
    saleNumber: string;
    soldAt: string;
    cashier: string;
    register: string;
    totalIdr: number;
}
const props = defineProps<{
    tenant: { slug: string };
    branch: { slug: string };
    sales: {
        data: Sale[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: { from?: string; to?: string; cashier_id?: number };
    cashiers: { id: number; name: string }[];
}>();
const args = { tenant: props.tenant.slug, branch: props.branch.slug };
const filters = reactive({
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
    cashier_id: props.filters.cashier_id
        ? String(props.filters.cashier_id)
        : '',
});
const money = (amount: number): string =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(amount);
function applyFilters(): void {
    router.get(
        salesIndex.url(args),
        {
            from: filters.from || undefined,
            to: filters.to || undefined,
            cashier_id: filters.cashier_id || undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
}
</script>

<template>
    <Head title="Riwayat penjualan" />
    <main class="space-y-5 p-4 md:p-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold">Riwayat penjualan</h1>
                <p class="text-sm text-muted-foreground">
                    Transaksi kasir outlet ini.
                </p>
            </div>
            <Link
                :href="terminalIndex.url(args)"
                class="rounded-md border px-4 py-2 text-sm"
                >Kembali ke kasir</Link
            >
        </header>
        <form
            class="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-4"
            @submit.prevent="applyFilters"
        >
            <label class="space-y-1 text-sm"
                >Dari tanggal<input
                    v-model="filters.from"
                    type="date"
                    class="w-full rounded-md border bg-background px-3 py-2" /></label
            ><label class="space-y-1 text-sm"
                >Sampai tanggal<input
                    v-model="filters.to"
                    type="date"
                    class="w-full rounded-md border bg-background px-3 py-2" /></label
            ><label class="space-y-1 text-sm"
                >Kasir<select
                    v-model="filters.cashier_id"
                    class="w-full rounded-md border bg-background px-3 py-2"
                >
                    <option value="">Semua kasir</option>
                    <option
                        v-for="cashier in cashiers"
                        :key="cashier.id"
                        :value="String(cashier.id)"
                    >
                        {{ cashier.name }}
                    </option>
                </select></label
            ><button
                class="self-end rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground"
            >
                Terapkan filter
            </button>
        </form>
        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="bg-muted/50">
                    <tr>
                        <th class="p-3">Struk</th>
                        <th class="p-3">Waktu</th>
                        <th class="p-3">Register</th>
                        <th class="p-3">Kasir</th>
                        <th class="p-3">Total</th>
                        <th class="p-3"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="sale in sales.data"
                        :key="sale.id"
                        class="border-t"
                    >
                        <td class="p-3 font-medium">{{ sale.saleNumber }}</td>
                        <td class="p-3">
                            {{ new Date(sale.soldAt).toLocaleString('id-ID') }}
                        </td>
                        <td class="p-3">{{ sale.register }}</td>
                        <td class="p-3">{{ sale.cashier }}</td>
                        <td class="p-3">{{ money(sale.totalIdr) }}</td>
                        <td class="p-3 text-right">
                            <Link
                                :href="show.url({ ...args, sale: sale.id })"
                                class="rounded-md border px-3 py-1.5"
                                >Detail / cetak</Link
                            >
                        </td>
                    </tr>
                    <tr v-if="sales.data.length === 0">
                        <td
                            colspan="6"
                            class="p-8 text-center text-muted-foreground"
                        >
                            Belum ada transaksi.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <nav v-if="sales.links.length > 3" class="flex flex-wrap gap-1">
            <a
                v-for="link in sales.links"
                :key="link.label"
                :href="link.url ?? undefined"
                :aria-current="link.active ? 'page' : undefined"
                class="rounded border px-3 py-2 text-sm"
                :class="{
                    'bg-primary text-primary-foreground': link.active,
                    'pointer-events-none opacity-50': link.url === null,
                }"
                v-html="link.label"
            />
        </nav>
    </main>
</template>
