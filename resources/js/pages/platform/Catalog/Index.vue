<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { edit as landingPageEdit } from '@/routes/platform/landing';
import { store as storeModule, update as updateModule } from '@/routes/platform/catalog/modules';
import { store as storeFeature, update as updateFeature } from '@/routes/platform/catalog/features';

interface PlatformFeature {
    id: number;
    code: string;
    name: string;
    description: string | null;
    value_type: 'boolean' | 'integer' | 'text';
    is_enabled: boolean;
}
interface PlatformModule {
    id: number;
    code: string;
    name: string;
    description: string | null;
    is_enabled: boolean;
    features: PlatformFeature[];
}

defineProps<{ modules: PlatformModule[] }>();
const moduleForm = useForm({ code: '', name: '', description: '' });
const featureForm = useForm({ platform_module_id: '', code: '', name: '', description: '', value_type: 'boolean' as PlatformFeature['value_type'] });

function toggleModule(module: PlatformModule): void {
    router.put(updateModule.url({ platformModule: module.id }), {
        name: module.name,
        description: module.description,
        is_enabled: !module.is_enabled,
    }, { preserveScroll: true });
}

function toggleFeature(feature: PlatformFeature): void {
    router.put(updateFeature.url({ platformFeature: feature.id }), {
        name: feature.name,
        description: feature.description,
        is_enabled: !feature.is_enabled,
    }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Katalog modul dan fitur" />
    <main class="mx-auto max-w-6xl space-y-7 p-6">
        <header class="flex flex-wrap items-start justify-between gap-4"><div><h1 class="text-2xl font-semibold">Katalog modul dan fitur</h1><p class="mt-1 text-sm text-muted-foreground">Kode yang dipakai versi paket menjadi stabil setelah diterbitkan.</p></div><Link :href="landingPageEdit.url()" class="text-sm text-primary underline">Konten landing page</Link></header>
        <section class="grid gap-5 lg:grid-cols-2">
            <form class="space-y-3 rounded-xl border p-5" @submit.prevent="moduleForm.post(storeModule.url(), { preserveScroll: true, onSuccess: () => moduleForm.reset() })">
                <h2 class="font-semibold">Tambah modul</h2>
                <label class="block space-y-1 text-sm">Kode<input v-model="moduleForm.code" required class="w-full rounded border bg-background px-3 py-2" placeholder="inventory" /></label>
                <label class="block space-y-1 text-sm">Nama<input v-model="moduleForm.name" required class="w-full rounded border bg-background px-3 py-2" /></label>
                <label class="block space-y-1 text-sm">Deskripsi<textarea v-model="moduleForm.description" class="w-full rounded border bg-background px-3 py-2" /></label>
                <button class="rounded bg-primary px-4 py-2 text-sm text-primary-foreground">Simpan modul</button>
            </form>
            <form class="space-y-3 rounded-xl border p-5" @submit.prevent="featureForm.post(storeFeature.url(), { preserveScroll: true, onSuccess: () => featureForm.reset() })">
                <h2 class="font-semibold">Tambah fitur</h2>
                <label class="block space-y-1 text-sm">Modul<select v-model="featureForm.platform_module_id" required class="w-full rounded border bg-background px-3 py-2"><option value="" disabled>Pilih modul</option><option v-for="module in modules" :key="module.id" :value="String(module.id)">{{ module.name }}</option></select></label>
                <label class="block space-y-1 text-sm">Kode<input v-model="featureForm.code" required class="w-full rounded border bg-background px-3 py-2" placeholder="inventory.barcode" /></label>
                <label class="block space-y-1 text-sm">Nama<input v-model="featureForm.name" required class="w-full rounded border bg-background px-3 py-2" /></label>
                <label class="block space-y-1 text-sm">Tipe nilai<select v-model="featureForm.value_type" class="w-full rounded border bg-background px-3 py-2"><option value="boolean">Boolean</option><option value="integer">Angka</option><option value="text">Teks</option></select></label>
                <label class="block space-y-1 text-sm">Deskripsi<textarea v-model="featureForm.description" class="w-full rounded border bg-background px-3 py-2" /></label>
                <button class="rounded bg-primary px-4 py-2 text-sm text-primary-foreground">Simpan fitur</button>
            </form>
        </section>
        <section class="space-y-4">
            <article v-for="module in modules" :key="module.id" class="rounded-xl border p-5">
                <header class="flex items-start justify-between gap-4"><div><h2 class="font-semibold">{{ module.name }} <span class="font-mono text-xs text-muted-foreground">{{ module.code }}</span></h2><p class="mt-1 text-sm text-muted-foreground">{{ module.description }}</p></div><button type="button" class="text-sm underline" @click="toggleModule(module)">{{ module.is_enabled ? 'Nonaktifkan' : 'Aktifkan' }}</button></header>
                <div class="mt-4 divide-y border-t"><div v-for="feature in module.features" :key="feature.id" class="flex items-center justify-between py-3 text-sm"><div><span class="font-medium">{{ feature.name }}</span><span class="ml-2 font-mono text-xs text-muted-foreground">{{ feature.code }} · {{ feature.value_type }}</span></div><button type="button" class="underline" @click="toggleFeature(feature)">{{ feature.is_enabled ? 'Nonaktifkan' : 'Aktifkan' }}</button></div></div>
            </article>
        </section>
    </main>
</template>
