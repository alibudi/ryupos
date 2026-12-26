# RyuPOS — UI/UX & Sidebar Stabilization Report

Tanggal: `2026-12-26`  
Branch: `main`  
Environment verifikasi: local `ryupos` (in-process Inertia HTTP sebagai `owner@demo-store.test`) & `ryupos_test`

## 1. Root Cause Analysis

| Issue | Gejala | Root Cause Terverifikasi | Perbaikan |
|---|---|---|---|
| **UI-01** | Sidebar hilang pada halaman Inventory (`/inventory`) | `InventoryController::index()` mengirim page prop bernama `navigation` (`{controls, reports, transfers, multiOutletDashboard}`), **menimpa shared Inertia prop `navigation`** (`{contextLabel, contextName, groups}`) yang dibaca `AppSidebar.vue`. | Rename prop lokal menjadi `inventoryNavigation` di `InventoryController.php` dan `resources/js/pages/inventory/Index.vue`. |
| **UI-02** | Halaman Kontrol Stok (`/inventory/controls`) error HTTP 500 sebagai Owner | `InventoryControlController::index()` memanggil `$documents->with([...])` pada `Eloquent\Collection` setelah `->get()`, memicu `BadMethodCallException: Method Illuminate\Database\Eloquent\Collection::with does not exist`. | Pindahkan `->with(['warehouse:id,name', 'creator:id,name', 'items.product:id,name,sku'])` ke query builder **sebelum** `->get()`. |
| **UI-03** | Sidebar hanya menampilkan 2 menu di Ringkasan Multi Outlet & Langganan & Billing | Route tenant-level tidak membawa segmen `{branch}`, sehingga `$context->branch()` adalah `null` dan `HandleInertiaRequests` menyembunyikan seluruh navigasi outlet. | Tambahkan helper `tenantOutletGroup()` pada `HandleInertiaRequests.php` yang menampilkan grup `Outlet` berisi cabang aktif yang diizinkan (`dashboard.read`) berdampingan dengan grup `Workspace`. |

## 2. Layout Architecture
- Tidak dibuat layout baru; seluruh halaman tenant tetap memakai `AppLayout` (via `resources/js/app.ts`) dan `AppSidebar.vue`.
- Shared prop `navigation` sekarang selalu utuh di seluruh halaman tenant-level maupun branch-level.

## 3. Verifikasi HTTP/Inertia Aktual (`owner@demo-store.test` di `ryupos`)

| Halaman | Status Sebelum | Status Sesudah | Grup Sidebar Sesudah |
|---|---|---|---|
| `/app/demo-store/branches/demo-store-pusat/dashboard` | `200` | `200` | `Outlet` (11 item) |
| `/app/demo-store/branches/demo-store-pusat/inventory` | `200` (nav `[]`!) | `200` | `Outlet` (11 item; `inventoryNavigation` terpisah) |
| `/app/demo-store/branches/demo-store-pusat/inventory/controls` | **`500`** | **`200`** | `Outlet` (11 item) |
| `/app/demo-store/inventory/dashboard` | `200` (hanya 2 item) | `200` | `Outlet` (`Demo Store - Pusat`) + `Workspace` (2 item) |
| `/app/demo-store/billing` | `200` (hanya 2 item) | `200` | `Outlet` (`Demo Store - Pusat`) + `Workspace` (2 item) |

## 4. Navigation Permission Matrix (Demo Store)

| Modul | Tenant Owner | Tenant Admin | Manager | Cashier | Inventory Staff |
|---|---|---|---|---|---|
| Ringkasan outlet (`dashboard.read`) | Ya | Ya | Ya | Ya | Ya |
| Kasir / Riwayat / Shift (`pos.read`+) | Ya | Tidak | Ya | Ya | Tidak |
| Laporan POS (`pos.reports.read`) | Ya | Tidak | Ya | Tidak | Tidak |
| Inventory (`inventory.read`) | Ya | Ya | Ya | Tidak | Ya |
| Kontrol stok (`inventory.adjustments.*` / `opnames.*`) | Ya | Tidak | Ya | Tidak | Ya (submit) |
| Transfer stok (`inventory.transfers.manage`) | Ya | Tidak | Ya | Tidak | Tidak |
| Ringkasan multi-outlet (`inventory.dashboard.multi_outlet`) | Ya | Ya | Ya | Tidak | Tidak |
| Langganan & billing (`subscription.billing.manage`) | Ya | Ya | Tidak | Tidak | Tidak |
| Undangan tim (`tenant.invitations.manage`) | Ya (setelah migrasi FND-03B) | Tidak | Tidak | Tidak | Tidak |

## 5. File yang Dibuat & Diubah
- `app/Http/Controllers/Modules/Inventory/InventoryController.php`
- `resources/js/pages/inventory/Index.vue`
- `app/Http/Controllers/Modules/Inventory/InventoryControlController.php`
- `app/Http/Middleware/HandleInertiaRequests.php`
- `tests/Feature/NavigationStabilizationTest.php` (baru)
- `docs/progress/UI_UX_NAVIGATION_STABILIZATION_REPORT.md` (baru)

## 6. Automated Test & Build Results
- `NavigationStabilizationTest`, `TenantInvitationUiTest`, `TenantAuditPersistenceTest`: **PASS — 8/8 (217 assertions, 6.1s)** di `ryupos_test`.
- `npm run types:check`: **PASS (0 errors)**.
- `npm run build`: **PASS (2.78s)**.
- `vendor/bin/pint --dirty --format agent`: **PASS**.
- Temuan pre-existing PHPStan (di luar scope perbaikan sidebar): `InventoryController.php:138` (`posted_at` perlu dipastikan cast datetime) dan tipe return `findOrFail` di `InventoryControlController.php`.
- Browser smoke interaktif manual di Chromium: **UNVERIFIED**.

