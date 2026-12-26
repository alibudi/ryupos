# RyuPOS — FND-03B.3 Invitation Management & Acceptance UI Report

Tanggal: `2026-12-26`  
Branch: `main`  
Test DB: `ryupos_test` (MariaDB 10.11.13)

## 1. File yang Dibuat & Diubah

**Dibuat:**
- `resources/js/pages/invitations/Index.vue` — halaman manajemen undangan tenant (daftar paginated, filter status, pencarian email, form buat undangan dengan selector cabang dinamis untuk role branch-scoped, dialog konfirmasi kirim ulang & batalkan, state kosong/loading, tanpa menampilkan raw token atau hash).
- `resources/js/pages/invitations/Accept.vue` — halaman penerimaan undangan dengan `AuthLayout` yang menangani seluruh status: `valid`, `unauthenticated`, `unverified`, `email_mismatch`, `expired`, `revoked`, `accepted`, `invalid`, `tenant_inactive`, `role_or_branch_invalid`.
- `tests/Feature/TenantInvitationUiTest.php` — 4 test feature komprehensif untuk UI Inertia, visibility sidebar, filter, CRUD via Inertia, state acceptance page, dan pencegahan kebocoran token.
- `docs/progress/FND-03B.3_INVITATION_UI_REPORT.md` — laporan ini.

**Diubah:**
- `app/Http/Controllers/TenantInvitationController.php` — dukungan dual response (JSON API tetap dipertahankan; Inertia/browser visits merender halaman Vue & redirect dengan flash message), filter `status`/`search`, `invited_by`, serta `showAccept()` yang memvalidasi token tanpa mengubah security rules FND-03B.2 dan menyimpan `url.intended` untuk alur login/verifikasi.
- `routes/web.php` — memindahkan `GET invitations/accept` (`invitations.accept.show`, `throttle:30,1`) ke luar middleware `auth`/`verified` agar guest dan user belum terverifikasi dapat diarahkan melalui alur auth existing tanpa kehilangan token.
- `app/Http/Middleware/HandleInertiaRequests.php` — menambahkan menu `Undangan tim` (`iconKey: 'invitations'`) hanya untuk user dengan permission `tenant.invitations.manage` pada tenant **aktif** (tidak muncul pada pending onboarding).
- `resources/js/components/AppSidebar.vue` — menambahkan mapping ikon `invitations: Users`.
- `docs/progress/DEVELOPMENT_STATUS.md` dan `docs/progress/KNOWN_ISSUES.md`.

## 2. Kontrak Route & Frontend-Backend

| Route | Method | Middleware | Inertia / Response |
|---|---|---|---|
| `tenant.invitations.index` | `GET /app/{tenant}/invitations` | `auth`, `verified`, `ResolveTenantContext` | `invitations/Index` (props: `tenant`, `invitations`, `filters`, `roles`, `branches`) atau JSON API |
| `tenant.invitations.store` | `POST /app/{tenant}/invitations` | `auth`, `verified`, `ResolveTenantContext`, `throttle:20,1` | Redirect back + flash `success` atau JSON `201` |
| `tenant.invitations.resend` | `POST /app/{tenant}/invitations/{invitation}/resend` | `auth`, `verified`, `ResolveTenantContext`, `throttle:20,1` | Redirect back + flash `success` atau JSON `200` |
| `tenant.invitations.revoke` | `POST /app/{tenant}/invitations/{invitation}/revoke` | `auth`, `verified`, `ResolveTenantContext`, `throttle:20,1` | Redirect back + flash `success` atau JSON `200` |
| `invitations.accept.show` | `GET /invitations/accept?token=...` | `throttle:30,1` | `invitations/Accept` (props: `state`, `token` hanya saat `valid`, `invitation` ringkasan aman) |
| `invitations.accept` | `POST /invitations/accept` | `auth`, `verified`, `throttle:20,1` | Redirect ke dashboard tenant/cabang atau JSON `200` |

## 3. Authorization & Keamanan

- Menu sidebar `Undangan tim` hanya tampil jika `$context->allowsPermission('tenant.invitations.manage')` dan tenant bukan dalam mode `pendingOnboarding`.
- Backend tetap menjadi satu-satunya otoritas (`TenantInvitationPolicy`, `StoreTenantInvitationRequest`, `CreateTenantInvitation`, `AcceptTenantInvitation`).
- Tidak ada hardcoded role check.
- Role sistem terproteksi (`owner`, scope `tenant`, `is_system = true`) dikecualikan dari dropdown pembuatan undangan **dan** tetap ditolak di backend.
- `raw_token` dan `token_hash` tidak pernah muncul pada daftar undangan, dan `token` pada halaman `Accept.vue` dikosongkan (`''`) kecuali saat `state === 'valid'`.
- `url.intended` diset di server untuk state `unauthenticated` dan `unverified` agar token tetap terjaga setelah login/verifikasi email.

## 4. Hasil Pengujian & Verifikasi

| Pemeriksaan | Environment | Hasil |
|---|---|---|
| `php artisan test --compact` (`TenantInvitationUiTest`, `TenantInvitationLifecycleTest`, `TenantInvitationConcurrencyTest`, `TenantOnboardingTest`, `TenantActivationHandshakeTest`, `CashierPosAccessTest`, `PointOfSalesCheckoutTest`, `DemoEnvironmentSeederTest`) | `ryupos_test` (MariaDB 10.11.13) | **PASS — 55/55 (628 assertions, 38.1s)** |
| `vendor/bin/pint --dirty --format agent` | local | **PASS** |
| `vendor/bin/phpstan analyse app/Http/Controllers/TenantInvitationController.php --no-progress` | local | **PASS (0 errors)** |
| `npm run types:check` | local | **PASS (0 errors)** |
| `npm run build` | local | **PASS (6.60s; chunks `Accept-DHjWEtTt.js`, `Index-ixNwGHvO.js`)** |
| Browser smoke test interaktif | local | **UNVERIFIED** (belum dijalankan di Chromium interaktif; migrasi `tenant_invitations` masih `Pending` di `ryupos`) |

## 5. Status Migrasi Database

- `ryupos_test`: migrasi `2026_12_26_035557_create_tenant_invitations_table` **Applied & tested**.
- `ryupos` (local): **Pending** (tidak dijalankan sesuai aturan keselamatan; menunggu persetujuan eksplisit pemilik project).

## 6. Sisa Pekerjaan & Blocker

1. Persetujuan owner untuk menjalankan `php artisan migrate` pada local `ryupos` (`2026_12_26_035557_create_tenant_invitations_table`).
2. Smoke test browser interaktif manual untuk halaman Undangan tim & penerimaan undangan (serta `PLAN-028` cashier POS).
3. **FND-05A** — persistensi audit tenant-scoped untuk event invitation, onboarding, activation, dan mutasi membership/role.

