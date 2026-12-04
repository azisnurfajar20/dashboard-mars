<?php

return [
    'document_kinds' => [
        'identity' => 'KTP atau kartu identitas',
        'family_card' => 'Kartu Keluarga',
        'graduation' => 'Ijazah atau Surat Keterangan Lulus',
        'photo' => 'Pas foto',
        'supporting' => 'Dokumen pendukung',
    ],
    'default_required' => ['identity', 'family_card', 'graduation', 'photo'],
    // Override with a program code and a list of required kinds.
    'required_by_program' => [],
];
