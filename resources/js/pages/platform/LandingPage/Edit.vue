<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { save as saveLanding, publish } from '@/routes/platform/landing';
import { preview } from '@/routes/platform/landing';

interface LandingContent {
    headline: string;
    subheadline: string;
    cta_label: string;
    cta_url: string;
    faq: { question: string; answer: string }[];
    contact_email: string | null;
}

const props = defineProps<{
    draft: { id: number; version: number; content: LandingContent } | null;
    current: { id: number; version: number; content: LandingContent } | null;
    defaults: LandingContent;
}>();
const form = useForm<LandingContent>(props.draft?.content ?? props.current?.content ?? props.defaults);

function save(): void {
    form.put(saveLanding.url(), { preserveScroll: true });
}

function publishDraft(): void {
    if (props.draft) {
        form.transform(() => ({})).post(publish.url({ landingPageVersion: props.draft.id }), { preserveScroll: true });
    }
}

function addFaq(): void {
    form.faq.push({ question: '', answer: '' });
}
</script>

<template>
    <Head title="Konten landing page" />
    <main class="mx-auto max-w-4xl space-y-6 p-6">
        <header class="flex items-center justify-between">
            <div><h1 class="text-2xl font-semibold">Konten landing page</h1><p class="mt-1 text-sm text-muted-foreground">Teks akan tampil setelah draft diterbitkan.</p></div>
            <span class="flex items-center gap-4"><span v-if="current" class="text-sm text-muted-foreground">Versi publik: {{ current.version }}</span><Link v-if="draft" :href="preview.url({ landingPageVersion: draft.id })" class="text-sm text-primary underline">Preview draft</Link></span>
        </header>
        <form class="space-y-5 rounded-xl border p-5" @submit.prevent="save">
            <label class="block space-y-1 text-sm">Judul utama<textarea v-model="form.headline" required maxlength="180" rows="2" class="w-full rounded-md border bg-background px-3 py-2" /><span class="text-destructive">{{ form.errors.headline }}</span></label>
            <label class="block space-y-1 text-sm">Deskripsi<textarea v-model="form.subheadline" required maxlength="500" rows="3" class="w-full rounded-md border bg-background px-3 py-2" /><span class="text-destructive">{{ form.errors.subheadline }}</span></label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="space-y-1 text-sm">Teks tombol<input v-model="form.cta_label" required maxlength="80" class="w-full rounded-md border bg-background px-3 py-2" /></label>
                <label class="space-y-1 text-sm">URL tombol<input v-model="form.cta_url" required type="url" class="w-full rounded-md border bg-background px-3 py-2" /><span class="text-destructive">{{ form.errors.cta_url }}</span></label>
                <label class="space-y-1 text-sm sm:col-span-2">Email kontak<input v-model="form.contact_email" type="email" class="w-full rounded-md border bg-background px-3 py-2" /><span class="text-destructive">{{ form.errors.contact_email }}</span></label>
            </div>
            <fieldset class="space-y-3"><legend class="font-medium">FAQ</legend><div v-for="(item, index) in form.faq" :key="index" class="grid gap-3 rounded-md border p-3"><label class="space-y-1 text-sm">Pertanyaan<input v-model="item.question" maxlength="200" class="w-full rounded-md border bg-background px-3 py-2" /></label><label class="space-y-1 text-sm">Jawaban<textarea v-model="item.answer" maxlength="1000" rows="2" class="w-full rounded-md border bg-background px-3 py-2" /></label></div><button type="button" class="text-sm text-primary underline" @click="addFaq">Tambah FAQ</button></fieldset>
            <div class="flex flex-wrap gap-3"><button :disabled="form.processing" class="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground">Simpan draft</button><button v-if="draft" type="button" :disabled="form.processing" class="rounded-md border px-4 py-2 text-sm" @click="publishDraft">Terbitkan draft v{{ draft.version }}</button></div>
        </form>
    </main>
</template>
