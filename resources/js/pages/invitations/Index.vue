<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import {
    Ban,
    LoaderCircle,
    MailPlus,
    RefreshCw,
    Search,
    Users,
} from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    index as invitationsIndex,
    resend as invitationResend,
    revoke as invitationRevoke,
    store as invitationStore,
} from '@/routes/tenant/invitations';

interface RoleOption {
    id: number;
    name: string;
    slug: string;
    scope: 'tenant' | 'branch';
}

interface BranchOption {
    id: number;
    name: string;
    code: string;
    slug: string;
}

interface InvitationItem {
    id: number;
    email: string;
    status: 'pending' | 'accepted' | 'revoked' | 'expired';
    role_scope: 'tenant' | 'branch';
    role: { id: number; name: string; slug: string; scope: string } | null;
    branch: { id: number; name: string; slug: string } | null;
    invited_by: string | null;
    expires_at: string;
    accepted_at: string | null;
    revoked_at: string | null;
    resent_at: string | null;
    resent_count: number;
    created_at: string | null;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

const props = defineProps<{
    tenant: { name: string; slug: string };
    invitations: {
        data: InvitationItem[];
        links: PaginationLink[];
        total: number;
    };
    filters: { status: string; search: string };
    roles: RoleOption[];
    branches: BranchOption[];
}>();

const createForm = useForm({
    email: '',
    role_id: '',
    branch_id: '',
});

const filterStatus = ref(props.filters.status ?? '');
const filterSearch = ref(props.filters.search ?? '');
const filtering = ref(false);

const pendingAction = ref<{
    type: 'resend' | 'revoke';
    invitation: InvitationItem;
} | null>(null);
const actionProcessing = ref(false);

const selectedRole = computed(() =>
    props.roles.find((role) => String(role.id) === String(createForm.role_id)),
);
const requiresBranch = computed(() => selectedRole.value?.scope === 'branch');

const statusBadgeClass = (status: InvitationItem['status']): string => {
    switch (status) {
        case 'pending':
            return 'bg-amber-100 text-amber-900 dark:bg-amber-900/30 dark:text-amber-200';
        case 'accepted':
            return 'bg-emerald-100 text-emerald-900 dark:bg-emerald-900/30 dark:text-emerald-200';
        case 'revoked':
            return 'bg-rose-100 text-rose-900 dark:bg-rose-900/30 dark:text-rose-200';
        default:
            return 'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300';
    }
};

const statusLabel = (status: InvitationItem['status']): string => {
    switch (status) {
        case 'pending':
            return 'Menunggu';
        case 'accepted':
            return 'Diterima';
        case 'revoked':
            return 'Dibatalkan';
        default:
            return 'Kedaluwarsa';
    }
};

function formatDate(value: string | null): string {
    if (!value) {
        return '-';
    }

    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

function handleRoleChange(): void {
    if (!requiresBranch.value) {
        createForm.branch_id = '';
    }
}

function submitCreate(): void {
    if (createForm.processing) {
        return;
    }

    createForm
        .transform((data) => ({
            email: data.email.trim(),
            role_id: Number(data.role_id),
            branch_id:
                requiresBranch.value && data.branch_id
                    ? Number(data.branch_id)
                    : null,
        }))
        .post(invitationStore.url({ tenant: props.tenant.slug }), {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset();
            },
        });
}

function applyFilters(): void {
    filtering.value = true;
    router.get(
        invitationsIndex.url({ tenant: props.tenant.slug }),
        {
            status: filterStatus.value || undefined,
            search: filterSearch.value.trim() || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onFinish: () => {
                filtering.value = false;
            },
        },
    );
}

function openActionDialog(
    type: 'resend' | 'revoke',
    invitation: InvitationItem,
): void {
    pendingAction.value = { type, invitation };
}

function closeActionDialog(): void {
    if (!actionProcessing.value) {
        pendingAction.value = null;
    }
}

function confirmAction(): void {
    if (!pendingAction.value || actionProcessing.value) {
        return;
    }

    const { type, invitation } = pendingAction.value;
    const url =
        type === 'resend'
            ? invitationResend.url({
                  tenant: props.tenant.slug,
                  invitation: invitation.id,
              })
            : invitationRevoke.url({
                  tenant: props.tenant.slug,
                  invitation: invitation.id,
              });

    actionProcessing.value = true;
    router.post(
        url,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                actionProcessing.value = false;
                pendingAction.value = null;
            },
        },
    );
}
</script>

<template>
    <Head title="Undangan tim" />
    <main class="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-7">
        <header class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-start gap-3">
                <span
                    class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-accent text-accent-foreground"
                >
                    <Users class="size-5" />
                </span>
                <div>
                    <p class="text-sm text-muted-foreground">
                        {{ tenant.name }}
                    </p>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Undangan tim
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Undang anggota baru ke workspace dan atur role sesuai
                        cakupan tenant atau cabang.
                    </p>
                </div>
            </div>
        </header>

        <section class="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
            <div class="flex items-center gap-2 text-sm font-semibold">
                <MailPlus class="size-4 text-primary" />
                Kirim undangan baru
            </div>

            <form
                class="mt-4 grid gap-4 md:grid-cols-4 md:items-end"
                @submit.prevent="submitCreate"
            >
                <div class="grid gap-2 md:col-span-1">
                    <Label for="invite-email">Email penerima</Label>
                    <Input
                        id="invite-email"
                        v-model="createForm.email"
                        type="email"
                        required
                        maxlength="255"
                        placeholder="nama@perusahaan.com"
                        :disabled="createForm.processing"
                    />
                    <InputError :message="createForm.errors.email" />
                </div>

                <div class="grid gap-2">
                    <Label for="invite-role">Role</Label>
                    <select
                        id="invite-role"
                        v-model="createForm.role_id"
                        required
                        :disabled="createForm.processing"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-none"
                        @change="handleRoleChange"
                    >
                        <option value="" disabled>Pilih role</option>
                        <option
                            v-for="role in roles"
                            :key="role.id"
                            :value="String(role.id)"
                        >
                            {{ role.name }} ({{
                                role.scope === 'tenant' ? 'Tenant' : 'Cabang'
                            }})
                        </option>
                    </select>
                    <InputError :message="createForm.errors.role_id" />
                </div>

                <div class="grid gap-2">
                    <Label for="invite-branch">Cabang</Label>
                    <select
                        id="invite-branch"
                        v-model="createForm.branch_id"
                        :required="requiresBranch"
                        :disabled="!requiresBranch || createForm.processing"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs disabled:opacity-50"
                    >
                        <option value="">
                            {{
                                requiresBranch
                                    ? 'Pilih cabang'
                                    : 'Berlaku di seluruh tenant'
                            }}
                        </option>
                        <option
                            v-for="branch in branches"
                            :key="branch.id"
                            :value="String(branch.id)"
                        >
                            {{ branch.name }} ({{ branch.code }})
                        </option>
                    </select>
                    <InputError :message="createForm.errors.branch_id" />
                </div>

                <Button
                    type="submit"
                    :disabled="createForm.processing"
                    class="w-full"
                >
                    <LoaderCircle
                        v-if="createForm.processing"
                        class="size-4 animate-spin"
                    />
                    <span>{{
                        createForm.processing
                            ? 'Mengirim...'
                            : 'Kirim undangan'
                    }}</span>
                </Button>
            </form>
        </section>

        <section class="space-y-4 rounded-2xl border bg-card p-5 shadow-sm md:p-6">
            <form
                class="flex flex-wrap items-center justify-between gap-3"
                @submit.prevent="applyFilters"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <div class="relative w-64 max-w-full">
                        <Search
                            class="pointer-events-none absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                        />
                        <Input
                            v-model="filterSearch"
                            type="search"
                            placeholder="Cari email..."
                            class="pl-8"
                        />
                    </div>
                    <select
                        v-model="filterStatus"
                        class="flex h-9 rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs"
                        @change="applyFilters"
                    >
                        <option value="">Semua status</option>
                        <option value="pending">Menunggu</option>
                        <option value="accepted">Diterima</option>
                        <option value="expired">Kedaluwarsa</option>
                        <option value="revoked">Dibatalkan</option>
                    </select>
                    <Button
                        type="submit"
                        variant="outline"
                        size="sm"
                        :disabled="filtering"
                    >
                        Filter
                    </Button>
                </div>
                <p class="text-xs text-muted-foreground">
                    Total: {{ invitations.total }} undangan
                </p>
            </form>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="border-b text-xs text-muted-foreground uppercase">
                        <tr>
                            <th class="py-3 pr-4">Email</th>
                            <th class="py-3 pr-4">Role &amp; cakupan</th>
                            <th class="py-3 pr-4">Status</th>
                            <th class="py-3 pr-4">Pengirim</th>
                            <th class="py-3 pr-4">Kedaluwarsa / diterima</th>
                            <th class="py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="item in invitations.data"
                            :key="item.id"
                            class="align-top"
                        >
                            <td class="py-3 pr-4">
                                <p class="font-medium">{{ item.email }}</p>
                                <p class="text-xs text-muted-foreground">
                                    Dibuat: {{ formatDate(item.created_at) }}
                                </p>
                            </td>
                            <td class="py-3 pr-4">
                                <p class="font-medium">
                                    {{ item.role?.name ?? '-' }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        item.role_scope === 'tenant'
                                            ? 'Tenant'
                                            : `Cabang · ${item.branch?.name ?? '-'}`
                                    }}
                                </p>
                            </td>
                            <td class="py-3 pr-4">
                                <span
                                    class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium"
                                    :class="statusBadgeClass(item.status)"
                                >
                                    {{ statusLabel(item.status) }}
                                </span>
                                <p
                                    v-if="item.resent_count > 0"
                                    class="mt-1 text-xs text-muted-foreground"
                                >
                                    Dikirim ulang {{ item.resent_count }}×
                                </p>
                            </td>
                            <td class="py-3 pr-4 text-muted-foreground">
                                {{ item.invited_by ?? '-' }}
                            </td>
                            <td class="py-3 pr-4 text-xs text-muted-foreground">
                                <p v-if="item.accepted_at">
                                    Diterima: {{ formatDate(item.accepted_at) }}
                                </p>
                                <p v-else-if="item.revoked_at">
                                    Dibatalkan:
                                    {{ formatDate(item.revoked_at) }}
                                </p>
                                <p v-else>
                                    Berlaku s/d:
                                    {{ formatDate(item.expires_at) }}
                                </p>
                            </td>
                            <td class="py-3 text-right">
                                <div
                                    v-if="item.status === 'pending'"
                                    class="inline-flex items-center gap-2"
                                >
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="openActionDialog('resend', item)"
                                    >
                                        <RefreshCw class="size-3.5" />
                                        Kirim ulang
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        class="text-destructive hover:text-destructive"
                                        @click="openActionDialog('revoke', item)"
                                    >
                                        <Ban class="size-3.5" />
                                        Batalkan
                                    </Button>
                                </div>
                                <span
                                    v-else
                                    class="text-xs text-muted-foreground"
                                    >-</span
                                >
                            </td>
                        </tr>
                        <tr v-if="invitations.data.length === 0">
                            <td
                                colspan="6"
                                class="py-10 text-center text-sm text-muted-foreground"
                            >
                                Belum ada undangan yang sesuai dengan filter.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <nav
                v-if="invitations.links.length > 3"
                class="flex flex-wrap gap-2 pt-2"
            >
                <Link
                    v-for="link in invitations.links"
                    :key="link.label"
                    :href="link.url ?? '#'"
                    class="rounded border px-3 py-1 text-xs"
                    :class="[
                        link.active
                            ? 'bg-primary text-primary-foreground'
                            : 'hover:bg-accent',
                        !link.url ? 'pointer-events-none opacity-40' : '',
                    ]"
                >
                    <span v-html="link.label" />
                </Link>
            </nav>
        </section>

        <Dialog
            :open="pendingAction !== null"
            @update:open="(open) => !open && closeActionDialog()"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {{
                            pendingAction?.type === 'resend'
                                ? 'Kirim ulang undangan?'
                                : 'Batalkan undangan?'
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        <template v-if="pendingAction?.type === 'resend'">
                            Token sebelumnya untuk
                            <strong>{{ pendingAction.invitation.email }}</strong>
                            akan langsung tidak berlaku dan diganti dengan tautan
                            baru yang berlaku 7 hari.
                        </template>
                        <template v-else-if="pendingAction">
                            Undangan untuk
                            <strong>{{ pendingAction.invitation.email }}</strong>
                            akan dibatalkan secara permanen dan tidak dapat
                            digunakan kembali.
                        </template>
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="actionProcessing"
                        @click="closeActionDialog"
                    >
                        Tutup
                    </Button>
                    <Button
                        type="button"
                        :variant="
                            pendingAction?.type === 'revoke'
                                ? 'destructive'
                                : 'default'
                        "
                        :disabled="actionProcessing"
                        @click="confirmAction"
                    >
                        <LoaderCircle
                            v-if="actionProcessing"
                            class="size-4 animate-spin"
                        />
                        {{
                            pendingAction?.type === 'resend'
                                ? 'Ya, kirim ulang'
                                : 'Ya, batalkan'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </main>
</template>

