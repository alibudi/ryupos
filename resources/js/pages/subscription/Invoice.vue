<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';

defineProps<{ invoice: { number: string; type: string; status: string; interval: string; amountIdr: number; currency: string; plan: { plan_name: string; version: number; module_codes: string[]; entitlements: Record<string, unknown>; limits: Record<string, number | null> }; dueAt: string | null; paidAt: string | null } }>();
const money = (amount: number): string => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(amount);
</script>

<template>
    <Head :title="`Invoice ${invoice.number}`" />
    <main class="mx-auto max-w-2xl space-y-5 p-6"><Link href="../" class="text-sm text-primary underline">Kembali ke billing</Link><article class="space-y-5 rounded-xl border p-6"><header><h1 class="text-xl font-semibold">Invoice {{ invoice.number }}</h1><p class="mt-1 text-sm text-muted-foreground">{{ invoice.type }} · {{ invoice.status }}</p></header><dl class="grid gap-3 text-sm sm:grid-cols-2"><div><dt class="text-muted-foreground">Paket snapshot</dt><dd>{{ invoice.plan.plan_name }} v{{ invoice.plan.version }}</dd></div><div><dt class="text-muted-foreground">Periode</dt><dd>{{ invoice.interval }}</dd></div><div><dt class="text-muted-foreground">Jumlah</dt><dd class="font-semibold">{{ money(invoice.amountIdr) }}</dd></div><div><dt class="text-muted-foreground">Jatuh tempo</dt><dd>{{ invoice.dueAt ?? '—' }}</dd></div><div v-if="invoice.paidAt"><dt class="text-muted-foreground">Dibayar</dt><dd>{{ invoice.paidAt }}</dd></div></dl><div class="border-t pt-4 text-xs text-muted-foreground"><p>Modul: {{ invoice.plan.module_codes.join(', ') }}</p><p class="mt-1">Fitur dan limit tersimpan pada invoice snapshot untuk menjaga histori harga.</p></div></article></main>
</template>
