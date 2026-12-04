@extends('layouts.admin')
@section('title', 'Aturan Otomasi')
@section('body-page', 'administration-automation')
@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div><h1 class="h3 mb-1">Aturan Otomasi</h1><p class="text-body-secondary mb-0">Aturan manual dan pengingat terjadwal untuk Marketing serta Penerimaan. Setiap eksekusi dicatat.</p></div>
    <a class="btn btn-primary" href="{{ route('administration.automation.create') }}"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Buat aturan</a>
</div>
<section class="card mb-4" aria-labelledby="automation-filter-heading"><div class="card-header"><h2 class="h6 mb-0" id="automation-filter-heading">Cari aturan</h2></div><div class="card-body">
    <form method="GET" action="{{ route('administration.automation.index') }}" class="row g-3 align-items-end">
        <div class="col-12 col-md-6"><label class="form-label" for="automation-query">Nama atau kode</label><input class="form-control" id="automation-query" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120"></div>
        <div class="col-12 col-md-3"><label class="form-label" for="automation-status">Status</label><select class="form-select" id="automation-status" name="status"><option value="">Semua</option><option value="enabled" @selected(($filters['status'] ?? '') === 'enabled')>Aktif</option><option value="disabled" @selected(($filters['status'] ?? '') === 'disabled')>Nonaktif</option></select></div>
        <div class="col-auto"><button class="btn btn-primary" type="submit">Terapkan</button><a class="btn btn-outline-secondary" href="{{ route('administration.automation.index') }}">Reset</a></div>
    </form>
</div></section>
<section class="card" aria-labelledby="automation-list-heading"><div class="card-header"><h2 class="h6 mb-0" id="automation-list-heading">Daftar aturan</h2></div><div class="card-body p-0">
    @if ($rules->isEmpty())<p class="text-body-secondary p-4 mb-0">Belum ada aturan otomasi.</p>@else
        <div class="table-responsive"><table class="table table-hover align-middle mb-0"><caption class="visually-hidden">Daftar aturan otomasi</caption><thead><tr><th>Kode</th><th>Nama</th><th>Trigger</th><th>Aksi</th><th>Status</th><th>Eksekusi terakhir</th><th>Jumlah eksekusi</th><th>Tindakan</th></tr></thead><tbody>
            @foreach ($rules as $rule)
                @php $configuration = json_decode($rule->configuration, true) ?: []; @endphp
                @php $triggers = ['manual' => 'Manual', 'overdue_follow_up' => 'Follow-up terlambat', 'interview_reminder' => 'Pengingat wawancara', 'registration_reminder' => 'Pengingat registrasi', 'content_reminder' => 'Pengingat konten', 'selection_follow_up' => 'Tindak lanjut seleksi', 'payment_reminder' => 'Pengingat cicilan', 'overdue_payment_reminder' => 'Pengingat cicilan terlambat']; @endphp
                <tr><td><code>{{ $rule->code }}</code></td><th scope="row">{{ $rule->name }}</th><td>{{ $triggers[$configuration['trigger'] ?? 'manual'] ?? 'Tidak dikenal' }}</td><td>{{ ($configuration['action'] ?? '') === 'create_internal_reminder' ? 'Pengingat internal' : 'Tugas follow-up' }}</td><td><span class="badge text-bg-{{ $rule->is_enabled ? 'success' : 'secondary' }}">{{ $rule->is_enabled ? 'Aktif' : 'Nonaktif' }}</span></td><td>{{ $rule->last_status ?? 'Belum pernah' }}</td><td>{{ number_format($rule->runs_count) }}</td><td class="text-nowrap">
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('administration.automation.edit', $rule->id) }}">Buka</a>
                    <form method="POST" action="{{ route('administration.automation.toggle', $rule->id) }}" class="d-inline">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-secondary" type="submit">{{ $rule->is_enabled ? 'Nonaktifkan' : 'Aktifkan' }}</button></form>
                    <form method="POST" action="{{ route('administration.automation.duplicate', $rule->id) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Duplikat</button></form>
                </td></tr>
            @endforeach
        </tbody></table></div>
        <div class="p-3">{{ $rules->links() }}</div>
    @endif
</div></section>
@endsection
