<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { ArrowRight, Building2, LoaderCircle, Store } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import { create, store } from '@/routes/onboarding';

const form = useForm({
    name: '',
    slug: '',
    branch_name: '',
    branch_code: 'HO-01',
    idempotency_key: crypto.randomUUID(),
});

const slugEditedManually = ref(false);

function toSlug(value: string): string {
    return value
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[^\w\s-]/g, '')
        .trim()
        .replace(/[\s_-]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 64);
}

function handleNameInput(value: string | number): void {
    const stringValue = String(value);
    form.name = stringValue;
    if (!slugEditedManually.value) {
        form.slug = toSlug(stringValue);
    }
}

function handleSlugInput(value: string | number): void {
    slugEditedManually.value = true;
    form.slug = toSlug(String(value));
}

function handleBranchCodeInput(value: string | number): void {
    form.branch_code = String(value)
        .toUpperCase()
        .replace(/[^A-Z0-9-]/g, '')
        .slice(0, 32);
}

function submit(): void {
    if (form.processing) {
        return;
    }

    form.post(store.url(), {
        preserveScroll: true,
    });
}

function resetForNewWorkspace(): void {
    form.reset();
    form.clearErrors();
    form.idempotency_key = crypto.randomUUID();
    slugEditedManually.value = false;
}

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Buat workspace', href: create() },
        ],
    },
});
</script>

<template>
    <Head title="Buat workspace" />
    <main class="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-7">
        <section class="rounded-2xl border bg-card p-6 shadow-sm md:p-8">
            <div class="flex items-start gap-4">
                <span
                    class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-accent text-accent-foreground"
                >
                    <Building2 class="size-5" />
                </span>
                <div class="space-y-1">
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Buat workspace baru
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Siapkan identitas bisnis dan cabang pertama Anda.
                        Workspace baru dimulai dalam status
                        <strong>menunggu aktivasi</strong> sampai proses
                        langganan diselesaikan.
                    </p>
                </div>
            </div>

            <div
                v-if="form.errors.idempotency_key"
                role="alert"
                class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-sm text-destructive"
            >
                <p>{{ form.errors.idempotency_key }}</p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="resetForNewWorkspace"
                >
                    Buat permintaan baru
                </Button>
            </div>

            <form class="mt-6 space-y-6" @submit.prevent="submit">
                <div class="space-y-4">
                    <div class="flex items-center gap-2 text-sm font-medium">
                        <Building2 class="size-4 text-primary" />
                        Identitas workspace
                    </div>

                    <div class="grid gap-2">
                        <Label for="workspace-name">Nama bisnis / workspace</Label>
                        <Input
                            id="workspace-name"
                            :model-value="form.name"
                            type="text"
                            name="name"
                            required
                            maxlength="120"
                            placeholder="Contoh: Kopi Nusantara"
                            autocomplete="organization"
                            :aria-invalid="Boolean(form.errors.name)"
                            :disabled="form.processing"
                            @update:model-value="handleNameInput"
                        />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="workspace-slug">Slug workspace</Label>
                        <Input
                            id="workspace-slug"
                            :model-value="form.slug"
                            type="text"
                            name="slug"
                            required
                            maxlength="64"
                            placeholder="kopi-nusantara"
                            :aria-invalid="Boolean(form.errors.slug)"
                            :disabled="form.processing"
                            @update:model-value="handleSlugInput"
                        />
                        <p class="text-xs text-muted-foreground">
                            Digunakan pada URL workspace Anda:
                            <span class="font-mono"
                                >/app/{{ form.slug || 'slug-anda' }}</span
                            >
                        </p>
                        <InputError :message="form.errors.slug" />
                    </div>
                </div>

                <div class="space-y-4 border-t pt-6">
                    <div class="flex items-center gap-2 text-sm font-medium">
                        <Store class="size-4 text-primary" />
                        Cabang pertama
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="branch-name">Nama cabang pertama</Label>
                            <Input
                                id="branch-name"
                                v-model="form.branch_name"
                                type="text"
                                name="branch_name"
                                required
                                maxlength="120"
                                placeholder="Contoh: Cabang Utama"
                                :aria-invalid="Boolean(form.errors.branch_name)"
                                :disabled="form.processing"
                            />
                            <InputError :message="form.errors.branch_name" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="branch-code">Kode cabang</Label>
                            <Input
                                id="branch-code"
                                :model-value="form.branch_code"
                                type="text"
                                name="branch_code"
                                required
                                maxlength="32"
                                placeholder="HO-01"
                                :aria-invalid="Boolean(form.errors.branch_code)"
                                :disabled="form.processing"
                                @update:model-value="handleBranchCodeInput"
                            />
                            <InputError :message="form.errors.branch_code" />
                        </div>
                    </div>
                </div>

                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-t pt-6"
                >
                    <Link
                        :href="dashboard()"
                        class="text-sm text-muted-foreground hover:text-foreground hover:underline"
                    >
                        Kembali ke dashboard
                    </Link>
                    <Button
                        type="submit"
                        :disabled="form.processing"
                        class="min-w-44"
                    >
                        <LoaderCircle
                            v-if="form.processing"
                            class="size-4 animate-spin"
                        />
                        <span>{{
                            form.processing
                                ? 'Membuat workspace...'
                                : 'Buat workspace'
                        }}</span>
                        <ArrowRight
                            v-if="!form.processing"
                            class="size-4"
                        />
                    </Button>
                </div>
            </form>
        </section>

        <section
            class="rounded-2xl border border-dashed bg-muted/30 p-5 text-sm text-muted-foreground"
        >
            <p class="font-medium text-foreground">Langkah berikutnya</p>
            <p class="mt-1">
                Setelah workspace dibuat, Anda akan diarahkan ke halaman
                langganan &amp; billing sebagai <strong>Owner</strong>. Modul
                operasional seperti Inventory, POS, dan laporan belum dapat
                diakses sebelum workspace aktif.
            </p>
        </section>
    </main>
</template>

