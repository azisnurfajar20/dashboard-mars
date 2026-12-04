@extends('layouts.admin')
@section('title', 'Detail Pengguna')
@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div class="d-flex align-items-center gap-3">@if ($user->profile_photo_path)<img class="rounded-circle" src="{{ Storage::disk('public')->url($user->profile_photo_path) }}" alt="Foto {{ $user->name }}" width="64" height="64">@endif<div><h1 class="h3 mb-1">{{ $user->name }}</h1><p class="text-body-secondary mb-0">Profil pengguna, cakupan organisasi, dan aktivitas terakhir.</p></div></div>
    <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="{{ route('administration.users.index') }}">Kembali</a><a class="btn btn-primary" href="{{ route('administration.users.edit', $user) }}">Kelola pengguna</a></div>
</div>
<div class="row g-4 mb-4">
    <div class="col-12 col-xl-6"><section class="card h-100"><div class="card-header"><h2 class="h6 mb-0">Informasi profil</h2></div><div class="card-body"><dl class="row mb-0">
        @foreach (['Email' => $user->email, 'Username' => $user->username, 'WhatsApp' => $user->phone, 'Jabatan' => $user->job_title, 'Divisi' => $user->division, 'Tim' => $user->team, 'Wilayah kerja' => $user->region, 'Tanggal bergabung' => $user->joined_at?->format('d/m/Y'), 'Dibuat' => $user->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'), 'Diperbarui' => $user->updated_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i')] as $label => $value)
            <dt class="col-sm-4">{{ $label }}</dt><dd class="col-sm-8">{{ $value ?: '—' }}</dd>
        @endforeach
        <dt class="col-sm-4">Status akun</dt><dd class="col-sm-8"><span class="badge text-bg-{{ $user->account_status === 'active' ? 'success' : ($user->account_status === 'suspended' ? 'danger' : 'secondary') }}">{{ $user->account_status }}</span></dd>
        <dt class="col-sm-4">Login terakhir</dt><dd class="col-sm-8">{{ $user->last_login_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? 'Belum tersedia' }}</dd>
    </dl><p class="small text-body-secondary mt-3 mb-0">Riwayat login terperinci belum dicatat oleh sistem.</p></div></section></div>
    <div class="col-12 col-xl-6"><section class="card h-100"><div class="card-header"><h2 class="h6 mb-0">Peran dan izin efektif</h2></div><div class="card-body">
        <p><strong>Peran:</strong> {{ $user->roles->pluck('name')->join(', ') ?: '—' }}</p>
        @if ($permissions->isEmpty())<p class="text-body-secondary mb-0">Peran ini memakai akses legacy berbasis role.</p>@else
            <ul class="list-group list-group-flush">@foreach ($permissions as $permission)<li class="list-group-item px-0"><span>{{ $permission->name }}</span><small class="d-block text-body-secondary">{{ $permission->code }}</small></li>@endforeach</ul>
        @endif
    </div></section></div>
</div>
<div class="row g-4">
    <div class="col-12 col-xl-6"><section class="card h-100"><div class="card-header"><h2 class="h6 mb-0">Lead yang ditangani</h2></div><div class="card-body p-0">@if ($leads->isEmpty())<p class="p-3 mb-0 text-body-secondary">Belum ada lead aktif yang ditugaskan.</p>@else<ul class="list-group list-group-flush">@foreach ($leads as $lead)<li class="list-group-item d-flex justify-content-between gap-3"><span>{{ $lead->full_name }}</span><small class="text-body-secondary">{{ $lead->status }} · {{ \Carbon\CarbonImmutable::parse($lead->created_at)->format('d/m/Y') }}</small></li>@endforeach</ul>@endif</div></section></div>
    <div class="col-12 col-xl-6"><section class="card h-100"><div class="card-header"><h2 class="h6 mb-0">Aktivitas marketing</h2></div><div class="card-body p-0">@if ($activities->isEmpty())<p class="p-3 mb-0 text-body-secondary">Belum ada aktivitas manual yang ditugaskan.</p>@else<ul class="list-group list-group-flush">@foreach ($activities as $activity)<li class="list-group-item d-flex justify-content-between gap-3"><span>{{ $activity->title }}</span><small class="text-body-secondary">{{ $activity->status }} · {{ \Carbon\CarbonImmutable::parse($activity->occurred_at)->format('d/m/Y') }}</small></li>@endforeach</ul>@endif</div></section></div>
    <div class="col-12"><section class="card"><div class="card-header"><h2 class="h6 mb-0">Riwayat audit terakhir</h2></div><div class="card-body p-0">@if ($history->isEmpty())<p class="p-3 mb-0 text-body-secondary">Belum ada aktivitas audit terkait.</p>@else<div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>Waktu</th><th>Aksi</th><th>Record</th></tr></thead><tbody>@foreach ($history as $entry)<tr><td>{{ \Carbon\CarbonImmutable::parse($entry->occurred_at)->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td><td><code>{{ $entry->action }}</code></td><td>{{ $entry->subject_type }} #{{ $entry->subject_id }}</td></tr>@endforeach</tbody></table></div>@endif</div></section></div>
</div>
@endsection
