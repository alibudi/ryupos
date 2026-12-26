# RyuPOS — Demo Environment Report (`demo-store`)

Tanggal: `2026-12-26`  
Environment: `local` (`ryupos`, MariaDB 10.11.13, PHP 8.3.37, Laravel 13.49.0)

## 1. Tenant & Branch Demo yang Dibuat

| Entitas | Nilai |
|---|---|
| Tenant | `Demo Store Indonesia` (`slug: demo-store`, `status: active`) |
| Onboarding | Melalui `OnboardTenantWorkspace` resmi (`idempotency_key: demo-store-onboard-v1`) |
| Aktivasi Subscription | Melalui `StartSubscriptionTrial` resmi (`demo-store-trial`, status `trialing`, 30 hari hingga `2027-01-25`) |
| Branch | `Demo Store - Pusat` (`code: DEMO-001`, `slug: demo-store-pusat`, `status: active`) |
| Warehouse | `Gudang Pusat Demo Store` (`code: DEMO-WH-01`, default outlet warehouse) |
| POS Register | `Kasir Pusat 01` (`code: POS-01`, `status: active`) |

## 2. Daftar Akun & Role

| Role | Nama | Email | Verified | Platform Admin | Membership | Tenant Role | Branch Role (`DEMO-001`) |
|---|---|---|---|---|---|---|---|
| Platform Admin | Demo Platform Admin | `platform.admin@ryupos.test` | Ya | Ya | *(tidak ada)* | *(tidak ada)* | *(tidak ada)* |
| Tenant Owner | Demo Owner | `owner@demo-store.test` | Ya | Tidak | `active` | `owner` (12 perm) | `owner` (10 perm) |
| Tenant Admin | Demo Admin | `admin@demo-store.test` | Ya | Tidak | `active` | `demo-tenant-admin` (5 perm) | `demo-branch-admin` (1 perm) |
| Manager | Demo Manager | `manager@demo-store.test` | Ya | Tidak | `active` | `demo-manager` (11 perm) | `demo-branch-manager` (10 perm) |
| Cashier | Demo Cashier | `cashier@demo-store.test` | Ya | Tidak | `active` | *(tidak ada)* | `demo-branch-cashier` (5 perm) |
| Inventory Staff | Demo Inventory | `inventory@demo-store.test` | Ya | Tidak | `active` | `demo-inventory-staff` (5 perm) | `demo-branch-inventory-staff` (1 perm) |

> Password khusus lokal/development didokumentasikan di `docs/development/DEMO_ENVIRONMENT.md`.

## 3. Jumlah Data Operasional (`demo-store`)

| Data | Jumlah | Catatan |
|---|---|---|
| Kategori Produk | `5` | Minuman, Makanan, Snack, Kebutuhan Harian, Perlengkapan |
| Produk | `20` | SKU unik `DS-001`..`DS-020`, barcode unik `8991000000001`..`8991000000020`, campuran pajak 0% dan 11% |
| Supplier (via `stock_documents.source_name`) | `5` | `PT Sumber Minuman Nusantara`, `CV Pangan Sejahtera`, `PT Cemilan Jaya Abadi`, `CV Kebutuhan Kita`, `PT Perlengkapan Ritel Mandiri` |
| Customer | `0` | Tabel master `customers` (POS-11) belum ada pada skema MVP; tidak dibuat tabel baru |
| Gudang | `1` | `DEMO-WH-01` |
| Stock Documents | `9` | 1 Opening + 5 Receipt + 3 Issue (dari POS) |
| Inventory Balances | `20` | Melalui `PostStockDocument` resmi |
| Inventory Movements | `46` | Tercatat melalui ledger resmi |
| POS Register | `1` | `POS-01` |
| POS Shifts | `1` (`open: 0`) | Shift awal sudah ditutup agar kasir dapat membuka shift baru |
| POS Sales Historis | `3` | Melalui `CompleteSale` resmi (2 tunai, 1 `qris` dengan ref `DEMO-ONLY-QRIS-002`) |
| POS Sale Items | `6` | Snapshot harga & pajak lengkap |
| POS Payments | `3` | Tidak terhubung ke payment gateway eksternal |

Data tenant existing (`gotaro-demo`, `tenant_id: 1`) **tidak tersentuh** (`gotaro_demo_sales_untouched: 0`).

## 4. Seeder & File yang Dibuat / Dimodifikasi

- `database/seeders/DemoEnvironmentSeeder.php` (baru, guard environment `local`/`development`/`testing`)
- `tests/Feature/DemoEnvironmentSeederTest.php` (baru, 2 test / 26 assertions)
- `app/Core/Tenancy/Actions/OnboardTenantWorkspace.php` (membuat `tenant.invitations.manage` opsional agar onboarding kompatibel sebelum migrasi FND-03B diterapkan ke `ryupos`)
- `docs/development/DEMO_ENVIRONMENT.md` (baru)
- `docs/progress/DEMO_ENVIRONMENT_REPORT.md` (baru)

## 5. Perintah Menjalankan Seeder

```bash
php artisan db:seed --class=DemoEnvironmentSeeder
```

## 6. Bukti Idempotency

Dijalankan 2x berturut-turut pada local `ryupos`:
- Run 1: `507 ms DONE`
- Run 2: `224 ms DONE`
- Jumlah record tetap sama (5 kategori, 20 produk, 1 register, 1 shift, 3 sales, 6 sale items, 3 payments).

Diuji ulang pada `ryupos_test` via `DemoEnvironmentSeederTest` (2x seed dalam satu test): **PASS (2/2, 26 assertions)**.

## 7. Hasil Pengujian HTTP/Inertia per Akun (Local `ryupos`)

| Akun | URI | Status | Sidebar / Hasil |
|---|---|---|---|
| `platform.admin@ryupos.test` | `/platform` | `200` | `Platform Admin` (6 menu) |
| `platform.admin@ryupos.test` | `/app/demo-store/branches/demo-store-pusat/dashboard` | `404` | Ditolak (bukan member tenant) |
| `owner@demo-store.test` | `/app/demo-store/branches/demo-store-pusat/dashboard` | `200` | `Outlet` (11 menu lengkap) |
| `owner@demo-store.test` | `/platform` | `403` | Ditolak |
| `admin@demo-store.test` | `/app/demo-store/branches/demo-store-pusat/dashboard` | `200` | `Outlet` (5 menu: Ringkasan, Inventory, Laporan, Multi-outlet, Billing) |
| `manager@demo-store.test` | `/app/demo-store/branches/demo-store-pusat/dashboard` | `200` | `Outlet` (10 menu: Inventory + Kontrol + Transfer + POS + Laporan; tanpa Billing) |
| `cashier@demo-store.test` | `/app/demo-store/branches/demo-store-pusat/dashboard` | `200` | `Outlet` (`Ringkasan outlet`, `Kasir`, `Riwayat transaksi`, `Shift kasir`) |
| `cashier@demo-store.test` | `/app/demo-store/branches/demo-store-pusat/pos` | `200` | Terminal POS tampil |
| `cashier@demo-store.test` | `/app/demo-store/billing` | `403` | Ditolak |
| `cashier@demo-store.test` | `/app/demo-store/branches/demo-store-pusat/inventory` | `403` | Ditolak |
| `inventory@demo-store.test` | `/app/demo-store/branches/demo-store-pusat/dashboard` | `200` | `Outlet` (`Ringkasan outlet`, `Inventory`, `Kontrol stok`, `Laporan inventory`) |
| `inventory@demo-store.test` | `/app/demo-store/branches/demo-store-pusat/pos` | `403` | Ditolak |

## 8. Pengujian Production Guard

`DemoEnvironmentSeederTest` memverifikasi `DemoEnvironmentSeeder::run()` melempar `RuntimeException` saat environment adalah `production`.

## 9. Status Browser Smoke Test

- **Verifikasi HTTP/Inertia real in-process (`ryupos`):** **PASS** untuk ke-6 akun demo.
- **Interactive Chromium login & checkout manual:** **UNVERIFIED** (belum dijalankan di browser interaktif oleh automation).

## 10. Kendala & Pekerjaan Belum Selesai

- Tabel master `customers` (POS-11) dan `suppliers` belum ada di skema MVP sehingga customer demo belum dapat diseed tanpa menambah tabel baru (sesuai aturan tidak membuat tabel hanya untuk dummy data).
- Kolom `business_type`, `timezone`, dan `currency` belum ada di tabel `tenants`/`branches`.
- Migrasi FND-03B (`2026_12_26_035557_create_tenant_invitations_table`) masih **Pending** di local `ryupos` menunggu persetujuan owner.
- Smoke test browser interaktif manual dapat langsung dilakukan developer menggunakan panduan di `docs/development/DEMO_ENVIRONMENT.md`.

