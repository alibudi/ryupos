<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CheckCircle2,
    LoaderCircle,
    MailCheck,
    XCircle,
} from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import AuthBase from '@/layouts/AuthLayout.vue';
import { dashboard, login, register } from '@/routes';
import { accept as acceptInvitation } from '@/routes/invitations';
import { notice as verificationNotice } from '@/routes/verification';

interface InvitationSummary {
    tenantName: string;
    roleName: string;
    roleScope: 'tenant' | 'branch';
    branchName: string | null;
    expiresAt: string;
}

const props = defineProps<{
    state:
        | 'valid'
        | 'unauthenticated'
        | 'unverified'
        | 'email_mismatch'
        | 'expired'
        | 'revoked'
        | 'accepted'
        | 'invalid'
        | 'tenant_inactive'
        | 'role_or_branch_invalid';
    token: string;
    invitation: InvitationSummary | null;
}>();

const form = useForm({
    token: props.token,
});

function submitAccept(): void {
    if (form.processing || props.state !== 'valid') {
        return;
    }

    form.post(acceptInvitation.url());
}

function formatDate(value: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}
</script>

<template>
    <AuthBase
        title="Undangan Workspace"
        description="Konfirmasi undangan bergabung ke workspace RyuPOS."
    >
        <Head title="Terima undangan" />

        <div class="space-y-5">
            <div
                v-if="invitation"
                class="rounded-xl border bg-muted/40 p-4 text-sm"
            >
                <p class="font-semibold text-foreground">
                    {{ invitation.tenantName }}
                </p>
                <p class="mt-1 text-muted-foreground">
                    Role: <strong>{{ invitation.roleName }}</strong>
                    <span v-if="invitation.branchName">
                        · Cabang: <strong>{{ invitation.branchName }}</strong>
                    </span>
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Berlaku hingga {{ formatDate(invitation.expiresAt) }}
                </p>
            </div>

            <div v-if="state === 'valid'" class="space-y-4">
                <div
                    class="flex items-start gap-2 rounded-lg border border-emerald-500/40 bg-emerald-50 p-3 text-sm text-emerald-950 dark:bg-emerald-950/30 dark:text-emerald-100"
                >
                    <MailCheck class="mt-0.5 size-4 shrink-0" />
                    <p>
                        Undangan valid dan siap diterima oleh akun Anda.
                    </p>
                </div>
                <InputError :message="form.errors.token" />
                <Button
                    type="button"
                    class="w-full"
                    :disabled="form.processing"
                    @click="submitAccept"
                >
                    <LoaderCircle
                        v-if="form.processing"
                        class="size-4 animate-spin"
                    />
                    {{
                        form.processing
                            ? 'Memproses...'
                            : 'Terima undangan & bergabung'
                    }}
                </Button>
            </div>

            <div v-else-if="state === 'unauthenticated'" class="space-y-3">
                <p class="text-sm text-muted-foreground">
                    Masuk atau daftar menggunakan email yang menerima undangan
                    ini untuk melanjutkan.
                </p>
                <div class="grid gap-2 sm:grid-cols-2">
                    <Button as-child>
                        <Link :href="login()">Masuk</Link>
                    </Button>
                    <Button variant="outline" as-child>
                        <Link :href="register()">Daftar akun</Link>
                    </Button>
                </div>
            </div>

            <div v-else-if="state === 'unverified'" class="space-y-3">
                <div
                    class="flex items-start gap-2 rounded-lg border border-amber-500/40 bg-amber-50 p-3 text-sm text-amber-950 dark:bg-amber-950/30 dark:text-amber-100"
                >
                    <AlertTriangle class="mt-0.5 size-4 shrink-0" />
                    <p>
                        Verifikasi alamat email Anda terlebih dahulu sebelum
                        menerima undangan.
                    </p>
                </div>
                <Button class="w-full" as-child>
                    <Link :href="verificationNotice()"
                        >Lanjutkan verifikasi email</Link
                    >
                </Button>
            </div>

            <div v-else-if="state === 'email_mismatch'" class="space-y-3">
                <div
                    class="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive"
                >
                    <XCircle class="mt-0.5 size-4 shrink-0" />
                    <p>
                        Email akun yang sedang masuk tidak sesuai dengan email
                        penerima undangan ini.
                    </p>
                </div>
                <Button variant="outline" class="w-full" as-child>
                    <Link :href="dashboard()">Kembali ke dashboard</Link>
                </Button>
            </div>

            <div v-else-if="state === 'accepted'" class="space-y-3">
                <div
                    class="flex items-start gap-2 rounded-lg border border-emerald-500/40 bg-emerald-50 p-3 text-sm text-emerald-950 dark:bg-emerald-950/30 dark:text-emerald-100"
                >
                    <CheckCircle2 class="mt-0.5 size-4 shrink-0" />
                    <p>Undangan ini sudah pernah diterima sebelumnya.</p>
                </div>
                <Button variant="outline" class="w-full" as-child>
                    <Link :href="dashboard()">Buka dashboard</Link>
                </Button>
            </div>

            <div v-else class="space-y-3">
                <div
                    class="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive"
                >
                    <XCircle class="mt-0.5 size-4 shrink-0" />
                    <p v-if="state === 'expired'">
                        Undangan ini sudah kedaluwarsa. Minta pengirim untuk
                        mengirim ulang undangan.
                    </p>
                    <p v-else-if="state === 'revoked'">
                        Undangan ini sudah dibatalkan oleh pengelola workspace.
                    </p>
                    <p v-else-if="state === 'tenant_inactive'">
                        Workspace saat ini sedang tidak aktif dan tidak dapat
                        menerima anggota baru.
                    </p>
                    <p v-else-if="state === 'role_or_branch_invalid'">
                        Role atau cabang yang ditugaskan sudah tidak aktif.
                        Hubungi pengelola workspace.
                    </p>
                    <p v-else>
                        Tautan undangan tidak valid atau tidak ditemukan.
                    </p>
                </div>
                <Button variant="outline" class="w-full" as-child>
                    <Link :href="dashboard()">Kembali ke dashboard</Link>
                </Button>
            </div>
        </div>
    </AuthBase>
</template>

