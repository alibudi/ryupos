# RyuPOS

RyuPOS adalah aplikasi ERP multi-tenant berbasis Laravel 13, Vue, dan Inertia. Lihat [START-HERE.md](START-HERE.md) untuk peta dokumentasi dan roadmap fase.

## Local demo accounts

Seeder demo local membuat akun administrator platform yang juga menjadi owner tenant demo, serta akun manager, staf gudang, dan kasir. Seeder juga menyiapkan tenant, outlet, gudang, register, stok demo, dan izin POS.

1. Atur password privat di file `.env` pada root project:

   ```dotenv
   DEMO_ACCOUNT_PASSWORD=<private-password-at-least-12-characters>
   ```

   Simpan nilai ini di `.env`; jangan commit atau menyalinnya ke dokumentasi. `.env.example` sengaja membiarkan nilainya kosong.

2. Pastikan `.env` mengarah ke database lokal dan memakai `APP_ENV=local`, lalu jalankan migrasi yang masih pending:

   ```bash
   php artisan migrate
   ```

3. Buat akun dan data demo:

   ```bash
   php artisan db:seed --class=LocalDemoEnvironmentSeeder
   ```

4. Jalankan aplikasi dengan `composer run dev`, buka halaman `/login`, lalu masuk memakai salah satu email berikut dan password privat dari `.env`:

   | Demo role | Email |
   | --- | --- |
   | Platform administrator and tenant owner | `alibudi068@gmail.com` |
   | Outlet manager | `demo.manager@gotaro.local` |
   | Warehouse staff | `demo.warehouse@gotaro.local` |
   | Cashier | `demo.cashier@gotaro.local` |

Seeder hanya dapat dijalankan di environment `local` dan `testing`, serta aman dijalankan ulang untuk data demo. Akun yang sudah ada tetap memakai password saat ini karena seeder hanya menetapkan password ketika membuat akun baru; mengubah `DEMO_ACCOUNT_PASSWORD` tidak mereset password akun lama. Jika email sudah terdaftar tetapi belum terverifikasi, seeder berhenti dan tidak mengubah assignment role akun tersebut.

Jangan gunakan kredensial demo pada environment bersama atau production. Status implementasi ada di [status development](docs/progress/DEVELOPMENT_STATUS.md). Phase 8 masih partial; lihat [pilot readiness](docs/development/PILOT_READINESS.md) untuk bukti dan syarat staging yang tersisa.
