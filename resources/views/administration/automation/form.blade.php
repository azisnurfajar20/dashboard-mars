@extends('layouts.admin')
@section('title', $rule ? 'Edit Aturan Otomasi' : 'Buat Aturan Otomasi')
@section('body-page', 'administration-automation')
@section('content')
<div class="mb-4"><h1 class="h3 mb-1">{{ $rule ? 'Edit aturan otomasi' : 'Buat aturan otomasi' }}</h1><p class="text-body-secondary mb-0">Aksi aman yang tersedia membuat tugas follow-up dan mencatat setiap eksekusi.</p></div>
@if ($errors->any())<div class="alert alert-danger" role="alert"><p class="fw-semibold mb-1">Periksa kembali data aturan.</p><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="card mb-4"><div class="card-body">
    <form method="POST" action="{{ $rule ? route('administration.automation.update', $rule->id) : route('administration.automation.store') }}" class="row g-3">
        @csrf @if ($rule) @method('PUT') @endif
        <div class="col-12 col-md-4"><label class="form-label" for="automation-code">Kode aturan</label><input class="form-control" id="automation-code" name="code" value="{{ old('code', $rule->code ?? '') }}" maxlength="64" required></div>
        <div class="col-12 col-md-5"><label class="form-label" for="automation-name">Nama aturan</label><input class="form-control" id="automation-name" name="name" value="{{ old('name', $rule->name ?? '') }}" maxlength="150" required></div>
        <div class="col-12 col-md-4"><label class="form-label" for="automation-trigger">Trigger</label><select class="form-select" id="automation-trigger" name="trigger" required>@foreach (['manual' => 'Manual', 'overdue_follow_up' => 'Follow-up terlambat', 'interview_reminder' => 'Wawancara mendekati jadwal', 'registration_reminder' => 'Tenggat registrasi mendekat', 'content_reminder' => 'Konten mendekati jadwal', 'selection_follow_up' => 'Seleksi disetujui', 'payment_reminder' => 'Cicilan mendekati jatuh tempo', 'overdue_payment_reminder' => 'Cicilan terlambat'] as $value => $label)<option value="{{ $value }}" @selected(old('trigger', $rule->configuration['trigger'] ?? 'manual') === $value)>{{ $label }}</option>@endforeach</select><small class="form-text">Trigger terjadwal diperiksa setiap jam Asia/Jakarta. Hosting harus menjalankan scheduler Laravel.</small></div>
        <div class="col-12 col-md-4"><label class="form-label" for="automation-action">Aksi</label><select class="form-select" id="automation-action" name="action" required><option value="create_follow_up_task" @selected(old('action', $rule->configuration['action'] ?? 'create_follow_up_task') === 'create_follow_up_task')>Buat tugas follow-up</option><option value="create_internal_reminder" @selected(old('action', $rule->configuration['action'] ?? '') === 'create_internal_reminder')>Buat pengingat internal (terjadwal)</option></select></div>
        <div class="col-12 col-md-4"><label class="form-label" for="automation-interval">Jendela pengingat (hari)</label><input class="form-control" type="number" id="automation-interval" name="interval_days" min="1" max="90" value="{{ old('interval_days', $rule->configuration['interval_days'] ?? 1) }}"><small class="form-text">Digunakan oleh trigger terjadwal.</small></div>
        <div class="col-12"><button class="btn btn-primary" type="submit">{{ $rule ? 'Simpan perubahan' : 'Buat aturan' }}</button><a class="btn btn-outline-secondary" href="{{ route('administration.automation.index') }}">Kembali</a></div>
    </form>
</div></section>
@if ($rule && ($rule->configuration['trigger'] ?? 'manual') === 'manual')
<section class="card mb-4"><div class="card-header"><h2 class="h6 mb-0">Pratinjau dan eksekusi</h2></div><div class="card-body">
    <p class="text-body-secondary">Pilih lead, PIC, dan tenggat. Pratinjau tidak menyimpan data. Eksekusi tersedia setelah aturan diaktifkan.</p>
    <form method="POST" action="{{ route('administration.automation.dry-run', $rule->id) }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-12 col-md-4"><label class="form-label" for="automation-lead">Lead</label><select class="form-select" id="automation-lead" name="lead_id" required><option value="">Pilih lead</option>@foreach ($leads as $lead)<option value="{{ $lead->id }}">{{ $lead->full_name }}</option>@endforeach</select></div>
        <div class="col-12 col-md-4"><label class="form-label" for="automation-assignee">PIC</label><select class="form-select" id="automation-assignee" name="assigned_user_id" required><option value="">Pilih PIC</option>@foreach ($assignees as $assignee)<option value="{{ $assignee->id }}">{{ $assignee->name }}</option>@endforeach</select></div>
        <div class="col-12 col-md-3"><label class="form-label" for="automation-due">Tenggat</label><input class="form-control" id="automation-due" type="datetime-local" name="due_at" required></div>
        <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Pratinjau</button></div>
    </form>
</div></section>
@endif
@if ($rule && ($rule->configuration['trigger'] ?? 'manual') !== 'manual')
<div class="alert alert-info" role="status">Aturan ini dijalankan scheduler setiap jam. Hosting harus menjalankan scheduler Laravel. Setiap record hanya menghasilkan satu pengingat per aturan; percobaan gagal dibatasi hingga tiga kali.</div>
@endif
@if ($rule)
<section class="card"><div class="card-header"><h2 class="h6 mb-0">Riwayat eksekusi</h2></div><div class="card-body p-0">
    @if ($logs->isEmpty())<p class="text-body-secondary p-4 mb-0">Belum ada eksekusi.</p>@else
        <div class="table-responsive"><table class="table table-hover align-middle mb-0"><caption class="visually-hidden">Riwayat eksekusi aturan</caption><thead><tr><th>Waktu</th><th>Versi</th><th>Status</th><th>Percobaan</th><th>Konteks</th><th>Pesan kesalahan</th><th>Token eksekusi</th></tr></thead><tbody>@foreach ($logs as $log)<tr><td>{{ \Carbon\CarbonImmutable::parse($log->executed_at)->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s') }}</td><td>{{ $log->rule_version }}</td><td>{{ ucfirst($log->status) }}</td><td>{{ $log->retry_count }}</td><td>{{ $log->context }}</td><td>{{ $log->error_message ?: '—' }}</td><td><code>{{ $log->execution_key }}</code></td></tr>@endforeach</tbody></table></div>
    @endif
</div></section>
@endif
@endsection
