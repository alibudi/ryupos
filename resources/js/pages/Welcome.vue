<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { store as loginRoute } from '@/routes/login';
import { store as registerRoute } from '@/routes/register';

interface PlanValue {
    code: string;
    name: string;
    value: boolean | number | string | null;
}

interface PublicPlan {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    monthlyPriceIdr: number | null;
    yearlyPriceIdr: number | null;
    modules: { code: string; name: string }[];
    entitlements: PlanValue[];
    limits: PlanValue[];
    trialDays: number;
    isFeatured: boolean;
    ctaLabel: string;
}

interface LandingContent {
    headline: string;
    subheadline: string;
    cta_label: string;
    cta_url: string;
    faq: { question: string; answer: string }[];
    contact_email: string | null;
}

defineProps<{ plans: PublicPlan[]; landingContent: LandingContent }>();

const formatPrice = (price: number | null): string => price === null
    ? 'Tidak tersedia'
    : new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(price);
</script>

<template>
    <Head title="RyuPOS — Operasional toko dalam satu workspace" />
    <main class="min-h-screen bg-background text-foreground">
        <header class="mx-auto flex max-w-6xl items-center justify-between px-6 py-6">
            <Link href="/" class="text-xl font-bold tracking-tight">RyuPOS</Link>
            <nav class="flex items-center gap-5 text-sm">
                <a href="#pricing" class="hover:underline">Paket</a>
                <Link :href="loginRoute.url()" class="hover:underline">Masuk</Link>
                <Link :href="registerRoute.url()" class="rounded-md bg-primary px-4 py-2 font-medium text-primary-foreground">Daftar</Link>
            </nav>
        </header>

        <section class="mx-auto max-w-6xl px-6 py-20 md:py-28">
            <p class="mb-4 text-sm font-semibold uppercase tracking-[0.2em] text-primary">RyuPOS</p>
            <h1 class="max-w-3xl text-4xl font-semibold leading-tight md:text-6xl">{{ landingContent.headline }}</h1>
            <p class="mt-6 max-w-2xl text-lg text-muted-foreground">{{ landingContent.subheadline }}</p>
            <a :href="landingContent.cta_url" class="mt-8 inline-flex rounded-md bg-primary px-5 py-3 font-medium text-primary-foreground">{{ landingContent.cta_label }}</a>
        </section>
        <section v-if="landingContent.faq.length" class="mx-auto max-w-6xl space-y-4 px-6 py-14">
            <h2 class="text-2xl font-semibold">Pertanyaan umum</h2>
            <article v-for="(item, index) in landingContent.faq" :key="index" class="rounded-lg border p-5">
                <h3 class="font-medium">{{ item.question }}</h3><p class="mt-2 text-sm text-muted-foreground">{{ item.answer }}</p>
            </article>
            <p v-if="landingContent.contact_email" class="text-sm text-muted-foreground">Kontak: {{ landingContent.contact_email }}</p>
        </section>

        <section id="pricing" class="border-t bg-muted/30 px-6 py-16 md:py-20">
            <div class="mx-auto max-w-6xl">
                <h2 class="text-3xl font-semibold">Paket berlangganan</h2>
                <p class="mt-2 text-muted-foreground">Harga yang tampil berasal dari versi paket yang dipublikasikan.</p>
                <div v-if="plans.length" class="mt-8 grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                    <article v-for="plan in plans" :key="plan.id" class="flex flex-col rounded-xl border bg-card p-6 shadow-sm" :class="plan.isFeatured ? 'ring-2 ring-primary' : ''">
                        <p v-if="plan.isFeatured" class="mb-3 text-xs font-semibold uppercase tracking-wide text-primary">Unggulan</p>
                        <h3 class="text-xl font-semibold">{{ plan.name }}</h3>
                        <p class="mt-2 min-h-12 text-sm text-muted-foreground">{{ plan.description }}</p>
                        <p v-if="plan.monthlyPriceIdr !== null" class="mt-6 text-2xl font-bold">{{ formatPrice(plan.monthlyPriceIdr) }}<span class="text-sm font-normal text-muted-foreground"> / bulan</span></p>
                        <p v-if="plan.yearlyPriceIdr !== null" class="mt-1 text-sm text-muted-foreground">{{ formatPrice(plan.yearlyPriceIdr) }} / tahun</p>
                        <ul class="mt-6 space-y-2 text-sm">
                            <li v-for="module in plan.modules" :key="module.code">{{ module.name }}</li>
                            <li v-for="item in plan.entitlements" :key="item.code">{{ item.name }}: {{ item.value === true ? 'Termasuk' : item.value }}</li>
                            <li v-for="item in plan.limits" :key="item.code">{{ item.name }}: {{ item.value === null ? 'Tanpa batas' : item.value }}</li>
                            <li v-if="plan.trialDays > 0">{{ plan.trialDays }} hari trial</li>
                        </ul>
                        <Link :href="registerRoute.url({ query: { plan: plan.slug } })" class="mt-8 rounded-md border px-4 py-2 text-center font-medium hover:bg-muted">{{ plan.ctaLabel }}</Link>
                    </article>
                </div>
                <div v-else class="mt-8 rounded-xl border border-dashed bg-card p-10 text-center text-muted-foreground">Paket belum tersedia. Silakan kembali lagi nanti.</div>
            </div>
        </section>
        <footer class="mx-auto max-w-6xl px-6 py-8 text-sm text-muted-foreground">© {{ new Date().getFullYear() }} RyuPOS</footer>
    </main>
</template>
