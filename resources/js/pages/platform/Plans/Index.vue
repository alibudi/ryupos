<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { preview, publish, unpublish } from '@/routes/platform/plan_versions';
import { edit as landingPageEdit } from '@/routes/platform/landing';
import { archive, store, update } from '@/routes/platform/plans';

interface Feature {
    code: string;
    name: string;
    value_type: 'boolean' | 'integer' | 'text';
    module: { code: string; name: string };
}

interface Version {
    id: number;
    version: number;
    display_name: string;
    status: string;
    sellable_at: string | null;
    monthly_price_idr: number | null;
    yearly_price_idr: number | null;
    description: string | null;
    module_codes: string[];
    entitlements: Record<string, boolean | number | string>;
    limits: Record<string, number | null>;
    trial_days: number;
    sort_order: number;
    is_featured: boolean;
    cta_label: string;
}

interface Plan {
    id: number;
    slug: string;
    name: string;
    status: string;
    versions: Version[];
}

const props = defineProps<{ plans: Plan[]; modules: { code: string; name: string }[]; features: Feature[] }>();
const selectedPlanId = ref<number | null>(null);
const form = useForm({
    name: '', slug: '', description: '', monthly_price_idr: null as number | null,
    yearly_price_idr: null as number | null, module_codes: [] as string[],
    entitlements_text: '{}', limits_text: '{}', trial_days: 0, sort_order: 0,
    is_featured: false, cta_label: 'Pilih paket', reason: '',
    entitlements: {} as Record<string, boolean | number | string>,
    limits: {} as Record<string, number | null>,
    version: '',
});

function selectPlan(plan: Plan): void {
    form.reset();
    selectedPlanId.value = plan.id;
    form.name = plan.name;
    form.slug = plan.slug;
    const currentVersion = plan.versions.find((version) => version.status === 'draft') ?? plan.versions[0];

    if (currentVersion) {
        form.name = currentVersion.display_name;
        form.description = currentVersion.description ?? '';
        form.monthly_price_idr = currentVersion.monthly_price_idr;
        form.yearly_price_idr = currentVersion.yearly_price_idr;
        form.module_codes = currentVersion.module_codes;
        form.entitlements_text = JSON.stringify(currentVersion.entitlements, null, 2);
        form.limits_text = JSON.stringify(currentVersion.limits, null, 2);
        form.trial_days = currentVersion.trial_days;
        form.sort_order = currentVersion.sort_order;
        form.is_featured = currentVersion.is_featured;
        form.cta_label = currentVersion.cta_label;
    }
}

function submit(): void {
    let entitlements: Record<string, boolean | number | string>;
    let limits: Record<string, number | null>;

    try {
        entitlements = JSON.parse(form.entitlements_text) as Record<string, boolean | number | string>;
        limits = JSON.parse(form.limits_text) as Record<string, number | null>;
    } catch {
        form.setError('entitlements_text', 'Format JSON fitur atau batas penggunaan tidak valid.');
        return;
    }

    const payload = {
        name: form.name,
        slug: form.slug,
        description: form.description || null,
        monthly_price_idr: form.monthly_price_idr,
        yearly_price_idr: form.yearly_price_idr,
        module_codes: form.module_codes,
        entitlements,
        limits,
        trial_days: Number(form.trial_days),
        sort_order: Number(form.sort_order),
        is_featured: form.is_featured,
        cta_label: form.cta_label,
    };

    if (selectedPlanId.value === null) {
        form.transform(() => payload).post(store.url(), { preserveScroll: true });
        return;
    }

    form.transform(() => payload).put(update.url({ plan: selectedPlanId.value }), { preserveScroll: true });
}

function publishVersion(version: Version): void {
    form.transform(() => ({ reason: form.reason || null })).post(publish.url({ planVersion: version.id }), { preserveScroll: true });
}

function unpublishVersion(version: Version): void {
    form.transform(() => ({ reason: form.reason || null })).post(unpublish.url({ planVersion: version.id }), { preserveScroll: true });
}
</script>

<template>
    <Head title="Paket dan harga" />
    <div class="mx-auto max-w-6xl space-y-8 p-6">
        <header>
            <h1 class="text-2xl font-semibold">Paket dan harga</h1>
            <p class="mt-1 text-sm text-muted-foreground">Versi yang dipublikasikan bersifat historis. Perubahan membuat draft baru.</p>
            <Link :href="landingPageEdit.url()" class="mt-2 inline-block text-sm text-primary underline">Atur konten landing page</Link>
        </header>
        <section class="grid gap-6 lg:grid-cols-[1fr_1.2fr]">
            <div class="space-y-3">
                <button type="button" class="w-full rounded-lg border p-4 text-left hover:bg-muted" @click="selectedPlanId = null; form.reset()">+ Buat paket</button>
                <article v-for="plan in plans" :key="plan.id" class="rounded-lg border p-4">
                    <button type="button" class="w-full text-left" @click="selectPlan(plan)">
                        <span class="font-semibold">{{ plan.name }}</span><span class="ml-2 text-sm text-muted-foreground">{{ plan.slug }} · {{ plan.status }}</span>
                    </button>
                    <button v-if="plan.status !== 'archived'" type="button" class="mt-2 text-xs text-destructive underline" @click="form.transform(() => ({ reason: form.reason || null })).post(archive.url({ plan: plan.id }), { preserveScroll: true })">Arsipkan paket</button>
                    <div v-for="version in plan.versions" :key="version.id" class="mt-3 flex items-center justify-between border-t pt-3 text-sm">
                        <span>v{{ version.version }} · {{ version.status }}<span v-if="version.sellable_at"> · tampil publik</span></span>
                        <span class="flex gap-3"><Link :href="preview.url({ planVersion: version.id })" class="text-primary underline">Preview</Link><button v-if="version.status === 'draft'" type="button" class="text-primary underline" @click="publishVersion(version)">Terbitkan</button><button v-else-if="version.sellable_at" type="button" class="text-destructive underline" @click="unpublishVersion(version)">Unpublish</button></span>
                    </div>
                </article>
                <p v-if="!plans.length" class="rounded-lg border border-dashed p-6 text-sm text-muted-foreground">Belum ada paket.</p>
            </div>

            <form class="space-y-5 rounded-xl border p-5" @submit.prevent="submit">
                <h2 class="text-lg font-semibold">{{ selectedPlanId ? 'Draft paket' : 'Paket baru' }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="space-y-1 text-sm">Nama<input v-model="form.name" required class="w-full rounded-md border bg-background px-3 py-2" /><span class="text-destructive">{{ form.errors.name }}</span></label>
                    <label class="space-y-1 text-sm">Slug<input v-model="form.slug" required class="w-full rounded-md border bg-background px-3 py-2" /><span class="text-destructive">{{ form.errors.slug }}</span></label>
                    <label class="space-y-1 text-sm">Harga bulanan (IDR)<input v-model.number="form.monthly_price_idr" type="number" min="0" class="w-full rounded-md border bg-background px-3 py-2" /></label>
                    <label class="space-y-1 text-sm">Harga tahunan (IDR)<input v-model.number="form.yearly_price_idr" type="number" min="0" class="w-full rounded-md border bg-background px-3 py-2" /></label>
                    <label class="space-y-1 text-sm sm:col-span-2">Deskripsi<textarea v-model="form.description" rows="2" class="w-full rounded-md border bg-background px-3 py-2" /></label>
                    <fieldset class="space-y-2 sm:col-span-2"><legend class="text-sm font-medium">Modul</legend><label v-for="module in modules" :key="module.code" class="mr-4 inline-flex items-center gap-2 text-sm"><input v-model="form.module_codes" type="checkbox" :value="module.code" />{{ module.name }}</label><span class="block text-destructive">{{ form.errors.module_codes }}</span></fieldset>
                    <label class="space-y-1 text-sm sm:col-span-2">Fitur (JSON)<textarea v-model="form.entitlements_text" rows="3" class="w-full rounded-md border bg-background px-3 py-2 font-mono text-xs" placeholder='{"inventory.basic":true,"point_of_sales.checkout":true}' /><span class="text-muted-foreground">{{ features.map((feature) => `${feature.code} (${feature.value_type})`).join(', ') }}</span><span class="block text-destructive">{{ form.errors.entitlements || form.errors.entitlements_text }}</span></label>
                    <label class="space-y-1 text-sm sm:col-span-2">Batas (JSON; null berarti tanpa batas)<textarea v-model="form.limits_text" rows="3" class="w-full rounded-md border bg-background px-3 py-2 font-mono text-xs" placeholder='{"inventory.outlets_limit":1,"inventory.users_limit":3}' /><span class="text-destructive">{{ form.errors.limits }}</span></label>
                    <label class="space-y-1 text-sm">Trial hari<input v-model.number="form.trial_days" type="number" min="0" max="365" class="w-full rounded-md border bg-background px-3 py-2" /></label>
                    <label class="space-y-1 text-sm">Urutan tampil<input v-model.number="form.sort_order" type="number" min="0" class="w-full rounded-md border bg-background px-3 py-2" /></label>
                    <label class="space-y-1 text-sm">Teks tombol<input v-model="form.cta_label" class="w-full rounded-md border bg-background px-3 py-2" /></label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.is_featured" type="checkbox" />Paket unggulan</label>
                </div>
                <button :disabled="form.processing" class="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground">{{ form.processing ? 'Menyimpan…' : 'Simpan draft' }}</button>
                <p v-if="form.errors.version" class="text-sm text-destructive">{{ form.errors.version }}</p>
            </form>
        </section>
    </div>
</template>
