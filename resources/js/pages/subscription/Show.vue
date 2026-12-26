<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { checkout, cancel as cancelRoute, trial } from '@/routes/tenant/billing';
import { show as invoiceShow } from '@/routes/tenant/billing/invoices';

interface AvailablePlan { id: number; name: string; slug: string; monthlyPriceIdr: number | null; yearlyPriceIdr: number | null; trialDays: number }
interface Subscription {
    status: string;
    plan: { plan_name: string; version: number; interval: string; amount_idr: number; entitlements: Record<string, unknown>; limits: Record<string, number | null> };
    currentPeriodEndsAt: string | null;
    trialEndsAt: string | null;
    invoices: { id: number; number: string; status: string; amountIdr: number; interval: string; createdAt: string | null }[];
}
const props = defineProps<{ tenant: { slug: string; name: string; status?: string }; subscription: Subscription | null; availablePlans: AvailablePlan[]; currentPlanVersion: { id: number; name: string; monthlyPriceIdr: number | null; yearlyPriceIdr: number | null } | null }>();
const form = useForm({ plan_version_id: '', billing_interval: 'monthly', idempotency_key: crypto.randomUUID(), plan_terms_changed: '', subscription: '' });
const cancelForm = useForm({ reason: '' });
const money = (amount: number | null): string => amount === null ? 'Tidak tersedia' : new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(amount);

function submitCheckout(): void {
    form.transform((data) => ({ plan_version_id: data.plan_version_id, billing_interval: data.billing_interval, idempotency_key: data.idempotency_key }))
        .post(checkout.url({ tenant: props.tenant.slug }), { preserveScroll: true, onSuccess: () => { form.idempotency_key = crypto.randomUUID(); } });
}

function startTrial(): void {
    form.transform((data) => ({ plan_version_id: data.plan_version_id, billing_interval: data.billing_interval }))
        .post(trial.url({ tenant: props.tenant.slug }), { preserveScroll: true });
}

function cancelSubscription(): void {
    cancelForm.post(cancelRoute.url({ tenant: props.tenant.slug }), { preserveScroll: true });
}
</script>

<template>
    <Head title="Subscription dan billing" />
    <main class="mx-auto max-w-5xl space-y-7 p-6">
        <header><p class="text-sm text-muted-foreground">{{ tenant.name }}</p><h1 class="text-2xl font-semibold">Subscription dan billing</h1></header>
        <section v-if="tenant.status === 'pending'" class="rounded-xl border border-amber-500/50 bg-amber-50 p-4 text-sm text-amber-950 dark:bg-amber-950/30 dark:text-amber-100">
            <p class="font-medium">Workspace menunggu aktivasi</p>
            <p class="mt-1">Anda saat ini hanya dapat mengakses halaman langganan dan billing. Modul operasional seperti Inventory, POS, dan laporan belum tersedia sebelum workspace diaktifkan.</p>
        </section>
        <section v-if="subscription" class="rounded-xl border p-5">
            <div class="flex flex-wrap justify-between gap-3"><div><h2 class="text-lg font-semibold">{{ subscription.plan.plan_name }}</h2><p class="text-sm text-muted-foreground">Status efektif: {{ subscription.status }} · v{{ subscription.plan.version }}</p></div><p class="text-lg font-semibold">{{ money(subscription.plan.amount_idr) }} / {{ subscription.plan.interval === 'yearly' ? 'tahun' : 'bulan' }}</p></div>
            <p v-if="subscription.trialEndsAt" class="mt-3 text-sm">Trial berakhir: {{ subscription.trialEndsAt }}</p><p v-else-if="subscription.currentPeriodEndsAt" class="mt-3 text-sm">Periode berakhir: {{ subscription.currentPeriodEndsAt }}</p>
            <div v-if="['active', 'trialing'].includes(subscription.status)" class="mt-4 flex flex-wrap items-end gap-3"><label class="space-y-1 text-xs">Alasan pembatalan<input v-model="cancelForm.reason" maxlength="255" class="block rounded border bg-background px-3 py-2 text-sm" /></label><button type="button" class="rounded border px-3 py-2 text-sm" @click="cancelSubscription">Jadwalkan pembatalan</button></div><p v-if="cancelForm.errors.reason" class="text-sm text-destructive">{{ cancelForm.errors.reason }}</p>
        </section>
        <section v-else class="rounded-xl border border-dashed p-5 text-sm text-muted-foreground">Tenant ini belum memiliki subscription.</section>

        <section class="space-y-4"><h2 class="text-lg font-semibold">Invoice</h2><article v-for="invoice in subscription?.invoices ?? []" :key="invoice.id" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-4"><div><p class="font-medium">{{ invoice.number }}</p><p class="text-xs text-muted-foreground">{{ invoice.status }} · {{ invoice.interval }} · {{ invoice.createdAt }}</p></div><div class="flex items-center gap-4"><span class="font-medium">{{ money(invoice.amountIdr) }}</span><Link :href="invoiceShow.url({ tenant: tenant.slug, invoiceNumber: invoice.number })" class="text-sm text-primary underline">Detail</Link></div></article><p v-if="!subscription?.invoices.length" class="text-sm text-muted-foreground">Belum ada invoice.</p></section>

        <section class="space-y-4 rounded-xl border p-5"><div><h2 class="text-lg font-semibold">Pilih paket atau perpanjang</h2><p class="text-sm text-muted-foreground">Harga diverifikasi kembali di server saat invoice dibuat. Perubahan paket berbayar dijadwalkan untuk periode berikutnya.</p></div>
            <div v-if="currentPlanVersion" class="rounded-md border border-amber-500 bg-amber-50 p-4 text-sm text-amber-950"><p>Syarat paket berubah. Tinjau harga terbaru {{ currentPlanVersion.name }}: bulanan {{ money(currentPlanVersion.monthlyPriceIdr) }}, tahunan {{ money(currentPlanVersion.yearlyPriceIdr) }}.</p><button type="button" class="mt-2 underline" @click="form.plan_version_id = String(currentPlanVersion.id); form.billing_interval = currentPlanVersion.monthlyPriceIdr !== null ? 'monthly' : 'yearly'">Konfirmasi versi terbaru</button></div>
            <div class="grid gap-4 md:grid-cols-2"><article v-for="plan in availablePlans" :key="plan.id" class="space-y-3 rounded-lg border p-4"><h3 class="font-semibold">{{ plan.name }}</h3><label class="block space-y-1 text-sm">Periode<select v-model="form.billing_interval" class="w-full rounded border bg-background px-3 py-2"><option v-if="plan.monthlyPriceIdr !== null" value="monthly">Bulanan · {{ money(plan.monthlyPriceIdr) }}</option><option v-if="plan.yearlyPriceIdr !== null" value="yearly">Tahunan · {{ money(plan.yearlyPriceIdr) }}</option></select></label><div class="flex flex-wrap gap-2"><button type="button" :disabled="form.processing" class="rounded bg-primary px-3 py-2 text-sm text-primary-foreground" @click="form.plan_version_id = String(plan.id); submitCheckout()">Buat invoice</button><button v-if="plan.trialDays > 0 && !subscription" type="button" :disabled="form.processing" class="rounded border px-3 py-2 text-sm" @click="form.plan_version_id = String(plan.id); startTrial()">Mulai trial {{ plan.trialDays }} hari</button></div></article></div>
            <p v-if="form.errors.plan_terms_changed" class="text-sm text-destructive">{{ form.errors.plan_terms_changed }}</p><p v-if="form.errors.subscription" class="text-sm text-destructive">{{ form.errors.subscription }}</p><p v-if="form.errors.billing_interval" class="text-sm text-destructive">{{ form.errors.billing_interval }}</p><p v-if="cancelForm.wasSuccessful" class="text-sm text-emerald-700">Pembatalan dijadwalkan.</p>
            <p class="text-xs text-muted-foreground">Payment gateway belum dipilih atau dikonfigurasi. Invoice yang dibuat tetap berstatus menunggu pembayaran.</p>
        </section>
    </main>
</template>
