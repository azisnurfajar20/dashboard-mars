# Progres MARS

## Phase 0 — Fondasi

Audit baseline dan checkpoint Git selesai. ATLAS `t_91b84c31` mengintegrasikan autentikasi sesi, rate limiter, dan provisioning `php artisan mars:user:create`. NOVA `t_4779dc18` mengintegrasikan Sass Metis, layout Blade dan aset MARS. SENTINEL `t_bbd57308` bertanggung jawab untuk QA independen, setelah kedua kartu implementasi selesai. Seeder default tidak lagi membuat akun demo. Database MySQL target belum terverifikasi; tidak ada migration terhadap database existing.

QA independen: [laporan SENTINEL](QA_REPORT.md). Build Vite berhasil; 15 tes/121 asersi berhasil pada SQLite in-memory; smoke lokal memverifikasi autentikasi dan pemuatan aset. Temuan fokus menu seluler tercatat pada `t_7621315f`. Pemeriksaan read-only terpisah terhadap koneksi Laravel yang dikonfigurasi menemukan MariaDB 10.4.32 dan tiga migration bawaan sudah tercatat. Tidak ada perubahan pada database target; ini bukan pengujian kompatibilitas MySQL.

## Phase 1.1 — Lead dan tugas awal

ORION menjalankan lima migration MARS. Pemeriksaan read-only `migrate:status` mencatat kelimanya sebagai `Ran` (batch 2) pada koneksi MariaDB yang dikonfigurasi. Tes aplikasi tetap menggunakan SQLite in-memory; tidak ada fixture atau akun yang ditulis ke database MARS.

Pekerjaan melalui Kanban: ATLAS `t_8bcf85e0`, NOVA `t_38fbd998`, dan QA independen SENTINEL `t_b5a37e84`, semuanya selesai untuk cakupan Phase 1.1. Daftar Lead mendukung filter, tambah, edit, dan riwayat; pembuatan lead membuat satu tugas awal kecuali opt-out, dan Pusat Tindakan mencatat penyelesaian. Perintah `mars:core-setup` memberi akses kepada akun yang sudah ada dan menyetel periode penerimaan hanya atas tindakan eksplisit operator. Build Vite, 28 tes/292 asersi SQLite, dan smoke browser lokal lulus; lihat [laporan QA](QA_P1_1.md). Belum ada pengujian tulis dan konkurensi pada mesin database target.

Pipeline marketing, penjadwalan follow-up lanjutan, impor/ekspor, dan dashboard metrik masih di luar cakupan Phase 1.1. Tidak ada deployment. Detail tersedia di [roadmap](DEVELOPMENT_ROADMAP.md).

## Phase 1 Marketing

- Pipeline menggunakan tabel lead yang sama. Papan Kanban, filter, sorting, penugasan PIC, riwayat tahap, arsip lead, dan impor/ekspor CSV memakai cakupan akses server. Tahap Registered memerlukan konfirmasi.
- Template Pesan menyediakan variabel yang diizinkan, preview, favorit, duplikasi, dan audit tindakan salin atau buka WhatsApp. Follow-up Center mencatat hasil komunikasi dan jadwal lanjutan pada lead.
- Content Planner menggunakan kartu, tabel, dan formulir Metis yang sudah terintegrasi. Lampiran disimpan di disk privat dan diunduh melalui otorisasi pemilik. Publikasi dikonfirmasi manual. Duplikasi menghasilkan draft dan lampiran dapat diunggah kembali.
- Kalender Marketing membaca jadwal follow-up dan konten langsung dari tabel sumber. Kegiatan manual mendukung pengulangan dan pengingat visual di kalender dalam WIB.
- Tiga migrasi tambahan menambahkan atribut lead, konten, kegiatan, dan follow-up, serta tabel favorit. Setelah cadangan lokal dibuat, ketiganya dijalankan pada MariaDB lokal. Catatan yang sudah ada dipertahankan.
- Perbaikan maintenance mencakup kolom dan tabel yang belum tersedia karena migrasi tertunda, serta rendering kurung variabel pada form dan preview Template Pesan.
- Verifikasi lokal lulus pada lima halaman utama Marketing dan lima form pembuatan/impor. Build Vite dan 38 tes Laravel dengan 446 asersi lulus. Uji lintas modul dilakukan dengan data terisolasi.
- Saat menyiapkan lingkungan lain, gunakan build frontend baru dan jalankan migrasi incremental setelah verifikasi staging. Penyimpanan lokal Laravel harus dapat ditulis. Batas PHP upload dan ukuran POST perlu memadai untuk lampiran.

## Phase 2 Penerimaan

- Pendaftar mendukung konversi lead, input langsung, penugasan, arsip, verifikasi dokumen privat, serta impor dan ekspor CSV/XLSX. Konversi mencatat Applied. Registered berasal dari registrasi ulang yang dikonfirmasi.
- Interview mendukung penjadwalan individu/grup, penolakan jadwal bertabrakan, histori, penilaian berbobot per program, dan tautan komunikasi. Jadwal tersedia di Kalender Marketing bagi akun dengan kedua akses.
- Hasil Seleksi memisahkan draft, persetujuan, dan publikasi; mendukung persyaratan tambahan dan ekspor pengumuman PDF/XLSX tanpa nama dan catatan privat. Konfigurasi kriteria dan dokumen tersedia pada config Penerimaan.
- Registrasi memeriksa hasil seleksi, checklist, verifikasi dokumen, kapasitas batch, dan minimum pembayaran awal per program. Finalisasi membuat nomor induk dan memperbarui Pipeline. Master batch dan kebijakan minimum dapat disiapkan oleh Super Admin dari formulir registrasi.
- Pembayaran mengelola tarif program/periode, tagihan unik per registrasi, cicilan, saldo lebih, bukti privat, verifikasi, kuitansi, void, refund penuh, dan laporan CSV. Penerimaan memiliki akses baca. Tindakan keuangan dan persetujuan seleksi memerlukan Super Admin pada konfigurasi peran sekarang. Refund berupa pencatatan internal, terpisah dari pemindahan dana.
- Build Vite dan 46 tes Laravel dengan 640 asersi lulus. Browser memeriksa kelima menu pada 1440, 768 dan 390 px serta penolakan akses 403. Empat migrasi tambahan diuji pada salinan MariaDB berisi data dan dijalankan pada MariaDB lokal setelah cadangan.
- Lingkungan lain memerlukan instalasi Composer dari lockfile, ekstensi PHP ZIP, SimpleXML dan XMLWriter untuk spreadsheet, build frontend, serta empat migrasi incremental setelah cadangan. Modul tidak melakukan pengiriman WhatsApp atau transaksi bank otomatis.
