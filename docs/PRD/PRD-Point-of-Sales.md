# PRD — Point of Sales (POS) & SaaS Foundation

**Versi:** 1.1 | **Status:** Draft MVP | **Pasar awal:** Indonesia

## 1. Tujuan Produk

Membangun aplikasi kasir berbasis web untuk toko dan UMKM yang terintegrasi dengan Inventory Management. Pelanggan dapat mendaftar, memilih paket, membayar langganan, dan menjalankan operasional tanpa instalasi server.

### Ruang lingkup MVP
- Landing page, registrasi dan workspace perusahaan.
- Super Admin, pengaturan paket, harga, pembayaran dan langganan.
- POS, shift kasir, penjualan, retur, dan laporan.
- Integrasi dengan Inventory Management (lihat dokumen PRD Inventory Management).

Di luar MVP: Procurement, E-Auction, akuntansi lengkap, loyalty, POS offline dan aplikasi native.

## 2. Pengguna dan Hak Akses

| Peran | Hak akses |
|---|---|
| Super Admin Platform | Mengelola pelanggan, modul, paket, harga, landing page dan billing |
| Owner Perusahaan | Mengelola workspace, langganan, outlet, pengguna, POS dan laporan |
| Manager Outlet | Mengelola operasional outlet, shift, retur dan laporan |
| Kasir | Membuka shift, menjual produk dan mencetak struk pada outlet yang ditugaskan |
| Inventory Staff | Mengelola stok sesuai izin dari modul Inventory |

Gunakan role-based access control (RBAC); akses outlet, tenant dan fitur diperiksa di server. Super Admin tidak otomatis dapat membaca transaksi pelanggan; akses bantuan khusus memerlukan otorisasi dan audit.

## 3. Alur Pelanggan SaaS

1. Pengunjung membuka landing page dan melihat paket aktif.
2. Pengunjung memilih paket, membuat akun, memverifikasi email, dan mengisi profil usaha.
3. Sistem membuat tenant (workspace perusahaan) dengan status pending.
4. Owner menyelesaikan pembayaran atau memulai trial jika tersedia.
5. Sistem memverifikasi pembayaran, mengaktifkan subscription dan modul sesuai paket.
6. Owner membuat outlet, gudang, produk, stok awal, dan akun kasir.
7. Kasir membuka shift dan mulai bertransaksi.
8. Owner mendapat pengingat perpanjangan dan dapat mengubah paket.

Tenant adalah satu perusahaan; setiap tenant dapat memiliki beberapa outlet, gudang dan pengguna sesuai paket.

## 4. Landing Page & Super Admin

### 4.1 Halaman publik

| ID | Kebutuhan MVP |
|---|---|
| LAND-01 | Homepage berisi manfaat produk, modul, pricing, FAQ, CTA daftar dan login. |
| LAND-02 | Pricing menampilkan paket yang dipublikasikan, harga bulanan/tahunan, batas penggunaan dan fitur. |
| LAND-03 | CTA pada kartu paket membuka registrasi/checkout dengan paket yang dipilih. |
| LAND-04 | Halaman responsif; harga dan konten paket berasal dari konfigurasi admin, bukan hardcode. |

### 4.2 Super Admin

| ID | Kebutuhan MVP |
|---|---|
| ADM-01 | Dashboard jumlah tenant, trial, subscription aktif, jatuh tempo, expired dan MRR (pendapatan langganan bulanan ekuivalen). |
| ADM-02 | Kelola tenant, status, owner, dan histori subscription. |
| ADM-03 | CRUD katalog modul: POS, Inventory; dapat ditambah modul baru kelak. |
| ADM-04 | CRUD paket: nama, slug, deskripsi, harga bulanan/tahunan, mata uang IDR, daftar fitur, modul, limit outlet/pengguna/gudang, trial, status. |
| ADM-05 | Kelola tampilan pricing: visibilitas paket, urutan, paket unggulan, teks CTA, deskripsi fitur dan label periode. |
| ADM-06 | Preview pricing, simpan draft, publish, unpublish, dan arsipkan paket. |
| ADM-07 | Kelola invoice, pembayaran sukses/gagal, perpanjangan dan penyesuaian manual dengan alasan serta audit. |
| ADM-08 | Kelola konten landing page: judul, deskripsi, CTA, FAQ dan informasi kontak. |
| ADM-09 | Catat siapa, kapan, dan nilai sebelum/sesudah untuk perubahan paket, harga, billing dan akses. |

### 4.3 Contoh paket awal (hipotesis harga, dapat diubah admin)

| Paket | Bulanan | Modul | Outlet | Pengguna | Gudang |
|---|---:|---|---:|---:|---:|
| Starter | Rp100.000 | POS + Inventory dasar | 1 | 3 | 1 |
| Business | Rp249.000 | POS + Inventory lengkap | 3 | 10 | 3 |

Starter mencakup penjualan, shift, retur, produk, saldo, kartu stok, penyesuaian, opname dan laporan dasar. Business menambah transfer antargudang dan laporan multi-outlet. Harga tahunan dan trial opsional, dikonfigurasi admin. POS selalu memerlukan Inventory dasar; admin tidak boleh menerbitkan paket yang melanggar dependensi tersebut. Modul Procurement/E-Auction dapat ditambahkan nanti tanpa mengubah konsep subscription.

### 4.4 Subscription & Billing

| ID | Kebutuhan MVP |
|---|---|
| SUB-01 | Checkout membuat invoice dengan snapshot paket, periode, harga, fitur dan limit. |
| SUB-02 | Integrasi satu payment gateway berizin; sediakan metode pembayaran langganan yang didukung provider, termasuk QRIS/VA bila tersedia. |
| SUB-03 | Validasi webhook resmi, signature, nominal, currency, invoice ID dan event duplikat sebelum aktivasi. Callback browser bukan bukti pembayaran. |
| SUB-04 | Status subscription: pending, trialing, active, past_due, expired, cancelled. Trial/active memiliki tanggal akhir periode. |
| SUB-05 | Pengingat sebelum jatuh tempo; pelanggan dapat memperpanjang melalui invoice baru. MVP tidak mengasumsikan auto-debit tersedia. |
| SUB-06 | Upgrade/downgrade dijadwalkan berlaku pada periode berikutnya; tampilkan perubahan harga dan fitur sebelum konfirmasi. |
| SUB-07 | Grace period dapat dikonfigurasi; ketika past_due selama grace period akses operasional tetap aktif. Sesudah expired, blokir transaksi baru, namun izinkan owner membaca/mengunduh data, membayar ulang, dan menyelesaikan shift atau transfer yang sudah terbuka melalui aksi penutupan terbatas, berotorisasi dan diaudit. |
| SUB-08 | Pembatalan menghentikan renewal pada akhir periode yang dibayar; tidak menghapus data. |
| SUB-09 | Pemeriksaan entitlement (modul, fitur, limit) di backend; jangan sekadar menyembunyikan menu. |
| SUB-10 | Perubahan harga/paket yang dipublikasikan berlaku bagi checkout baru. Subscription aktif tetap memakai snapshot sampai akhir periode; renewal menggunakan versi yang disepakati pelanggan dan ditampilkan sebelum bayar. |
| SUB-11 | Jika downgrade melampaui limit, owner harus memilih outlet/gudang/pengguna yang tetap aktif sebelum perubahan berlaku; jangan hapus data historis. Jika belum selesai saat periode baru dimulai, batasi operasi baru sampai terselesaikan. Penutupan shift dan transfer yang sudah dispatch boleh dilakukan melalui aksi terbatas berotorisasi agar tidak meninggalkan saldo in-transit. |

Pembayaran subscription ERP terpisah dari pembayaran pelanggan toko pada POS.

## 5. Functional Requirements — POS

| ID | Prioritas | Kebutuhan |
|---|---|---|
| POS-01 | Must | Pilih register/outlet dan buka shift dengan saldo kas awal. |
| POS-02 | Must | Cari produk berdasarkan nama, SKU, barcode; tampilkan harga dan stok gudang outlet. |
| POS-03 | Must | Tambah/hapus item, ubah jumlah, hitung subtotal, diskon dan pajak. |
| POS-04 | Must | Checkout tunai, QRIS/debit/transfer dengan pencatatan pembayaran manual pada MVP; tunai menghitung kembalian. |
| POS-05 | Must | Simpan transaksi, pembayaran dan movement stok secara atomik; tolak stok tidak cukup jika negative stock dinonaktifkan. |
| POS-06 | Must | Buat nomor struk unik per tenant, cetak struk (browser/thermal printer yang kompatibel), cetak ulang. |
| POS-07 | Must | Histori dan detail transaksi; filter tanggal, outlet dan kasir. |
| POS-08 | Must | Retur penuh/sebagian dan refund dengan izin Manager/Owner, alasan dan referensi transaksi awal; barang layak jual kembali ke stok. |
| POS-09 | Must | Cash in/out dengan alasan, tutup shift dan rekonsiliasi kas aktual vs kas sistem. |
| POS-10 | Must | Laporan omzet, diskon, pajak, retur, net sales, produk terjual, metode pembayaran dan shift; ekspor CSV. |
| POS-11 | Should | Customer master sederhana dan riwayat transaksi. |
| POS-12 | Should | Split payment dan integrasi pembayaran POS otomatis (fase lanjutan). |

## 6. Aturan Bisnis

- Harga, diskon, pajak dan total divalidasi di server; nilai historis disimpan pada sale item.
- Hanya satu shift aktif per register; kasir tidak dapat jual di luar shift aktif.
- Transaksi selesai tidak boleh dihapus/diedit; koreksi melalui retur atau reversal berotorisasi.
- Kuantitas retur kumulatif tidak dapat melebihi kuantitas yang terjual; refund tidak boleh melebihi nilai yang dapat dikembalikan.
- Retur barang rusak masuk lokasi/status non-sellable atau tidak menambah stok jual sesuai keputusan penerimaan.
- Negative stock default nonaktif; POS memakai gudang yang terhubung dengan outlet.
- Checkout memiliki idempotency key; transaksi duplikat tidak boleh terjadi.
- Net sales = penjualan setelah diskon dikurangi nilai retur, sebelum pajak; tampilkan pajak terpisah.
- Pembayaran non-tunai manual harus dikonfirmasi kasir setelah bukti penerimaan diverifikasi; sistem tidak mengklaim konfirmasi otomatis.

## 7. Halaman dan Data Utama

**Publik:** Home, Pricing, Register, Login, Checkout.

**Platform Admin:** Dashboard, Tenants, Modules, Plans & Pricing, Landing Page Settings, Subscriptions, Invoices, Audit Log.

**Workspace:** Dashboard, POS Terminal, Shifts, Sales, Returns, Reports, Products, Inventory, Outlets, Users, Subscription, Settings.

**Entitas data konseptual:**
- users, tenants, tenant_memberships, roles, permissions, outlets, warehouses.
- modules, plans, plan_versions, plan_entitlements, landing_page_settings.
- subscriptions, invoices, subscription_payments, payment_webhook_events.
- pos_registers, pos_shifts, sales, sale_items, sale_payments, sale_returns, sale_return_items, cash_movements, audit_logs.
- products dan inventory_movements merujuk modul Inventory.

## 8. Non-Functional Requirements

- Rekomendasi arsitektur: web responsive, Laravel Starter Kit Vue + Inertia, Vue 3/TypeScript sesuai starter, Tailwind CSS, modular monolith, PostgreSQL, Redis/queue bila diperlukan.
- Multi-tenant: semua data bisnis memiliki tenant_id, akses server berdasarkan membership, pembatasan query/API/report/file/cache/job per tenant; uji kebocoran lintas tenant.
- HTTPS; password hashing; rate limit; MFA untuk Super Admin; audit log untuk aksi sensitif.
- Target awal: p95 request checkout ≤ 2 detik pada beban uji 20 kasir serentak, di luar layanan eksternal; dikonfirmasi lewat load test.
- Nilai uang memakai integer rupiah atau decimal presisi tetap; waktu disimpan UTC dan ditampilkan dengan timezone tenant.
- Backup harian, uji restore, monitoring error dan kegagalan webhook.
- Data tenant expired tetap dapat diekspor selama masa retensi yang dikomunikasikan dalam kebijakan produk.

## 9. Acceptance Criteria / Definition of Done

- Admin menerbitkan harga Rp100.000 menjadi Rp120.000; landing page berubah tanpa deploy, invoice lama tetap utuh.
- Paket tidak dipublikasikan tidak muncul di pricing dan tidak dapat dibeli oleh pelanggan baru.
- Tenant membeli paket; pembayaran valid mengaktifkan subscription dan modul tepat satu kali meski webhook berulang.
- User tenant A tidak dapat melihat transaksi atau stok tenant B, termasuk melalui URL/API dan export.
- Pengguna yang melewati limit paket tidak dapat membuat resource baru melalui UI maupun API.
- Kasir menjual dua unit produk dari stok 10; transaksi berhasil dan saldo menjadi 8; gagal checkout tidak mengubah stok.
- Retur satu unit layak jual mengembalikan saldo menjadi 9 dan mencatat refund.
- Kasir dapat mencetak struk, menutup shift, dan owner dapat melihat laporan.
- Subscription expired menolak transaksi baru tetapi owner dapat membaca/mengekspor data dan berlangganan kembali.
- Semua alur di atas lulus functional test dan integration test sebelum produksi.

## 10. Urutan Implementasi

1. Foundation: auth, tenant, RBAC, outlet/gudang, Super Admin.
2. Landing page, paket dan billing.
3. Master produk dan Inventory dasar (PRD terpisah).
4. POS, shift, pembayaran manual, struk, retur dan laporan.
5. Uji isolasi tenant, subscription, stok, concurrency, backup dan pilot.

## 11. Indikator Keberhasilan Pilot

Pantau konversi registrasi ke pelanggan berbayar, waktu menuju transaksi pertama, MRR, churn dan jumlah selisih stok. Target bisnis numerik ditetapkan setelah pilot; contoh harga bukan hasil validasi pasar.
