<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import { store as cashMovementStore } from '@/routes/tenant/branches/pos/cash_movements';
import posRoutes from '@/routes/tenant/branches/pos';
import { close as closeShiftRoute } from '@/routes/tenant/branches/pos/shifts';

interface Shift {
    id: number;
    register: string;
    cashier: string;
    status: 'open' | 'closed';
    openingCashIdr: number;
    expectedCashIdr: number;
    countedCashIdr: number | null;
    varianceIdr: number | null;
    openedAt: string;
    closedAt: string | null;
    canClose: boolean;
}

const props = defineProps<{
    tenant: { slug: string };
    branch: { slug: string };
    shifts: {
        data: Shift[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    canManageCash: boolean;
}>();
const args = { tenant: props.tenant.slug, branch: props.branch.slug };
const openShifts = computed(() => props.shifts.data.filter((shift) => shift.status === 'open'));
const countedCash = reactive<Record<number, number>>(
    Object.fromEntries(openShifts.value.map((shift) => [shift.id, shift.expectedCashIdr])),
);
const closeForm = useForm({ counted_closing_cash_idr: 0 });
const closeShiftError = computed(() => (closeForm.errors as Record<string, string>).shift);
const cashForm = useForm({
    shift_id: openShifts.value[0]?.id ?? 0,
    kind: 'cash_in' as 'cash_in' | 'cash_out',
    amount_idr: 0,
    reason: '',
    idempotency_key: crypto.randomUUID(),
});

const money = (amount: number | null): string =>
    new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(amount ?? 0);

function closeShift(shift: Shift): void {
    closeForm.counted_closing_cash_idr = countedCash[shift.id] ?? 0;
    closeForm.post(closeShiftRoute.url({ ...args, shift: shift.id }));
}

function recordMovement(): void {
    cashForm.post(cashMovementStore.url(args), {
        preserveScroll: true,
        onSuccess: () => {
            cashForm.reset('amount_idr', 'reason');
            cashForm.idempotency_key = crypto.randomUUID();
        },
        onError: () => {
            cashForm.idempotency_key = crypto.randomUUID();
        },
    });
}
</script>

<template>
    <Head title="Shift kasir" />
    <main class="space-y-5 p-4 md:p-6">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold">Shift kasir</h1>
                <p class="text-sm text-muted-foreground">Saldo sistem, setoran, pengeluaran, dan rekonsiliasi kas outlet.</p>
            </div>
            <Link :href="posRoutes.index.url(args)" class="rounded-md border px-4 py-2 text-sm">Kembali ke kasir</Link>
        </header>

        <section v-if="canManageCash && openShifts.length > 0" class="space-y-3 rounded-xl border bg-card p-4">
            <div>
                <h2 class="font-semibold">Pergerakan kas</h2>
                <p class="text-sm text-muted-foreground">Catat kas masuk atau keluar pada shift aktif. Setiap catatan tersimpan satu kali.</p>
            </div>
            <form class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5" @submit.prevent="recordMovement">
                <label class="space-y-1 text-sm">Shift
                    <select v-model.number="cashForm.shift_id" required class="w-full rounded-md border bg-background px-3 py-2">
                        <option v-for="shift in openShifts" :key="shift.id" :value="shift.id">{{ shift.register }} · {{ shift.cashier }}</option>
                    </select>
                </label>
                <label class="space-y-1 text-sm">Jenis
                    <select v-model="cashForm.kind" class="w-full rounded-md border bg-background px-3 py-2">
                        <option value="cash_in">Kas masuk</option><option value="cash_out">Kas keluar</option>
                    </select>
                </label>
                <label class="space-y-1 text-sm">Nominal (IDR)
                    <input v-model.number="cashForm.amount_idr" required min="1" step="1" type="number" class="w-full rounded-md border bg-background px-3 py-2" />
                </label>
                <label class="space-y-1 text-sm sm:col-span-2">Alasan
                    <input v-model="cashForm.reason" required maxlength="255" class="w-full rounded-md border bg-background px-3 py-2" />
                </label>
                <p v-if="cashForm.errors.amount_idr || cashForm.errors.shift_id || cashForm.errors.reason" class="text-sm text-destructive sm:col-span-2 xl:col-span-5">
                    {{ cashForm.errors.amount_idr || cashForm.errors.shift_id || cashForm.errors.reason }}
                </p>
                <button :disabled="cashForm.processing" class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground disabled:opacity-50 sm:col-span-2 xl:col-span-5">
                    {{ cashForm.processing ? 'Menyimpan…' : 'Catat pergerakan kas' }}
                </button>
            </form>
        </section>

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full min-w-[880px] text-left text-sm">
                <thead class="bg-muted/50"><tr><th class="p-3">Register / Kasir</th><th class="p-3">Status</th><th class="p-3">Buka</th><th class="p-3">Kas sistem</th><th class="p-3">Kas aktual</th><th class="p-3">Selisih</th><th class="p-3">Tindakan</th></tr></thead>
                <tbody>
                    <tr v-for="shift in shifts.data" :key="shift.id" class="border-t">
                        <td class="p-3"><p class="font-medium">{{ shift.register }}</p><p class="text-xs text-muted-foreground">{{ shift.cashier }}</p></td>
                        <td class="p-3"><span class="rounded-full px-2 py-1 text-xs" :class="shift.status === 'open' ? 'bg-emerald-100 text-emerald-800' : 'bg-muted text-muted-foreground'">{{ shift.status === 'open' ? 'Aktif' : 'Ditutup' }}</span></td>
                        <td class="p-3">{{ new Date(shift.openedAt).toLocaleString('id-ID') }}</td>
                        <td class="p-3">{{ money(shift.expectedCashIdr) }}</td>
                        <td class="p-3">
                            <input v-if="shift.canClose" v-model.number="countedCash[shift.id]" type="number" min="0" step="1" :aria-label="`Kas aktual shift ${shift.id}`" class="w-32 rounded-md border bg-background px-2 py-1" />
                            <span v-else>{{ shift.countedCashIdr === null ? '—' : money(shift.countedCashIdr) }}</span>
                        </td>
                        <td class="p-3" :class="(shift.varianceIdr ?? 0) < 0 ? 'text-destructive' : ''">{{ shift.varianceIdr === null ? '—' : money(shift.varianceIdr) }}</td>
                        <td class="p-3"><button v-if="shift.canClose" :disabled="closeForm.processing" class="rounded-md border px-3 py-1.5" @click="closeShift(shift)">Tutup shift</button><span v-else-if="shift.status === 'closed'" class="text-xs text-muted-foreground">Ditutup {{ shift.closedAt ? new Date(shift.closedAt).toLocaleString('id-ID') : '' }}</span></td>
                    </tr>
                    <tr v-if="shifts.data.length === 0"><td colspan="7" class="p-8 text-center text-muted-foreground">Belum ada shift.</td></tr>
                </tbody>
            </table>
        </div>
        <p v-if="closeForm.errors.counted_closing_cash_idr || closeShiftError" class="text-sm text-destructive">{{ closeForm.errors.counted_closing_cash_idr || closeShiftError }}</p>
        <nav v-if="shifts.links.length > 3" class="flex flex-wrap gap-1"><a v-for="link in shifts.links" :key="link.label" :href="link.url ?? undefined" :aria-current="link.active ? 'page' : undefined" class="rounded border px-3 py-2 text-sm" :class="{ 'bg-primary text-primary-foreground': link.active, 'pointer-events-none opacity-50': link.url === null }" v-html="link.label" /></nav>
    </main>
</template>
