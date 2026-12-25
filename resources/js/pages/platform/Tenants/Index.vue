<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { status } from '@/routes/platform/tenants';

interface Tenant {
    id: number;
    name: string;
    slug: string;
    status: string;
    createdAt: string | null;
    owners: { name: string | null; email: string | null }[];
}
const props = defineProps<{ tenants: { data: Tenant[]; links: { url: string | null; label: string; active: boolean }[] } }>();
const reasons = useForm<Record<number, string>>({});

function setStatus(tenant: Tenant, nextStatus: 'active' | 'suspended'): void {
    reasons.transform(() => ({ status: nextStatus, reason: reasons[tenant.id] ?? '' }))
        .patch(status.url({ tenant: tenant.id }), { preserveScroll: true });
}
</script>

<template>
    <Head title="Tenant" />
    <main class="mx-auto max-w-6xl space-y-6 p-6">
        <header><h1 class="text-2xl font-semibold">Tenant</h1><p class="mt-1 text-sm text-muted-foreground">Tindakan platform tidak memberikan akses ke data operasional tenant.</p></header>
        <article v-for="tenant in tenants.data" :key="tenant.id" class="grid gap-4 rounded-xl border p-5 md:grid-cols-[1.2fr_1fr_1fr_auto] md:items-center">
            <div><h2 class="font-semibold">{{ tenant.name }}</h2><p class="font-mono text-xs text-muted-foreground">{{ tenant.slug }}</p></div>
            <div class="text-sm"><span class="font-medium">Status:</span> {{ tenant.status }}<p class="mt-1 text-xs text-muted-foreground">{{ tenant.owners.map((owner) => owner.name ?? owner.email).join(', ') || 'Owner belum teridentifikasi' }}</p></div>
            <label class="space-y-1 text-xs">Alasan perubahan<input v-model="reasons[tenant.id]" required maxlength="255" class="w-full rounded border bg-background px-2 py-1.5 text-sm" /></label>
            <button v-if="tenant.status === 'active'" type="button" class="rounded border px-3 py-2 text-sm" @click="setStatus(tenant, 'suspended')">Suspend</button>
            <button v-else type="button" class="rounded bg-primary px-3 py-2 text-sm text-primary-foreground" @click="setStatus(tenant, 'active')">Aktifkan</button>
        </article>
        <nav class="flex flex-wrap gap-2"><a v-for="link in tenants.links" :key="link.label" :href="link.url ?? '#'" class="rounded border px-3 py-1 text-sm" :class="link.active ? 'bg-primary text-primary-foreground' : ''" v-html="link.label" /></nav>
    </main>
</template>
