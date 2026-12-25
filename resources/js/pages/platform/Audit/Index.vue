<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

interface AuditEvent {
    id: number;
    type: string;
    subject: string;
    actor: string | null;
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
    reason: string | null;
    createdAt: string | null;
}
defineProps<{ events: { data: AuditEvent[]; links: { url: string | null; label: string; active: boolean }[] } }>();
</script>

<template>
    <Head title="Audit platform" />
    <main class="mx-auto max-w-6xl space-y-6 p-6">
        <header><h1 class="text-2xl font-semibold">Audit platform</h1><p class="mt-1 text-sm text-muted-foreground">Perubahan katalog, landing page, tenant, dan akses administrator.</p></header>
        <div class="space-y-3"><article v-for="event in events.data" :key="event.id" class="rounded-xl border p-4"><div class="flex flex-wrap justify-between gap-2"><strong>{{ event.type }}</strong><time class="text-xs text-muted-foreground">{{ event.createdAt }}</time></div><p class="mt-1 text-sm">{{ event.subject }} · {{ event.actor ?? 'CLI/system' }}</p><p v-if="event.reason" class="mt-1 text-sm text-muted-foreground">Alasan: {{ event.reason }}</p><details class="mt-3 text-xs"><summary class="cursor-pointer">Nilai sebelum dan sesudah</summary><pre class="mt-2 overflow-auto rounded bg-muted p-3">{{ JSON.stringify({ before: event.before, after: event.after }, null, 2) }}</pre></details></article></div>
        <nav class="flex flex-wrap gap-2"><a v-for="link in events.links" :key="link.label" :href="link.url ?? '#'" class="rounded border px-3 py-1 text-sm" :class="link.active ? 'bg-primary text-primary-foreground' : ''" v-html="link.label" /></nav>
    </main>
</template>
