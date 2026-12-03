# Refaktor native Metis MARS

## Audit

Folder referensi berpindah ke `metis-v1.0.0/src-modern` tetapi sebagian impor aplikasi masih mengarah ke `src-modern` di root. Dashboard sebelumnya menggunakan progress bar sebagai pengganti grafik Metis. Login dan beberapa halaman lead masih menggunakan markup dan interaksi perantara.

Backend Laravel, route, policy, migration, dan database operasional dipertahankan. Audit route menemukan login, dashboard, daftar lead, buat/edit/detail lead, dan Pusat Tindakan. Modul lain yang disebutkan dalam spesifikasi belum memiliki route atau halaman MARS aktif. Refaktor ini mencakup state kesalahan HTTP melalui view 404, 4xx, dan 5xx.

## Pemetaan sumber dan hasil

| Sumber di `metis-v1.0.0/src-modern` | Penggunaan di MARS |
| --- | --- |
| `index.html` | Root layout, header, sidebar, backdrop, area konten, footer, kartu statistik, panel aktivitas dan container grafik dashboard |
| `login.html`, `scripts/auth.js`, `scripts/components/auth.js` | Layout dan form login, visibility kata sandi, tema. Form mengirim POST Laravel dan menampilkan pesan validasi server |
| `404.html`, `500.html` | Layout kesalahan dan tampilan status HTTP. Tautan kembali dan coba lagi disambungkan ke permintaan Laravel |
| `users.html`, `elements-tables.html` | Daftar Lead, pencarian, tabel kosong dan pagination |
| `forms.html`, `elements-forms.html` | Tambah/edit lead, grup input, validasi, tombol submit dan preferensi kontak |
| `elements-cards.html` | Detail lead dan Pusat Tindakan |
| `styles/scss/main.scss`, `scripts/utils/theme-manager.js`, `scripts/components/sidebar.js` | Sass asli, tema Metis, collapse dan overlay sidebar |
| `scripts/utils/apex.js`, `scripts/utils/chart-palette.js`, `scripts/components/dashboard.js` | Adapter ApexCharts dan palet asli, konfigurasi widget area, batang dan donat yang diikat ke data dashboard Laravel |

## Penyesuaian yang dipertahankan

- Hapus impor folder lama, toggle kata sandi JS khusus dan partial progress bar dashboard. Gunakan asset avatar Metis melalui manifest Vite.
- Aturan CSS penghubung hanya memilih nama keluarga `Inter Variable` dari paket Fontsource Metis. SCSS Metis mencari nama `Inter`, sehingga referensi yang diuji bisa jatuh ke font sistem tanpa penghubung ini.
- Sidebar menambahkan pengelolaan fokus keyboard untuk overlay. Pengelola tema admin menambahkan status ARIA, pemulihan preferensi lama, dan toleransi saat penyimpanan diblokir. Navbar menghubungkan pencarian ke route Lead dan logout ke form POST CSRF.
- Dashboard menampilkan tiga grafik yang didukung data MARS. Demo asli juga menampilkan grafik kapasitas penyimpanan dan penjualan per lokasi. Alur simulasi dan data contoh Metis tidak dijalankan oleh dashboard MARS.
- Status kosong, filter, dan jumlah ringkasan mengikuti data yang dikembalikan Laravel. Format angka grafik menggunakan lokal Indonesia. Halaman kesalahan memakai isi lokal dan tujuan navigasi yang tersedia.
- Vite memisahkan ApexCharts dari entry halaman login. Build melaporkan peringatan ukuran chunk grafik dan paket opsional Fontaine. Kelayakan lisensi ApexCharts untuk produksi belum diverifikasi.

## Verifikasi

- Build Metis asli dengan konfigurasi Vite bawaannya, build produksi MARS, serta kompilasi Blade berhasil.
- PHPUnit lulus 30 tes dengan 304 asersi.
- Edge memeriksa template asli, baseline sebelum refaktor, dan hasil refaktor pada 1440 px, 768 px, dan 390 px. Kesembilan render dashboard merespons 200 tanpa error konsol, permintaan aset gagal, atau overflow halaman. Urutan anak shell, kelas navbar dan kartu, serta radius kartu 8 px cocok dengan template.
- Chromium CDP memverifikasi Inter SemiBold dan Bootstrap Icons pada build MARS. Referensi menunjukkan deklarasi Inter tetapi merender Segoe UI Semibold pada mesin uji karena beda nama keluarga paket font.
- Uji browser mencakup login, toggle kata sandi, tema, sidebar, dropdown, filter dashboard, tambah/edit/detail/cari lead, penyelesaian tugas, logout, 404, dan 403 oleh pengguna tanpa peran. HTTP 500 diperiksa melalui kernel Laravel dengan mode debug dimatikan. Pengujian operasi data menggunakan SQLite terisolasi.

## Lokasi sumber runtime

Build Laravel menggunakan sumber Metis di resources/metis. Nama file pada tabel di atas merujuk pada distribusi asli.
