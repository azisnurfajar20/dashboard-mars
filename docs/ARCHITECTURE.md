# Arsitektur MARS

Satu aplikasi Laravel dan Blade. Metis menjadi sumber layout dan aset, bukan aplikasi kedua. Eloquent dan MySQL menjadi arsitektur data target. Laravel Auth mengelola sesi; kebijakan bisnis/akses ditempatkan di service dan Policy. Scheduler dan queue mendukung otomasi setelah modul terkait tersedia. Gunakan `Asia/Jakarta` sebagai zona operasional dan Bahasa Indonesia untuk UI.

## Discovery

Baseline Git `06d016a3`, checkout awal detached dengan `composer.lock` untracked; checkpoint `checkpoint/mars-before-integration` dan branch kerja `feature/mars-foundation`. Laravel 13.44.1, PHP 8.5.11, Composer 2.9.7, Node 22.12.0, npm 10.9.0 pada audit. `pdo_mysql` dan `pdo_sqlite` tersedia. Hanya route `/`, view welcome, model User, tiga migration bawaan (users, cache, jobs), dan dua tes baseline. `.env` memakai driver MySQL, sesi serta queue database; nilai rahasia tidak didokumentasikan. Port MySQL lokal 3306 tidak terjangkau saat audit; instalasi XAMPP menyediakan MariaDB 10.4, bukan bukti kompatibilitas MySQL target.

Metis: Bootstrap 5.3, SCSS, Bootstrap Icons, Alpine, ApexCharts, Inter lokal, dan Vite 8. Sumber HTML/SCSS/JS dan aset dipakai selektif; script demo, dependensi yang tidak digunakan, dan data contoh tidak perlu dibawa. Laravel skeleton memakai Tailwind/Vite; jangan memuat dua sistem styling pada shell jika tidak diperlukan.
