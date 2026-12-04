<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MessageTemplate extends Model
{
    public const CATEGORIES = [
        'welcoming' => 'Pesan sambutan', 'first_contact' => 'Kontak pertama', 'follow_up' => 'Tindak lanjut',
        'group_engagement' => 'Interaksi grup', 'registration_invitation' => 'Undangan pendaftaran',
        'registration_reminder' => 'Pengingat pendaftaran', 'event_invitation' => 'Undangan acara',
        'socialization' => 'Sosialisasi', 'broadcasting' => 'Broadcast', 'promotion' => 'Promosi',
        'tuition' => 'Informasi biaya pendidikan', 'faq' => 'Tanya jawab',
        'thank_you' => 'Ucapan terima kasih', 'selection_announcement' => 'Pengumuman seleksi',
    ];

    public const VARIABLES = [
        'nama' => 'Nama lead', 'asal_sekolah' => 'Asal sekolah', 'nama_marketing' => 'PIC marketing',
        'program' => 'Program yang diminati', 'tanggal' => 'Tanggal (WIB)', 'jam' => 'Jam (WIB)',
        'link_pendaftaran' => 'Tautan pendaftaran', 'link_grup' => 'Tautan grup', 'nama_lembaga' => 'Nama lembaga',
    ];

    protected $fillable = ['code', 'title', 'category', 'body', 'allowed_variables', 'is_active'];

    protected function casts(): array
    {
        return ['allowed_variables' => 'array', 'is_active' => 'boolean'];
    }

    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'message_template_favorites');
    }
}
