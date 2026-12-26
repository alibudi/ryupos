# ERP SaaS — Documentation Starter Pack

Paket dokumentasi untuk **Laravel Starter Kit Vue + Inertia**. Berisi spesifikasi dan panduan pengerjaan, bukan source code aplikasi. Semua status implementasi awal belum diverifikasi.

## Cara menggunakan
1. Buat atau buka project Laravel Starter Kit **Vue** (Inertia) milikmu.
2. Commit atau backup pekerjaan saat ini.
3. Ekstrak isi ZIP langsung ke root project (sejajar dengan composer.json), sehingga AGENTS.md dan folder docs/ berada di root. Jika sudah memiliki AGENTS.md atau dokumen bernama sama, bandingkan dan merge; jangan overwrite aturan yang masih berlaku.
4. Buka root project di Codex. Pastikan project menggunakan Vue + Inertia, bukan Livewire starter.
5. Salin **Prompt 01** dari [docs/development/CODEX_PROMPTS.md](docs/development/CODEX_PROMPTS.md). Review hasil audit & rencana sebelum menyetujui implementasi.
6. Kerjakan satu fase atau subtask pada satu waktu. Review, tes, dan commit sebelum fase berikutnya.

Untuk menjalankan aplikasi dan akun demo local, ikuti [README.md](README.md).

## Peta dokumen
- [AGENTS.md](AGENTS.md): instruksi kerja permanen untuk coding agent.
- [ERP_DEVELOPMENT_MASTER.md](docs/ERP_DEVELOPMENT_MASTER.md): sumber ringkas keputusan produk/teknologi.
- [PRD POS + SaaS](docs/PRD/PRD-Point-of-Sales.md) dan [PRD Inventory](docs/PRD/PRD-Inventory-Management.md): kebutuhan bisnis.
- [PRD Platform & Subscription](docs/PRD/PRD-Platform-Subscription.md): penjabaran SaaS, admin, pricing, billing.
- [Architecture](docs/architecture/ARCHITECTURE.md), [Multi-tenancy](docs/architecture/MULTI_TENANCY.md), [Database](docs/architecture/DATABASE_DESIGN.md), [Security](docs/architecture/SECURITY.md).
- [Roadmap](docs/development/DEVELOPMENT_ROADMAP.md), [Standards](docs/development/CODING_STANDARDS.md), [Tests](docs/development/TESTING_STRATEGY.md), [DoD](docs/development/DEFINITION_OF_DONE.md), [Prompts](docs/development/CODEX_PROMPTS.md).
- docs/progress/: baseline, status, decision log, known issues (diisi berdasarkan bukti).

## Prompt pertama (versi singkat)
```text
Baca AGENTS.md, START-HERE.md, docs/ERP_DEVELOPMENT_MASTER.md dan semua PRD.
Kerjakan Phase 0 audit/planning only sesuai DEVELOPMENT_ROADMAP.md.
Inspeksi project Laravel Vue + Inertia yang ada, jangan ganti starter kit.
Jangan implementasi fitur, instal package, menjalankan migrasi atau mengubah DB.
Perbarui hanya dokumen baseline, status, decisions, known issues dan rencana sesuai bukti.
Laporkan konflik, keputusan yang perlu disetujui, dan rencana phase 1; tunggu persetujuan.
```
