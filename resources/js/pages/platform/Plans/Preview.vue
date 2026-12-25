<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { index } from '@/routes/platform/plans';

interface Value { code: string; name: string; value: boolean | number | string | null }
defineProps<{ plan: { name: string; slug: string; version: number; description: string | null; monthlyPriceIdr: number | null; yearlyPriceIdr: number | null; modules: { code: string; name: string }[]; entitlements: Value[]; limits: Value[]; trialDays: number; isFeatured: boolean; ctaLabel: string } }>();
const price = (value: number | null): string => value === null ? 'Tidak tersedia' : new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
</script>

<template>
    <Head :title="`Preview ${plan.name}`" />
    <main class="mx-auto max-w-4xl space-y-6 p-6">
        <div class="flex items-center justify-between rounded-lg border border-amber-400 bg-amber-50 p-4 text-sm text-amber-950"><span>Preview administrator · v{{ plan.version }} · belum untuk publik</span><Link :href="index.url()" class="underline">Kembali ke paket</Link></div>
        <article class="mx-auto max-w-md rounded-xl border bg-card p-7 shadow-sm" :class="plan.isFeatured ? 'ring-2 ring-primary' : ''">
            <p v-if="plan.isFeatured" class="text-xs font-semibold uppercase tracking-wide text-primary">Unggulan</p><h1 class="mt-2 text-2xl font-semibold">{{ plan.name }}</h1><p class="mt-2 text-sm text-muted-foreground">{{ plan.description }}</p>
            <p v-if="plan.monthlyPriceIdr !== null" class="mt-6 text-2xl font-bold">{{ price(plan.monthlyPriceIdr) }}<span class="text-sm font-normal text-muted-foreground"> / bulan</span></p><p v-if="plan.yearlyPriceIdr !== null" class="mt-2 text-sm text-muted-foreground">{{ price(plan.yearlyPriceIdr) }} / tahun</p>
            <ul class="mt-6 space-y-2 text-sm"><li v-for="module in plan.modules" :key="module.code">{{ module.name }}</li><li v-for="item in plan.entitlements" :key="item.code">{{ item.name }}: {{ item.value === true ? 'Termasuk' : item.value }}</li><li v-for="item in plan.limits" :key="item.code">{{ item.name }}: {{ item.value === null ? 'Tanpa batas' : item.value }}</li><li v-if="plan.trialDays">{{ plan.trialDays }} hari trial</li></ul>
            <div class="mt-7 rounded-md border px-4 py-2 text-center text-sm">{{ plan.ctaLabel }}</div>
        </article>
    </main>
</template>
