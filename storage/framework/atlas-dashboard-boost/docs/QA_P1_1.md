# MARS P1.1 — Verifikasi QA independen

- **Agent:** SENTINEL
- **Task ID:** `t_b5a37e84`
- **Objective:** Verifikasi integrasi Daftar Lead dan Pusat Tindakan setelah handoff ATLAS (`t_8bcf85e0`) dan NOVA (`t_38fbd998`), termasuk pengujian ulang suite penuh setelah retest P0 (`t_67771069`).
- **Snapshot:** Working tree lokal `feature/mars-foundation`, HEAD `06d016a364a37430eec9cbc52209adce3d7667ce` beserta perubahan lokal yang belum di-commit.
- **Status:** Kriteria P1.1 yang diuji lulus pada snapshot lokal; tidak ada temuan blocking. **Bukan persetujuan rilis.**

## Testing Evidence

| Pemeriksaan | Hasil aktual |
| --- | --- |
| Rute dan middleware | `php.exe artisan route:list -v --except-vendor`: 13 rute aplikasi, termasuk 6 lead dan 2 action. Kedelapan rute menggunakan `auth`, gate terkait, dan `cache.headers:private;no_store`. Tidak ada `DELETE` lead. |
| Build | `npm.cmd run build` lulus (Node 22.12.0, Vite 8.4.0). Edge memuat `mars-jMlVYMSK.css` dan `mars-THP86KS4.js` dari loopback dengan respons 200. Vite melaporkan peringatan nonblocking untuk paket opsional `fontaine`. |
| Suite penuh dan terfokus | PHPUnit 12.5.45 pada PHP 8.5.11: **28 tes, 292 asersi**, semuanya lulus. `MarsCoreTest`: **11 tes, 160 asersi**, semuanya lulus. Konfigurasi efektif dicek sebelum run: `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `DB_URL=` kosong, `SESSION_DRIVER=array`, `CACHE_STORE=array`, tanpa config cache; mail array. Sepuluh kegagalan P1.1 pada snapshot yang belum terintegrasi saat retest P0 tidak muncul lagi. |
| Alur utama dan riwayat | Edge headless 158 pada `127.0.0.1`: buat lead melalui form, lihat tepat satu tugas terbuka, selesaikan dari kartu, dan ikuti tautan ke detail lead yang menampilkan dua entri aktivitas (pembuatan dan penyelesaian). Kartu selesai tidak memiliki tombol penyelesaian. Suite memastikan aktor dan status tercatat, replay tidak menggandakan riwayat tugas, dan kegagalan insert tugas awal me-rollback lead dan riwayat. |
| Otorisasi | Suite: guest diarahkan ke login; viewer, akun tanpa role, dan admission staff mendapat 403. Marketing staff lain tidak melihat record di hasil dan mendapat 404 untuk detail/edit/update serta penyelesaian tugas di luar cakupan, termasuk kombinasi pemilik lead dan pemilik tugas yang berbeda. `marketing_manager` serta `super_admin` dapat memproses lead/tugas lintas pemilik. Browser: tautan Lead/Action muncul untuk staff dan tidak muncul untuk viewer. |
| Opt-out dan validasi | Browser: opt-out saat create tidak membuat tugas; opt-out lewat edit mengubah kartu tugas terbuka menjadi Dibatalkan tanpa tombol selesai. Checkbox yang dicentang saat create dan yang dilepas saat edit tetap sesuai input setelah validasi gagal. Pesan kesalahan nama terhubung melalui `aria-invalid`/`aria-describedby`. Suite: validasi create/update gagal tanpa perubahan data; tugas kontak dibatalkan, pekerjaan internal dipertahankan, penyelesaian tugas batal ditolak (409), dan opt-in kembali tidak membuat tugas tambahan. |
| Batas data kontak | Browser: email, nomor WhatsApp, dan domisili sintetis ada pada detail/edit yang berwenang, tidak ada dalam HTML daftar atau Action Center, dan tidak ada tautan kontak eksternal pada detail. Suite menguji `no-store` pada detail dan kolom email tidak dipilih pada kueri daftar. Tidak ada permintaan eksternal yang teramati pada halaman uji; harness memblokir non-loopback. |
| Navigasi dan layout | Edge headless, 360 px: menu terbuka via Enter, Tab mencapai Dasbor → Daftar Lead → Pusat Tindakan, dan Escape menutup menu serta mengembalikan fokus ke toggle. Halaman yang diperiksa pada 360/1280 px tidak memiliki overflow horizontal pada viewport. Pada 1280 px, filter nama/periode/prioritas bertahan ke halaman 2 (20 + 1 hasil fixture); riwayat juga berlanjut ke halaman 2 (25 + 1 entri fixture). |

## Technical Findings, Risks, and Handoff

- **Technical Findings:** Tidak ada temuan blocking dalam skenario yang dijalankan. Peringatan `fontaine` tidak menghalangi build atau pemuatan CSS/JS.
- **Changes Implemented / Files Modified:** Hanya `docs/QA_P1_1.md` dalam sumber proyek. Build memperbarui aset ignored di `public/build/`; harness dan log QA lokal (`routes.log`, `build.log`, `phpunit.log`, `phpunit-core.log`, `browser.log`) ada di `.git/mars-qa-t_b5a37e84/`. `git diff --check` lulus. Tidak mengubah implementasi, migrasi, atau `.env`; tidak ada commit atau deployment.
- **Risks:** Browser memakai file SQLite baru, penyimpanan sesi file terpisah, dan fixture sintetis; suite memakai SQLite in-memory. Database yang dikonfigurasi tidak diakses atau dimigrasikan dan tidak ada pengiriman pesan. MySQL, locking/concurrency pada mesin target, browser lain, teknologi asistif, dan lingkungan deployment belum diuji.
- **Blockers:** Tidak ada untuk penutupan kartu QA lokal.
- **Next Action:** ORION meninjau laporan; sebelum keputusan rilis, validasi mesin database target dan konkurensi pada lingkungan QA yang disetujui dan terisolasi, bukan database existing.
- **Approval Required:** Persetujuan rilis hanya oleh ORION; QA ini tidak menyetujui rilis atau deployment.
