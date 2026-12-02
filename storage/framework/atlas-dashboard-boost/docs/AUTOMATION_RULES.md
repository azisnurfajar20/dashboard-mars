# Aturan otomasi — spesifikasi, belum aktif

| Pemicu | Tindakan internal |
|---|---|
| Lead baru / belum merespons | Tugas pendekatan / follow-up H+0, 2, 5, 9, 14, 21 (dapat diubah) |
| Ketertarikan tercatat | Hitung prioritas berdasarkan kejadian, bukan karakteristik pribadi |
| Lamaran diterima / terverifikasi | Tugas verifikasi / penjadwalan interview |
| Interview mendatang / no-show | Reminder H-1 dan 1 jam sebelumnya / tugas konfirmasi ulang |
| Lolos / belum registrasi / tenggat pembayaran | Tugas konfirmasi, registrasi, dan reminder sesuai status |
| Waktu publikasi konten mendekat | Tugas manual; Published setelah dikonfirmasi |

Rancang idempotency key per aturan dan kejadian, unique constraint, log eksekusi, status aktif, retry terkontrol, dan pembatalan saat kondisi tidak lagi relevan. Jangan kirim WhatsApp otomatis. Untuk lingkungan yang sudah dikonfigurasi, jalankan pekerja dengan `php artisan queue:work` dan scheduler lokal dengan `php artisan schedule:work`; cek jadwal menggunakan `php artisan schedule:list`. Tidak ada aturan bisnis yang dieksekusi hanya karena perintah ini dijalankan pada Phase 0.
