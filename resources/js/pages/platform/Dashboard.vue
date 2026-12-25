<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { index as tenantsIndex } from '@/routes/platform/tenants';
import { index as catalogIndex } from '@/routes/platform/catalog';
import { index as auditIndex } from '@/routes/platform/audit';
import { index as plansIndex } from '@/routes/platform/plans';

defineProps<{ tenantCounts: { all: number; pending: number; active: number; suspended: number }; billingMetrics: { trialing: number; active: number; pastDue: number; expired: number; mrrIdr: number; dueSoon: number; pendingInvoices: number; paidInvoices: number; failedWebhooks: number } }>();
const money = (amount: number): string => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(amount);
</script>

<template>
    <Head title="Platform" />
    <main class="mx-auto max-w-6xl space-y-7 p-6">
        <header><h1 class="text-2xl font-semibold">Platform</h1><p class="mt-1 text-sm text-muted-foreground">Ringkasan tenant dan pengaturan produk.</p></header>
        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"><article v-for="item in [{ label: 'Semua tenant', value: tenantCounts.all }, { label: 'Pending', value: tenantCounts.pending }, { label: 'Aktif', value: tenantCounts.active }, { label: 'Suspend', value: tenantCounts.suspended }]" :key="item.label" class="rounded-xl border p-5"><p class="text-sm text-muted-foreground">{{ item.label }}</p><p class="mt-2 text-3xl font-semibold">{{ item.value }}</p></article></section>
        <nav class="flex flex-wrap gap-3"><Link :href="tenantsIndex.url()" class="rounded border px-4 py-2">Tenant</Link><Link :href="catalogIndex.url()" class="rounded border px-4 py-2">Modul & fitur</Link><Link :href="plansIndex.url()" class="rounded border px-4 py-2">Paket & harga</Link><Link :href="auditIndex.url()" class="rounded border px-4 py-2">Audit</Link></nav>
        <section class="space-y-4"><h2 class="text-lg font-semibold">Subscription dan billing</h2><div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"><article v-for="item in [{ label: 'Trial', value: billingMetrics.trialing }, { label: 'Subscription aktif', value: billingMetrics.active }, { label: 'Past due', value: billingMetrics.pastDue }, { label: 'Expired', value: billingMetrics.expired }, { label: 'MRR', value: money(billingMetrics.mrrIdr) }, { label: 'Jatuh tempo 7 hari', value: billingMetrics.dueSoon }, { label: 'Invoice menunggu', value: billingMetrics.pendingInvoices }, { label: 'Webhook gagal/ditolak', value: billingMetrics.failedWebhooks }]" :key="item.label" class="rounded-xl border p-4"><p class="text-xs text-muted-foreground">{{ item.label }}</p><p class="mt-2 text-xl font-semibold">{{ item.value }}</p></article></div></section>
    </main>
</template>
