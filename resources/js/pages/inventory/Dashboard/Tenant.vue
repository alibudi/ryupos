<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

interface OutletSummary { outlet: string; warehouseCount: number; productLines: number }
interface Balance { outlet: string; warehouse: string; product: string; sku: string; quantity: string }
const props = defineProps<{
    tenant: { name: string; slug: string };
    outletSummary: OutletSummary[];
    balances: Balance[];
}>();
</script>

<template>
    <Head title="Ringkasan inventory lintas outlet" />
    <main class="mx-auto max-w-7xl space-y-6 p-4 md:p-6">
        <header><p class="text-sm text-muted-foreground">{{ tenant.name }}</p><h1 class="text-2xl font-semibold">Ringkasan inventory lintas outlet</h1><p class="text-sm text-muted-foreground">Data hanya mencakup gudang yang diizinkan untuk akun ini.</p></header>
        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <article v-for="summary in outletSummary" :key="summary.outlet" class="rounded-xl border p-4"><p class="text-sm text-muted-foreground">Outlet</p><h2 class="mt-1 font-semibold">{{ summary.outlet }}</h2><div class="mt-4 grid grid-cols-2 gap-3"><div><p class="text-xl font-semibold">{{ summary.warehouseCount }}</p><p class="text-xs text-muted-foreground">Gudang</p></div><div><p class="text-xl font-semibold">{{ summary.productLines }}</p><p class="text-xs text-muted-foreground">Baris saldo</p></div></div></article>
            <p v-if="outletSummary.length === 0" class="rounded-xl border p-5 text-sm text-muted-foreground">Belum ada saldo pada gudang yang dapat diakses.</p>
        </section>
        <section class="space-y-3"><h2 class="text-lg font-semibold">Saldo per outlet dan gudang</h2><div class="overflow-x-auto rounded-xl border"><table class="w-full min-w-[650px] text-left text-sm"><thead class="bg-muted/50"><tr><th class="p-3">Outlet</th><th class="p-3">Gudang</th><th class="p-3">Produk</th><th class="p-3">SKU</th><th class="p-3">Saldo</th></tr></thead><tbody><tr v-for="(balance, index) in balances" :key="`${balance.outlet}-${balance.warehouse}-${balance.sku}-${index}`" class="border-t"><td class="p-3">{{ balance.outlet }}</td><td class="p-3">{{ balance.warehouse }}</td><td class="p-3">{{ balance.product }}</td><td class="p-3">{{ balance.sku }}</td><td class="p-3">{{ balance.quantity }}</td></tr><tr v-if="balances.length === 0"><td colspan="5" class="p-8 text-center text-muted-foreground">Tidak ada baris saldo untuk ditampilkan.</td></tr></tbody></table></div></section>
    </main>
</template>
