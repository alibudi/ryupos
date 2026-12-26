<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    Activity,
    ArrowUpRight,
    Boxes,
    ChartNoAxesCombined,
    CircleDollarSign,
    Store,
} from '@lucide/vue';
import { dashboard } from '@/routes';
import { create as onboardingCreate } from '@/routes/onboarding';

interface DashboardOverview {
    name: string;
    role: string;
    inventory: null | {
        productCount: number;
        warehouseCount: number;
        stockLineCount: number;
        totalUnits: string;
        movementsToday: number;
    };
    pos: null | {
        salesTodayCount: number;
        salesTodayIdr: number;
        openShiftCount: number;
    };
    billing: null | {
        status: string;
        planName: string;
        periodEndsAt: string | null;
    };
}

const props = defineProps<{
    tenantContext?: {
        tenant: { slug: string; name: string };
        branch?: { slug: string; name: string };
    };
    overview?: DashboardOverview;
}>();
const page = usePage<{
    navigation: {
        groups: {
            title: string;
            items: { title: string; href: string; iconKey: string }[];
        }[];
    };
}>();
const shortcuts = computed(() => {
    const workspaceGroup = page.props.navigation.groups.find(
        (group) => group.title === 'Workspace',
    );
    return (
        workspaceGroup?.items ??
        page.props.navigation.groups.flatMap((group) => group.items)
    ).slice(0, 6);
});
const money = (amount: number): string =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(amount);
const stats = computed(() => {
    const cards: {
        label: string;
        value: string | number;
        hint: string;
        icon: typeof Store;
    }[] = [];
    if (props.overview?.pos) {
        cards.push(
            {
                label: 'Penjualan hari ini',
                value: money(props.overview.pos.salesTodayIdr),
                hint: `${props.overview.pos.salesTodayCount} transaksi selesai`,
                icon: CircleDollarSign,
            },
            {
                label: 'Shift aktif',
                value: props.overview.pos.openShiftCount,
                hint: 'Register outlet sedang buka',
                icon: Store,
            },
        );
    }
    if (props.overview?.inventory) {
        cards.push(
            {
                label: 'Produk aktif',
                value: props.overview.inventory.productCount,
                hint: 'Katalog tenant',
                icon: Boxes,
            },
            {
                label: 'Aktivitas stok hari ini',
                value: props.overview.inventory.movementsToday,
                hint: `${props.overview.inventory.stockLineCount} baris saldo · ${props.overview.inventory.warehouseCount} gudang`,
                icon: Activity,
            },
        );
    }
    if (props.overview?.billing) {
        cards.push({
            label: 'Subscription',
            value: props.overview.billing.status.replaceAll('_', ' '),
            hint: props.overview.billing.planName,
            icon: ChartNoAxesCombined,
        });
    }
    return cards;
});

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Ringkasan" />
    <main class="mx-auto w-full max-w-7xl space-y-7 p-4 md:p-7">
        <section
            class="relative overflow-hidden rounded-3xl bg-slate-950 px-6 py-8 text-white shadow-lg md:px-9 md:py-10"
        >
            <div
                class="pointer-events-none absolute -top-28 -right-14 size-80 rounded-full bg-teal-400/20 blur-3xl"
                aria-hidden="true"
            ></div>
            <div
                class="pointer-events-none absolute right-40 -bottom-36 size-72 rounded-full bg-cyan-400/10 blur-3xl"
                aria-hidden="true"
            ></div>
            <div
                class="relative flex flex-wrap items-end justify-between gap-5"
            >
                <div class="space-y-3">
                    <div
                        class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1.5 text-xs font-medium text-teal-100"
                    >
                        <span class="size-1.5 rounded-full bg-teal-300"></span>
                        {{ overview?.role || 'RyuPOS workspace' }}
                    </div>
                    <div>
                        <p class="text-sm text-slate-300">
                            {{ tenantContext?.tenant.name || 'RyuPOS'
                            }}<span v-if="tenantContext?.branch">
                                · {{ tenantContext.branch.name }}</span
                            >
                        </p>
                        <h1
                            class="mt-1 text-3xl font-semibold tracking-tight md:text-4xl"
                        >
                            {{
                                overview
                                    ? `Halo, ${overview.name}`
                                    : 'Selamat datang di RyuPOS'
                            }}
                        </h1>
                        <p
                            class="mt-2 max-w-2xl text-sm leading-6 text-slate-300"
                        >
                            {{
                                tenantContext
                                    ? 'Ringkasan kerja hari ini dan akses cepat ke fitur yang tersedia untuk role Anda.'
                                    : 'Pilih tenant dan outlet yang ingin Anda kelola dari daftar workspace.'
                            }}
                        </p>
                    </div>
                </div>
                <Link
                    v-if="shortcuts[0]"
                    :href="shortcuts[0].href"
                    class="inline-flex items-center gap-2 rounded-xl bg-teal-300 px-4 py-2.5 text-sm font-semibold text-slate-950 transition hover:bg-teal-200"
                >
                    {{ shortcuts[0].title }} <ArrowUpRight class="size-4" />
                </Link>
                <Link
                    v-else-if="!tenantContext"
                    :href="onboardingCreate()"
                    class="inline-flex items-center gap-2 rounded-xl bg-teal-300 px-4 py-2.5 text-sm font-semibold text-slate-950 transition hover:bg-teal-200"
                >
                    Buat workspace <ArrowUpRight class="size-4" />
                </Link>
            </div>
        </section>

        <section
            v-if="stats.length"
            class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
        >
            <article
                v-for="(stat, index) in stats"
                :key="stat.label"
                class="group rounded-2xl border bg-card p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-sm font-medium text-muted-foreground">
                            {{ stat.label }}
                        </p>
                        <p
                            class="mt-3 text-2xl font-semibold tracking-tight capitalize"
                        >
                            {{ stat.value }}
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{ stat.hint }}
                        </p>
                    </div>
                    <span
                        class="flex size-10 items-center justify-center rounded-xl"
                        :class="
                            index % 2 === 0
                                ? 'bg-accent text-accent-foreground'
                                : 'bg-primary/10 text-primary'
                        "
                    >
                        <component :is="stat.icon" class="size-5" />
                    </span>
                </div>
            </article>
        </section>

        <section class="grid gap-5 lg:grid-cols-[1.3fr_0.7fr]">
            <article class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                <div class="flex items-center gap-3">
                    <span
                        class="flex size-10 items-center justify-center rounded-xl bg-accent text-accent-foreground"
                        ><ChartNoAxesCombined class="size-5"
                    /></span>
                    <div>
                        <h2 class="font-semibold">Ruang kerja Anda</h2>
                        <p class="text-sm text-muted-foreground">
                            Modul mengikuti permission dan paket tenant.
                        </p>
                    </div>
                </div>
                <div class="mt-5 grid gap-3 sm:grid-cols-2">
                    <div
                        v-if="overview?.inventory"
                        class="rounded-xl border bg-background p-4"
                    >
                        <div
                            class="flex items-center gap-2 text-sm font-semibold"
                        >
                            <Boxes class="size-4 text-primary" /> Inventory
                        </div>
                        <p class="mt-2 text-sm text-muted-foreground">
                            {{ overview.inventory.totalUnits }} unit tersedia
                            pada {{ overview.inventory.stockLineCount }} saldo
                            gudang.
                        </p>
                    </div>
                    <div
                        v-if="overview?.pos"
                        class="rounded-xl border bg-background p-4"
                    >
                        <div
                            class="flex items-center gap-2 text-sm font-semibold"
                        >
                            <Store class="size-4 text-primary" /> Point of Sales
                        </div>
                        <p class="mt-2 text-sm text-muted-foreground">
                            {{ overview.pos.salesTodayCount }} transaksi hari
                            ini dan {{ overview.pos.openShiftCount }} shift
                            aktif.
                        </p>
                    </div>
                    <div
                        v-if="overview?.billing"
                        class="rounded-xl border bg-background p-4"
                    >
                        <div
                            class="flex items-center gap-2 text-sm font-semibold"
                        >
                            <CircleDollarSign class="size-4 text-primary" />
                            Langganan
                        </div>
                        <p class="mt-2 text-sm text-muted-foreground">
                            {{ overview.billing.planName }} · status
                            {{ overview.billing.status.replaceAll('_', ' ')
                            }}<span v-if="overview.billing.periodEndsAt">
                                · berakhir
                                {{ overview.billing.periodEndsAt }}</span
                            >
                        </p>
                    </div>
                    <div
                        v-if="!overview && !tenantContext"
                        class="rounded-xl border border-dashed p-5 text-sm text-muted-foreground sm:col-span-2"
                    >
                        Workspace yang ditampilkan di sidebar mengikuti
                        membership aktif dan permission dashboard Anda.
                    </div>
                    <div
                        v-else-if="
                            !overview?.inventory &&
                            !overview?.pos &&
                            !overview?.billing
                        "
                        class="rounded-xl border border-dashed p-5 text-sm text-muted-foreground sm:col-span-2"
                    >
                        Belum ada modul yang aktif untuk akun ini. Minta owner
                        tenant memberikan permission yang sesuai atau
                        mengaktifkan paket modul.
                    </div>
                </div>
            </article>

            <article class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                <h2 class="font-semibold">Akses cepat</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Menu yang dapat dibuka dengan permission Anda.
                </p>
                <nav class="mt-4 space-y-2">
                    <Link
                        v-for="item in shortcuts"
                        :key="item.href"
                        :href="item.href"
                        class="flex items-center justify-between gap-3 rounded-xl border px-3 py-3 text-sm font-medium transition hover:border-primary/30 hover:bg-accent/60"
                    >
                        <span>{{ item.title }}</span
                        ><ArrowUpRight class="size-4 text-muted-foreground" />
                    </Link>
                    <p
                        v-if="shortcuts.length === 0"
                        class="rounded-xl border border-dashed p-4 text-sm text-muted-foreground"
                    >
                        Belum ada menu yang tersedia untuk role ini.
                    </p>
                </nav>
            </article>
        </section>
    </main>
</template>
