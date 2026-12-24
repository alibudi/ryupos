# PRD — Inventory Management

**Versi:** 1.1 | **Status:** Draft MVP | **Produk:** ERP SaaS

## 1. Tujuan

Menyediakan pengelolaan persediaan yang akurat untuk toko, retail dan UMKM. Inventory menjadi sumber kebenaran stok bagi POS dan disiapkan untuk integrasi Procurement di masa depan.

**Dependensi:** tenant, role/permission, outlet, gudang, subscription dan entitlement menggunakan fondasi bersama yang didefinisikan dalam PRD Point of Sales & SaaS Foundation. Tidak ada akun, billing, atau salinan master produk terpisah untuk Inventory.

## 2. Scope MVP

- Master produk, kategori, SKU, barcode, satuan, harga.
- Gudang, stok awal, barang masuk/keluar, saldo dan kartu stok.
- Adjustment, stock opname, low-stock alert.
- Transfer antargudang (paket Business), laporan, impor/ekspor.
- Integrasi otomatis POS: penjualan dan retur.

Di luar MVP: batch/lot, expiry, serial number, multi-UOM conversion, forecasting, purchase order, WMS kompleks, dan penilaian persediaan akuntansi penuh.

## 3. Pengguna

| Peran | Akses |
|---|---|
| Owner | Semua persediaan tenant, konfigurasi dan laporan |
| Manager Outlet | Gudang yang diizinkan, approval adjustment/opname dan transfer |
| Inventory Staff | Produk dan pergerakan stok pada gudang yang diizinkan; submit penyesuaian/opname |
| Kasir | Membaca produk dan stok jual pada gudang outlet; perubahan stok hanya lewat POS |

Permission dapat dikonfigurasi. Approval adjustment/opname dilakukan oleh pengguna berizin yang berbeda dari pembuat sebagai default; untuk usaha satu pengguna, Owner dapat mengaktifkan self-approval dengan audit.

## 4. Alur Operasional

### 4.1 Setup awal
1. Owner membuat gudang dan menghubungkannya ke outlet.
2. Staff memasukkan kategori dan master produk (manual atau CSV).
3. Staff menginput stok awal per gudang.
4. Sistem membuat movement OPENING dan saldo tersedia.

### 4.2 Barang masuk/keluar
1. Staff memilih gudang, produk, jumlah, referensi dan alasan.
2. Input barang masuk/keluar divalidasi terhadap saldo dan hak akses.
3. Setelah posting, sistem mencatat movement dan memperbarui saldo.
4. Kartu stok dan laporan menampilkan perubahan secara real-time.

### 4.3 Integrasi POS
- Penjualan sukses menghasilkan movement SALE_OUT pada gudang outlet.
- Retur layak jual menghasilkan SALE_RETURN_IN.
- Barang retur rusak tidak menambah saldo yang bisa dijual; simpan keputusan kondisi barang pada retur.
- Transaksi dan movement disimpan dalam transaksi database yang sama.
- Gagal checkout atau refund tidak boleh menghasilkan movement sebagian atau duplikat.

### 4.4 Stock opname
1. Staff membuat sesi opname per gudang.
2. Sistem menyimpan saldo acuan/timestamp untuk produk yang dihitung.
3. Staff mengisi kuantitas fisik.
4. Sistem menghitung dan menampilkan selisih; manager meninjau.
5. Sebelum posting, jika produk terdampak movement sejak snapshot, sistem menolak posting dan meminta pemeriksaan ulang.
6. Setelah approval, adjustment diposting sekali dan sesi ditutup.

### 4.5 Transfer (Business)
1. Staff memilih gudang sumber dan tujuan dalam tenant yang sama, produk dan jumlah.
2. Submit untuk persetujuan sesuai role.
3. Setelah dispatch, movement TRANSFER_OUT mengurangi saldo sumber; barang berstatus in-transit.
4. Gudang tujuan menerima kiriman; TRANSFER_IN menambah saldo tujuan.
5. Status selesai setelah penerimaan penuh. MVP menggunakan penerimaan penuh; jika ada selisih, tahan proses untuk investigasi dan koreksi berotorisasi.

## 5. Functional Requirements

| ID | Prioritas | Kebutuhan |
|---|---|---|
| INV-01 | Must | CRUD produk: nama, SKU, barcode opsional, kategori, satuan, harga beli/selling, status, foto opsional, minimum stock. |
| INV-02 | Must | CRUD kategori dan gudang, penugasan gudang ke outlet dan pengguna. |
| INV-03 | Must | Impor CSV dengan template, preview, validasi dan hasil baris yang ditolak; hindari produk duplikat. |
| INV-04 | Must | Stok awal per produk/gudang melalui dokumen posting. |
| INV-05 | Must | Saldo dan kartu stok: tanggal, reference, tipe, qty masuk/keluar, saldo, pengguna. |
| INV-06 | Must | Penerimaan barang (manual) dengan supplier/nama sumber opsional, referensi dan qty. |
| INV-07 | Must | Pengeluaran barang non-POS dengan alasan dan izin. |
| INV-08 | Must | Adjustment plus/minus dengan submit, approval/reject, alasan dan posting. |
| INV-09 | Must | Stock opname, catatan hitung fisik, selisih, approval dan adjustment otomatis. |
| INV-10 | Must | Low-stock/out-of-stock alert berdasarkan minimum stock tiap produk/gudang. |
| INV-11 | Must | Movement otomatis dari POS sale dan return tanpa pencatatan ulang. |
| INV-12 | Must | Laporan saldo stok, barang masuk/keluar, kartu stok, adjustment dan opname; filter tanggal/gudang/kategori, export CSV. |
| INV-13 | Must (Business) | Transfer antargudang dengan dispatch dan receiving serta histori in-transit. |
| INV-14 | Must | Terapkan fitur dan batas gudang berdasarkan paket aktif, serta akses gudang berdasarkan role. |
| INV-15 | Should | Scan barcode melalui scanner yang kompatibel dengan input keyboard. |
| INV-16 | Should | Ringkasan nilai stok indikatif dari saldo × harga beli referensi; tidak dianggap nilai persediaan akuntansi atau COGS. |
| INV-17 | Should | Dashboard multi-gudang/outlet untuk paket Business. |

## 6. Inventory Ledger dan Aturan Bisnis

Gunakan movement ledger sebagai histori resmi, bersama tabel inventory_balances yang diperbarui secara atomik pada setiap posting. Jangan menyimpan saldo utama langsung di master produk.

| Movement | Efek stok |
|---|---|
| OPENING, RECEIPT, SALE_RETURN_IN, ADJUSTMENT_IN, TRANSFER_IN | Bertambah |
| ISSUE, SALE_OUT, ADJUSTMENT_OUT, TRANSFER_OUT | Berkurang |
| REVERSAL | Membalik movement asal |

- Saldo per produk/gudang = total movement masuk dikurangi keluar.
- SKU unik per tenant; barcode yang diisi unik per tenant; produk aktif tersedia untuk POS.
- Satuan dasar dan presisi kuantitas ditetapkan per produk; gunakan decimal presisi tetap, bukan floating point.
- Setiap movement punya tenant, gudang, produk, qty, tipe, referensi dokumen, waktu dan actor.
- Posting movement bersifat append-only; koreksi melalui reversal dengan referensi, tidak menghapus transaksi yang sudah diposting.
- Cegah overselling dengan lock saldo atau mekanisme concurrency database setara; negative stock dinonaktifkan pada default MVP.
- Gunakan unique reference/idempotency agar satu dokumen/item tidak menghasilkan posting ganda.
- Produk/gudang yang mempunyai histori transaksi diarsipkan, bukan dihapus. Gudang tidak boleh diarsipkan ketika masih memiliki saldo atau transfer terbuka.
- Status dokumen stok: draft, submitted, approved (jika dibutuhkan), posted, rejected, cancelled (sebelum posting), reversed.
- Transfer: draft, submitted, approved, in_transit, received, cancelled (sebelum dispatch).
- Perhitungan laporan historis menggunakan ledger dan waktu posting, bukan hanya saldo saat ini.
- Future Procurement akan meminta posting RECEIPT melalui service Inventory yang sama, bukan mengubah saldo langsung.

## 7. Keterkaitan Paket Langganan

| Fitur | Starter | Business |
|---|---|---|
| Master dan impor produk | Ya | Ya |
| Stok masuk/keluar, saldo, kartu stok | Ya | Ya |
| Adjustment dan stock opname | Ya | Ya |
| Integrasi POS | Ya | Ya |
| Laporan dasar dan ekspor | Ya | Ya |
| Jumlah gudang (contoh) | 1 | 3 |
| Transfer antargudang | Tidak | Ya |
| Laporan multi-outlet/gudang | Tidak | Ya |

Paket dan limit dikonfigurasi dari Super Admin, bukan hardcode. Jika subscription berakhir, transaksi Inventory baru ditolak sesuai aturan billing; histori owner masih dapat diakses/diekspor. Penyelesaian operasional yang sudah terbuka (shift dan transfer yang sudah dispatch) hanya diizinkan melalui aksi penutupan terbatas, berotorisasi dan diaudit; tidak boleh memulai transaksi baru. Jangan menghapus data atau transfer yang sudah dibuat saat paket berubah; selesaikan transfer terbuka sebelum downgrade menonaktifkan gudang/fiturnya.

## 8. Halaman dan Entitas Data

**Menu Inventory:** Dashboard, Products, Categories, Warehouses, Stock Balances, Stock Card, Receipts, Issues, Adjustments, Stock Opname, Transfers (jika tersedia), Reports, Settings.

**Entitas konseptual:**
- products, product_categories, units, warehouses, outlet_warehouses.
- inventory_balances (unique tenant_id + warehouse_id + product_id).
- inventory_movements (quantity, reference_type/id/line, posting_at, reason, actor).
- stock_documents, stock_document_items (opening, receipt, issue, adjustment).
- stock_opnames, stock_opname_items (snapshot_qty, counted_qty, variance, snapshot_at).
- stock_transfers, stock_transfer_items.
- inventory_thresholds, audit_logs.

Data tenant, user, outlet, subscription dan permission memakai fondasi bersama POS. Data money dan quantity memakai presisi tetap; semua relasi lintas tabel harus memverifikasi tenant.

## 9. Non-Functional Requirements

- Web responsive, Laravel Starter Kit Vue + Inertia, Vue 3/TypeScript sesuai starter, Tailwind CSS, modular monolith dan PostgreSQL (sama dengan PRD POS).
- Pengamanan tenant/gudang pada query, API, ekspor, cache, file, dan background job.
- Target awal p95 posting stok ≤ 2 detik untuk dokumen 20 item pada beban uji pilot; validasi melalui load test.
- Import besar diproses lewat queue; hasil sukses/gagal dapat ditinjau.
- Transaksi stok konsisten, audit log untuk approval dan reversal, backup harian serta uji restore.
- CSV ekspor menghindari formula injection. Perubahan stok sensitif membutuhkan permission.

## 10. Acceptance Criteria

| Skenario | Hasil yang diharapkan |
|---|---|
| Posting stok awal 20 unit, terima 10 | Saldo 30, dua movement tersimpan. |
| POS jual 3 dari 30 | Saldo 27, referensi sale tercatat, hanya satu movement per item. |
| Retur POS 1 unit layak jual | Saldo 28, movement retur terkait transaksi awal. |
| Dua kasir menjual unit terakhir bersamaan, negative stock nonaktif | Hanya satu transaksi sukses; saldo tidak negatif. |
| Checkout gagal atau dikirim ulang | Tidak ada stok berkurang sebagian/dua kali. |
| Opname saldo 28, fisik 26 | Setelah approval dan posting, saldo 26, adjustment -2 tercatat. |
| Pergerakan stok terjadi setelah snapshot opname | Posting ditolak sampai saldo/hitungan diperiksa ulang. |
| Transfer tiga unit A ke B | Saat dispatch A turun 3, B belum bertambah; saat receipt B naik 3, tidak ada duplikasi. |
| Starter mencoba transfer atau membuat gudang melebihi limit | Backend menolak tanpa perubahan data. |
| Staff meminta gudang di luar kewenangannya atau tenant lain | Akses ditolak, termasuk API dan export. |
| Produk dinonaktifkan | Tidak dapat dijual baru, histori tetap tersedia. |
| Rekonsiliasi dan reversal | Total ledger sama dengan balance; reversal tercatat tanpa menghapus histori. |

## 11. Urutan Implementasi

1. Master data dan gudang.
2. Movement ledger, saldo dan posting stok awal/masuk/keluar.
3. Adjustment, approval, opname dan alert.
4. Integrasi POS, retur dan uji concurrency.
5. Transfer untuk Business, laporan, import/export.
6. Uji isolasi tenant, entitlement dan rekonsiliasi ledger sebelum pilot.

## 12. Indikator Keberhasilan Pilot

Pantau akurasi saldo vs hitung fisik, jumlah selisih ledger vs balance, kegagalan posting, waktu membuat opname dan jumlah kejadian stok negatif. Target final ditentukan bersama pelanggan pilot; sebelum produksi, tidak boleh ada temuan kebocoran tenant atau selisih ledger akibat transaksi ganda.
