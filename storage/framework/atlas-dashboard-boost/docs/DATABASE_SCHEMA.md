# Skema database

**Baseline:** migration bawaan `users` (beserta password reset dan sessions), `cache` (beserta locks), dan `jobs` (beserta batches dan failed jobs). Tidak ada migration bisnis dalam baseline. Status aktual database operasional belum diverifikasi.

**Usulan bertahap (belum diimplementasikan dalam Phase 0):** `admission_periods`, `programs`, `schools`, `lead_sources` menjadi master; `leads` mengacu ke master dan PIC; `lead_activities` dan `lead_status_histories` menyimpan kejadian; `tasks` dan `follow_ups` mengelola pekerjaan dan jadwal. Akses menggunakan peran/izin dengan cakupan yang disepakati. `applications` mengacu ke lead/program/periode; interview, hasil seleksi, registrasi, skema tagihan dan pembayaran mengikuti lamaran. `content_plans`, `message_templates`, `marketing_targets`, `automation_rules`, `automation_logs`, `notifications`, `audit_logs`, dan `settings` ditambahkan ketika digunakan.

Gunakan FK, indeks filter, unique constraint untuk invariant, perubahan status plus histori dalam transaksi, dan `DECIMAL` untuk uang. Pertahankan migrasi lama; ikuti QA schema di database uji terisolasi sebelum perubahan pada DB yang sudah berisi data.
