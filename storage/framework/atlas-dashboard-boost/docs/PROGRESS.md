# Progres MARS

## Phase 0 — Fondasi

Audit baseline dan checkpoint Git selesai. ATLAS `t_91b84c31` mengintegrasikan autentikasi sesi, rate limiter, dan provisioning `php artisan mars:user:create`. NOVA `t_4779dc18` mengintegrasikan Sass Metis, layout Blade dan aset MARS. SENTINEL `t_bbd57308` bertanggung jawab untuk QA independen, setelah kedua kartu implementasi selesai. Seeder default tidak lagi membuat akun demo. Database MySQL target belum terverifikasi; tidak ada migration terhadap database existing.

QA independen: [laporan SENTINEL](QA_REPORT.md). Build Vite berhasil; 15 tes/121 asersi berhasil pada SQLite in-memory; smoke lokal memverifikasi autentikasi dan pemuatan aset. Temuan fokus menu seluler tercatat pada `t_7621315f`. Pemeriksaan read-only terpisah terhadap koneksi Laravel yang dikonfigurasi menemukan MariaDB 10.4.32 dan tiga migration bawaan sudah tercatat. Tidak ada perubahan pada database target; ini bukan pengujian kompatibilitas MySQL.

## Phase 1.1 — Lead dan tugas awal

ORION menjalankan lima migration MARS. Pemeriksaan read-only `migrate:status` mencatat kelimanya sebagai `Ran` (batch 2) pada koneksi MariaDB yang dikonfigurasi. Tes aplikasi tetap menggunakan SQLite in-memory; tidak ada fixture atau akun yang ditulis ke database MARS.

Pekerjaan melalui Kanban: ATLAS `t_8bcf85e0`, NOVA `t_38fbd998`, dan QA independen SENTINEL `t_b5a37e84`, semuanya selesai untuk cakupan Phase 1.1. Daftar Lead mendukung filter, tambah, edit, dan riwayat; pembuatan lead membuat satu tugas awal kecuali opt-out, dan Pusat Tindakan mencatat penyelesaian. Perintah `mars:core-setup` memberi akses kepada akun yang sudah ada dan menyetel periode penerimaan hanya atas tindakan eksplisit operator. Build Vite, 28 tes/292 asersi SQLite, dan smoke browser lokal lulus; lihat [laporan QA](QA_P1_1.md). Belum ada pengujian tulis dan konkurensi pada mesin database target.

Pipeline marketing, penjadwalan follow-up lanjutan, impor/ekspor, dan dashboard metrik masih di luar cakupan Phase 1.1. Tidak ada deployment. Detail tersedia di [roadmap](DEVELOPMENT_ROADMAP.md).
