# MARS Phase 0 — Laporan QA integrasi independen

- Agent: SENTINEL
- Task ID: `t_bbd57308`
- Objective: Memverifikasi integrasi fondasi Laravel, autentikasi sesi, dan shell Metis Blade setelah handoff ATLAS (`t_91b84c31`) dan NOVA (`t_4779dc18`).
- Snapshot: 2 Desember 2026 WIB, `feature/mars-foundation`, HEAD `06d016a364a37430eec9cbc52209adce3d7667ce` plus perubahan lokal, termasuk revisi seeder dari koordinator.
- Status: Alur inti lulus pada lingkungan QA lokal. Satu subkriteria keyboard gagal (rendah); kompatibilitas MySQL belum diuji. **Bukan persetujuan rilis.**

## Bukti pengujian dan kriteria

| Kriteria | Hasil | Bukti |
| --- | --- | --- |
| Handoff dan perubahan lokal | Lulus | Membaca kedua handoff, meninjau `git status`, `git diff` dan file auth/UI yang belum dilacak. `git diff --check` lulus untuk perubahan tracked. Welcome Blade tetap sama. |
| Suite Laravel | Lulus | `php.exe artisan test` pada PHP 8.5.11, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `DB_URL` kosong, session/cache array, tanpa config cache: **15 tes, 121 asersi** pada snapshot sesudah revisi. |
| Kontrak rute | Lulus | `php.exe artisan route:list -v --except-vendor`: tepat lima rute aplikasi: `GET|HEAD /` (`web`); `GET|HEAD /login` (`login`, `guest`); `POST /login` (`login.store`, `guest`); `GET|HEAD /dashboard` (`dashboard`, `auth`); `POST /logout` (`logout`, `auth`). Tidak ada registrasi, reset kata sandi publik, atau GET logout. |
| Validasi, autentikasi sesi dan perlindungan request | Lulus | HTTP di `127.0.0.1` dengan SQLite sementara: guest diarahkan dari root/dasbor ke login; POST tanpa CSRF mendapat 419; kredensial salah menampilkan pesan Indonesia; kredensial sintetis valid membuka dasbor; root dan login mengarahkan pengguna terautentikasi ke dasbor; POST logout dengan CSRF mengakhiri akses. Suite menguji normalisasi email, intended redirect, rotasi sesi, invalidasi logout/rotasi token, password tidak di-flash, dan throttle setelah lima kegagalan (pulih setelah 61 detik pada jam tes). |
| Tidak ada akun default; provisioning eksplisit | Lulus | `DatabaseSeeder.php` kini tidak membuat akun; `php.exe artisan test --filter=MarsDatabaseSeederTest` lulus (1 tes, 1 asersi, jumlah pengguna 0 setelah seeding pada SQLite memory). Basis SQLite sementara juga memiliki nol pengguna sesudah migrasi biasa, sebelum fixture dibuat. `artisan help mars:user:create` menemukan perintah; suite membuktikan penyimpanan hash dari input eksplisit dan penolakan `--no-interaction`. Risiko seeder dari handoff awal tidak berlaku pada snapshot ini. Tidak memeriksa akun pada database yang mungkin pernah menjalankan seeder lama. |
| Default lokal | Lulus (inspeksi) | `config/app.php` mendefinisikan `Asia/Jakarta` dan `id` sebagai default serta mendukung `APP_TIMEZONE`/`APP_LOCALE`. Tampilan login/dasbor berbahasa Indonesia. |
| Blade dan navigasi dasar | Lulus | Login memakai layout auth dan form POST/CSRF dengan label, autocomplete, dan error terkait input. Dasbor memakai layout admin dengan skip link, header, sidebar, breadcrumb, flash, footer; hanya tautan Dasbor pada menu dengan `aria-current="page"`, dan tombol Keluar POST/CSRF. Tidak ada kontrol atau metrik demo. |
| Build dan provenance aset | Lulus | `npm.cmd run build` (Node 22.12.0, Vite 8.4.0); manifest `resources/js/mars.js` menunjuk `mars-DWawp2aH.js` dan `mars-DV3HGIEe.css`. Kedua aset dan `images/mars-mark.svg` memberi HTTP 200 pada loopback. Tidak ada respons HTTP(S) non-loopback pada halaman yang dipantau di Edge. Sembilan partial Sass cocok byte-for-byte dengan Metis upstream; salinan lisensi Metis/Bootstrap juga identik. |
| Responsif dan akses keyboard dasar | Lulus | Edge headless di loopback: login memuat CSS tanpa overflow horizontal pada 360px; dasbor diperiksa pada 360/991/992/1280px. Toggle aktif di 991px dan tersembunyi di 992px dengan menu desktop terlihat. Tab mencapai skip link lalu toggle; Enter membuka dan memindahkan fokus ke Dasbor; Escape menutup dan mengembalikan fokus. Dengan JS nonaktif, menu di 360px tetap terlihat. |
| Menu menutup saat fokus meninggalkan tautan terakhir | Gagal pada pengujian awal; lulus retest | Terulang di Edge headless pada 360px sebelum perbaikan. Lihat retest `t_67771069` di bawah. |
| Database target MySQL | Belum diuji | Driver PHP tersedia, tetapi tidak ada MySQL QA terisolasi yang disetujui dan dipakai pada run ini. Tidak mengakses atau memigrasikan DB yang dikonfigurasi. |

## Technical Findings dan risiko

- Rendah — Menu seluler tetap terbuka ketika Tab meninggalkan tautan terakhir. Repro: buka dasbor terautentikasi pada lebar 360px, Tab ke skip link lalu ke **Menu utama**, Enter sampai fokus di **Dasbor**, kemudian Tab sekali. Tidak ada kontrol halaman lain yang menerima fokus pada langkah itu; setelah 400 ms menu masih `visibility: visible`, `aria-expanded="true"`. Handler `focusin` di `resources/js/mars.js:36–38` tidak menerima event pada transisi ini. Enter dan Escape tetap berfungsi; tidak ada indikasi keyboard trap pada langkah tersebut. Tindak lanjut NOVA: `t_7621315f`.
- Informasional — Build memperingatkan bahwa optimasi font fallback membutuhkan paket opsional `fontaine`; build dan pemuatan aset MARS tetap berhasil. Tidak ada temuan tinggi/menengah dalam scope yang diuji.

## Perubahan, batasan, dan tindak lanjut

- Changes Implemented / Files Modified: `docs/QA_REPORT.md` satu-satunya file proyek yang ditulis manual oleh QA. Build menghasilkan ulang aset ignored di `public/build/`. Tidak ada perubahan implementasi, `.env`, `composer.lock`, sumber Metis, commit, atau deployment. Uji browser dan HTTP hanya di loopback, menggunakan SQLite terpisah dan akun fixture sementara; bukan kredensial atau database nyata.
- Belum diverifikasi: MySQL dan akun lama, kompatibilitas browser/perangkat di luar Edge headless, audit visual manual/pixel parity, screen reader, masking kata sandi di terminal interaktif, dan deployment.
- Blockers: Tidak ada blocker untuk menyelesaikan kartu laporan. MySQL belum terverifikasi untuk keputusan rilis.
- Next Action: NOVA tangani `t_7621315f`; SENTINEL uji ulang sesudah perbaikan. Untuk validasi MySQL, gunakan instance/schema QA terisolasi yang disetujui, bukan DB existing. Jika seeder lama pernah digunakan, minta operator memeriksa status akun demo melalui proses yang berwenang.
- Approval Required: Keputusan rilis milik ORION; penyelesaian kartu ini hanya menyatakan laporan QA selesai.

## Retest P0 — fokus menu seluler (`t_67771069`)

- Agent: SENTINEL. Objective: Pastikan Tab dari tautan terakhir menutup menu tanpa merebut fokus, dan Escape tetap menutup menu serta mengembalikan fokus ke toggle.
- Snapshot: 2 Desember 2026 WIB, `feature/mars-foundation`, HEAD `06d016a364a37430eec9cbc52209adce3d7667ce` plus perubahan lokal. Blob `resources/js/mars.js` `83c46a7a917517273570105c327986ec21a3dbf2` cocok dengan handoff NOVA `t_7621315f`.
- Status: Temuan fokus P0 terverifikasi selesai pada scope ini; bukan persetujuan rilis.

| Pemeriksaan | Hasil | Bukti |
| --- | --- | --- |
| Build dan pemeriksaan statis | Lulus | `npm.cmd run build` (Node 22.12.0, Vite 8.4.0) menghasilkan `mars-BG0x5FWU.js` dan `mars-DV3HGIEe.css`; peringatan opsional `fontaine` tetap muncul. `node.exe --check resources/js/mars.js` dan `git diff --check` lulus. |
| Suite regresi P0 | Lulus | PHP 8.5.11/PHPUnit 12.5.45, SQLite `:memory:`, `DB_URL` kosong, session/cache array, config tanpa cache: **15 tes, 121 asersi**, tanpa tes berstatus risky. Filter: `ExampleTest`, `MarsAuthTest`, `MarsDatabaseSeederTest`, `MarsUiTest`. |
| Suite penuh di workspace bersama | Gagal di P1.1 yang sedang dikerjakan | **27 tes, 148 asersi, 10 kegagalan**, semuanya `MarsCoreTest`. Mayoritas menerima HTTP 404; satu gagal pada asersi akses/otorisasi. Saat diperiksa, `routes/web.php` belum mendaftarkan rute lead/action. Ini bukan regresi fokus P0; jalankan ulang suite penuh pada `t_b5a37e84` setelah handoff P1.1. |
| Tab dari tautan terakhir (360 px) | Lulus | Edge headless 158.0.4370.45, dasbor terautentikasi di `127.0.0.1` dengan SQLite baru dan akun sintetis. Tab → skip link → toggle, Enter → **Dasbor**, lalu Tab sekali. Setelah 400 ms: `aria-expanded="false"`, `visibility: hidden`, `activeElement=BODY`, `document.hasFocus()=false`. Satu `focusout` dari `A` dengan `relatedTarget=null`; tidak ada fokus yang dipaksa kembali ke toggle. |
| Escape dan regresi tambahan | Lulus | Escape dari **Dasbor**: `aria-expanded="false"`, `visibility: hidden`, fokus kembali ke toggle. Shift+Tab menutup menu dan fokus ke **Keluar**. Klik toggle/di luar menu, transisi 991 ↔ 992 px, dan tautan yang tetap terlihat serta bisa dicapai dengan Tab tanpa JavaScript juga lulus. |

- Changes Implemented / Files Modified: Hanya `docs/QA_REPORT.md` dalam berkas proyek; build memperbarui aset ignored. Log dan harness lokal di `.git/mars-nav-t_67771069/`. Tidak mengubah implementasi atau `.env`, tidak mengakses DB existing, dan tidak melakukan deployment.
- Risks / Blockers: Tidak ada blocker untuk penutupan temuan fokus P0. MySQL, browser selain Edge, dan teknologi asistif belum diverifikasi. Suite penuh belum hijau pada snapshot P1.1 saat retest.
- Next Action / Approval Required: Uji ulang suite penuh dalam QA P1.1 (`t_b5a37e84`) setelah handoff ATLAS/NOVA; keputusan rilis tetap pada ORION.
