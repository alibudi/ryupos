# RyuPOS — FND-05A Tenant-Scoped Audit Persistence Report

Tanggal: `2026-12-26`  
Branch: `main`  
Test DB: `ryupos_test` (MariaDB 10.11.13)

## 1. Existing Audit Infrastructure
- `platform_audit_events`: global platform audit (tidak memiliki `tenant_id` maupun `actor_membership_id`). Tidak dicampur dengan tenant audit.
- `inventory_workflow_events`: khusus workflow inventory (adjustment, opname, transfer). Tidak dipakai untuk foundation/tenancy.
- Keputusan: menambahkan tabel tenant-scoped terpisah **`tenant_audit_events`**.

## 2. Schema, Indexes & Constraints
Migrasi aditif `database/migrations/2026_12_26_043038_create_tenant_audit_events_table.php` (dipreview via `--pretend` pada `ryupos`, **belum** dijalankan di `ryupos`):
- `tenant_id` FK `RESTRICT` → `tenants(id)`
- `actor_user_id` nullable FK `RESTRICT` → `users(id)` (`null` untuk system actor)
- `actor_membership_id` nullable composite FK `RESTRICT` → `tenant_memberships(tenant_id, id)`
- `event_name` (`varchar(100)`), `subject_type` (`varchar(100)`), `subject_id` (`unsignedBigInteger`), `description` nullable (`varchar(255)`)
- `before_values`, `after_values`, `metadata` (JSON nullable)
- `ip_address` nullable (`varchar(45)`), `user_agent` nullable (`varchar(255)`)
- `occurred_at`, `created_at` (`timestamp`, append-only, `$timestamps = false` pada model)
- Indexes: `(tenant_id, occurred_at)`, `(tenant_id, event_name, occurred_at)`, `(tenant_id, subject_type, subject_id)`

## 3. Event Catalog (Enum `TenantAuditEventName`)
Hanya event yang benar-benar memiliki jalur eksekusi saat ini:
- Onboarding: `tenant.onboarding.completed`, `tenant.owner.created`
- Activation: `tenant.activation.approved`
- Subscription: `tenant.subscription.trial_started`, `tenant.subscription.payment_verified`
- Invitation: `tenant.invitation.created`, `tenant.invitation.resent`, `tenant.invitation.accepted`, `tenant.invitation.revoked`
- Membership: `tenant.membership.created`
- Role Assignment: `tenant.role_assignment.created`, `tenant.branch_role_assignment.created`

## 4. Service (`TenantAuditLogger`) & Security
- Satu jalur penulisan konsisten (`App\Core\Audit\TenantAuditLogger::record()`).
- Tidak bergantung pada HTTP request sehingga aman dipanggil dari background jobs.
- Memvalidasi `actor_membership_id` milik `tenant_id` yang sama (`InvalidArgumentException` jika lintas tenant).
- Redaksi otomatis terhadap key sensitif (`token`, `password`, `secret`, `api_key`, `apikey`, `authorization`, `cookie`, `session`, `credential`) serta batas ukuran metadata 4096 byte.
- Guard `Schema::hasTable('tenant_audit_events')` menjaga kompatibilitas lokal `ryupos` sementara migrasi menunggu persetujuan owner.
- Ditulis di dalam transaksi bisnis yang sama agar rollback bisnis tidak meninggalkan audit sukses palsu.

## 5. Integrasi Action
- `OnboardTenantWorkspace`
- `StartSubscriptionTrial`
- `RecordVerifiedPayment` (system actor: `actor_user_id = null`, `actor_membership_id = null`)
- `CreateTenantInvitation`
- `ResendTenantInvitation`
- `RevokeTenantInvitation`
- `AcceptTenantInvitation`

## 6. Hasil Pengujian
- `tests/Feature/TenantAuditPersistenceTest.php` (3 test): onboarding + trial + verified payment (system actor), full invitation lifecycle (tanpa kebocoran token/hash + isolasi tenant + tolak actor membership lintas tenant), secret redaction + rollback transaksi.
- Hasil batch 11 suite di `ryupos_test`: **68/68 PASS** setelah penyesuaian ekspektasi nav di `NavigationStabilizationTest` & `TenantInvitationUiTest`.
- `vendor/bin/pint --dirty --format agent`: **PASS**.
- `vendor/bin/phpstan analyse app/Core/Audit app/Models/Core/Audit/Models/TenantAuditEvent.php --no-progress`: **PASS (0 errors)**.

## 7. Status Migrasi & Sisa Pekerjaan
- `ryupos_test`: `2026_12_26_043038_create_tenant_audit_events_table` **Applied & tested**.
- `ryupos` (local): **Pending** (preview `--pretend` berhasil; menunggu persetujuan owner bersama `2026_12_26_035557_create_tenant_invitations_table`).
- Deferred: mutasi membership suspend/remove/reactivate & role removal (belum ada workflow-nya), UI audit viewer.

