<?php

return [
    'checklist' => [
        'participation' => 'Kesediaan mengikuti program',
        'identity' => 'Identitas terverifikasi',
        'documents' => 'Dokumen lengkap',
        'guardian' => 'Persetujuan orang tua / wali',
        'terms' => 'Persetujuan ketentuan pendidikan',
    ],
    'required' => ['participation', 'identity', 'documents', 'terms'],
    'statuses' => [
        'pending' => 'Menunggu konfirmasi',
        'confirmed' => 'Dikonfirmasi',
        'incomplete' => 'Persyaratan belum lengkap',
        'in_progress' => 'Sedang diproses',
        'registered' => 'Terdaftar',
        'deferred' => 'Ditunda',
        'withdrawn' => 'Mengundurkan diri',
        'cancelled' => 'Dibatalkan',
    ],
];
