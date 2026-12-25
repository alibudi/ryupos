<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { edit } from '@/routes/platform/landing';

defineProps<{ content: { headline: string; subheadline: string; cta_label: string; cta_url: string; faq: { question: string; answer: string }[]; contact_email: string | null } }>();
</script>

<template>
    <Head title="Preview landing page" />
    <main class="min-h-screen bg-background text-foreground">
        <div class="border-b border-amber-400 bg-amber-50 p-3 text-center text-sm text-amber-950">Preview administrator · belum untuk publik · <Link :href="edit.url()" class="underline">Kembali mengedit</Link></div>
        <section class="mx-auto max-w-5xl px-6 py-20"><h1 class="max-w-3xl text-4xl font-semibold md:text-6xl">{{ content.headline }}</h1><p class="mt-5 max-w-2xl text-lg text-muted-foreground">{{ content.subheadline }}</p><a :href="content.cta_url" class="mt-7 inline-block rounded bg-primary px-5 py-3 text-primary-foreground">{{ content.cta_label }}</a></section>
        <section v-if="content.faq.length" class="mx-auto max-w-5xl space-y-4 px-6 py-10"><h2 class="text-2xl font-semibold">Pertanyaan umum</h2><article v-for="(item, index) in content.faq" :key="index" class="rounded border p-4"><h3 class="font-medium">{{ item.question }}</h3><p class="mt-2 text-sm text-muted-foreground">{{ item.answer }}</p></article><p v-if="content.contact_email" class="text-sm text-muted-foreground">Kontak: {{ content.contact_email }}</p></section>
    </main>
</template>
