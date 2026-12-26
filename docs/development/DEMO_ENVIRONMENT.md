# RyuPOS — Demo Environment Guide (Local / Development Only)

> **Peringatan:** Data dan kredensial ini **hanya** untuk environment `local` / `development` / `testing`. Jangan pernah menggunakan akun atau password ini di `production`, staging publik, atau akun nyata. `DemoEnvironmentSeeder` menolak berjalan pada environment `production`.

## 1. Tenant & Branch Demo

| Field | Value |
|---|---|
| Tenant Name | `Demo Store Indonesia` |
| Tenant Slug | `demo-store` |
| Tenant Status | `active` (diaktifkan melalui onboarding + trial resmi) |
| Subscription | `trialing` (plan `demo-store-trial`, 30 hari, `IDR`) |
| Entitlements | `inventory.basic`, `inventory.transfers`, `inventory.multi_outlet_dashboard`, `point_of_sales.checkout` |
| Branch Name | `Demo Store - Pusat` |
| Branch Code | `DEMO-001` |
| Branch Slug | `demo-store-pusat` |
| Warehouse | `Gudang Pusat Demo Store` (`DEMO-WH-01`) |
| POS Register | `Kasir Pusat 01` (`POS-01`) |

> Catatan skema: kolom `business_type`, `timezone`, dan `currency` belum ada pada tabel `tenants`/`branches` di MVP saat ini (mata uang `IDR` disimpan di `subscriptions.currency`).

## 2. Akun Demo & Role

Semua akun demo menggunakan password yang sama (khusus lokal):

```text
DemoRyuPOS@2026
```

| Role | Nama | Email | Platform Admin | Tenant Role | Branch Role (`DEMO-001`) | Halaman Masuk Utama |
|---|---|---|---|---|---|---|
| Platform Admin | Demo Platform Admin | `platform.admin@ryupos.test` | Ya | *(tidak ada)* | *(tidak ada)* | `/platform` |
| Tenant Owner | Demo Owner | `owner@demo-store.test` | Tidak | `owner` (12 perm) | `owner` (10 perm) | `/app/demo-store/branches/demo-store-pusat/dashboard` |
| Tenant Admin | Demo Admin | `admin@demo-store.test` | Tidak | `demo-tenant-admin` (5 perm) | `demo-branch-admin` (`dashboard.read`) | `/app/demo-store/branches/demo-store-pusat/dashboard` |
| Manager | Demo Manager | `manager@demo-store.test` | Tidak | `demo-manager` (11 perm) | `demo-branch-manager` (10 perm) | `/app/demo-store/branches/demo-store-pusat/dashboard` |
| Cashier | Demo Cashier | `cashier@demo-store.test` | Tidak | *(tidak ada)* | `demo-branch-cashier` (5 perm) | `/app/demo-store/branches/demo-store-pusat/dashboard` |
| Inventory Staff | Demo Inventory | `inventory@demo-store.test` | Tidak | `demo-inventory-staff` (5 perm) | `demo-branch-inventory-staff` (`dashboard.read`) | `/app/demo-store/branches/demo-store-pusat/dashboard` |

### Ringkasan Permission Utama per Akun

- **Platform Admin**: akses `/platform` saja; tidak memiliki membership di `demo-store`.
- **Owner**: seluruh permission tenant (termasuk `subscription.billing.manage`, `inventory.*`) dan seluruh permission branch (`dashboard.read`, `pos.*`).
- **Tenant Admin**: `subscription.billing.manage`, `inventory.read`, `inventory.products.manage`, `inventory.warehouses.manage`, `inventory.dashboard.multi_outlet`, `dashboard.read`.
- **Manager**: seluruh `inventory.*` dan seluruh `pos.*` + `dashboard.read` (tanpa billing).
- **Cashier**: `dashboard.read`, `pos.read`, `pos.shifts.open`, `pos.shifts.close`, `pos.checkout` (tanpa billing, inventory, diskon, retur, laporan).
- **Inventory Staff**: `dashboard.read`, `inventory.read`, `inventory.products.manage`, `inventory.stocks.post`, `inventory.adjustments.submit`, `inventory.opnames.submit` (tanpa POS dan tanpa approval).

## 3. Cara Menjalankan Seeder (Idempotent)

```bash
php artisan db:seed --class=DemoEnvironmentSeeder
```

Seeder ini aman dijalankan berulang kali:

- Menggunakan `firstOrCreate` dan `idempotency_key` pada onboarding, stok dokumen, dan transaksi POS.
- Tidak mengubah atau menghapus tenant existing (mis. `gotaro-demo`).
- Tidak menggunakan `migrate:fresh`, `db:wipe`, atau `truncate`.
- Ditolak otomatis di environment `production`.

## 4. Memeriksa Data Demo

```bash
php artisan tinker --execute '
$t = App\Models\Core\Tenancy\Models\Tenant::where("slug", "demo-store")->first();
echo json_encode([
  "tenant" => $t?->status,
  "products" => DB::table("products")->where("tenant_id", $t->id)->count(),
  "categories" => DB::table("product_categories")->where("tenant_id", $t->id)->count(),
  "sales" => DB::table("pos_sales")->where("tenant_id", $t->id)->count(),
  "open_shifts" => DB::table("pos_shifts")->where("tenant_id", $t->id)->where("status", "open")->count(),
]);
'
```

## 5. Alur Pengujian POS (Cashier)

1. Login sebagai `cashier@demo-store.test` / `DemoRyuPOS@2026`.
2. Klik workspace **Demo Store Indonesia · Demo Store - Pusat**.
3. Pastikan sidebar menampilkan: `Ringkasan outlet`, `Kasir`, `Riwayat transaksi`, `Shift kasir` (tanpa `Langganan & billing` dan tanpa `Inventory`).
4. Buka menu **Kasir** (`/app/demo-store/branches/demo-store-pusat/pos`).
5. Shift historis sudah dalam status **closed**, sehingga kasir dapat membuka shift baru pada register `Kasir Pusat 01` (`POS-01`).
6. Cari produk (mis. `Air Mineral`, `DS-001`, atau barcode `8991000000001`), tambahkan ke keranjang, dan lakukan checkout tunai lokal.
7. Buka **Riwayat transaksi** untuk melihat 3 transaksi historis demo ditambah transaksi baru.

## 6. Batasan Data Demo

- **Customer & Supplier**: tabel master `customers` (POS-11) dan `suppliers` belum ada di skema MVP saat ini. Nama 5 supplier fiktif dicatat pada dokumen penerimaan stok (`stock_documents.source_name`).
- **Transaksi historis**: hanya untuk pengujian lokal, menggunakan referensi `DEMO-ONLY-QRIS-002` untuk non-tunai dan tidak terhubung ke gateway pembayaran eksternal.
- **Email/Notifikasi**: tidak ada email eksternal yang dikirim oleh seeder ini.

