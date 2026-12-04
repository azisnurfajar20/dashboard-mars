@extends('layouts.admin')
@section('title', 'Pratinjau Aturan Otomasi')
@section('body-page', 'administration-automation')
@section('content')
<div class="mb-4"><h1 class="h3 mb-1">Pratinjau aturan</h1><p class="text-body-secondary mb-0">Belum ada data yang disimpan.</p></div>
<section class="card mb-4"><div class="card-header"><h2 class="h5 mb-0">{{ $rule->name }}</h2></div><div class="card-body"><dl class="row mb-0"><dt class="col-sm-3">Trigger</dt><dd class="col-sm-9">Manual</dd><dt class="col-sm-3">Aksi</dt><dd class="col-sm-9">Buat tugas follow-up</dd><dt class="col-sm-3">Lead</dt><dd class="col-sm-9">{{ $lead->full_name }}</dd><dt class="col-sm-3">PIC</dt><dd class="col-sm-9">{{ $assignee->name }}</dd><dt class="col-sm-3">Tenggat</dt><dd class="col-sm-9">{{ \Carbon\CarbonImmutable::parse($input['due_at'])->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</dd><dt class="col-sm-3">Status aturan</dt><dd class="col-sm-9">{{ $rule->is_enabled ? 'Aktif' : 'Nonaktif, eksekusi ditolak' }}</dd></dl></div></section>
<div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="{{ route('administration.automation.edit', $rule->id) }}">Kembali</a>
    @if ($rule->is_enabled)
        <form method="POST" action="{{ route('administration.automation.execute', $rule->id) }}">@csrf<input type="hidden" name="lead_id" value="{{ $input['lead_id'] }}"><input type="hidden" name="assigned_user_id" value="{{ $input['assigned_user_id'] }}"><input type="hidden" name="due_at" value="{{ $input['due_at'] }}"><input type="hidden" name="execution_key" value="{{ $idempotencyKey }}"><button class="btn btn-primary" type="submit">Jalankan dan buat tugas</button></form>
    @endif
</div>
@endsection
