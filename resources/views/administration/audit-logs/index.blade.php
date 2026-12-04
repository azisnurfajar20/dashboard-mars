@extends('layouts.admin')
@section('title', 'Log Audit')
@section('body-page', 'administration-audit-logs')
@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div><h1 class="h3 mb-1">Log Audit</h1><p class="text-body-secondary mb-0">Riwayat perubahan yang dicatat oleh sistem.</p></div>
    @can('mars.admin.audit.export')<a class="btn btn-outline-primary" href="{{ route('administration.audit-logs.export', request()->query()) }}"><i class="bi bi-download me-1" aria-hidden="true"></i>Ekspor CSV</a>@endcan
</div>
<section class="card mb-4" aria-labelledby="audit-filter-heading">
    <div class="card-header"><h2 class="h6 mb-0" id="audit-filter-heading">Filter log</h2></div>
    <div class="card-body">
        <form method="GET" action="{{ route('administration.audit-logs.index') }}" class="row g-3 align-items-end">
            <div class="col-12 col-md-3"><label class="form-label" for="audit-query">Cari</label><input class="form-control" id="audit-query" type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Aksi, pengguna, atau record"></div>
            <div class="col-6 col-md-2"><label class="form-label" for="audit-module">Modul</label><select class="form-select" id="audit-module" name="module"><option value="">Semua modul</option>@foreach ($modules as $key => $label)<option value="{{ $key }}" @selected(($filters['module'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-6 col-md-2"><label class="form-label" for="audit-action">Aksi</label><select class="form-select" id="audit-action" name="action"><option value="">Semua aksi</option>@foreach ($actions as $action)<option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ $action }}</option>@endforeach</select></div>
            <div class="col-12 col-md-2"><label class="form-label" for="audit-actor">Pengguna</label><select class="form-select" id="audit-actor" name="actor"><option value="">Semua pengguna</option>@foreach ($actors as $id => $name)<option value="{{ $id }}" @selected((string) ($filters['actor'] ?? '') === (string) $id)>{{ $name }}</option>@endforeach</select></div>
            <div class="col-6 col-md-1"><label class="form-label" for="audit-from">Dari</label><input class="form-control" id="audit-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></div>
            <div class="col-6 col-md-1"><label class="form-label" for="audit-to">Sampai</label><input class="form-control" id="audit-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}"></div>
            <div class="col-auto"><button class="btn btn-primary" type="submit">Terapkan</button></div>
            <div class="col-auto"><a class="btn btn-outline-secondary" href="{{ route('administration.audit-logs.index') }}">Reset</a></div>
        </form>
    </div>
</section>
<section class="card" aria-labelledby="audit-table-heading">
    <div class="card-header d-flex justify-content-between align-items-center"><h2 class="h6 mb-0" id="audit-table-heading">Riwayat perubahan</h2><span class="text-body-secondary">{{ number_format($logs->total()) }} catatan</span></div>
    <div class="card-body p-0">
        @if ($logs->isEmpty())
            <p class="text-body-secondary p-4 mb-0">Belum ada catatan yang cocok dengan filter ini.</p>
        @else
            <div class="table-responsive"><table class="table table-hover align-middle mb-0"><caption class="visually-hidden">Daftar log audit</caption><thead><tr><th>Waktu</th><th>Pengguna</th><th>Modul</th><th>Aksi</th><th>Jenis record</th><th>ID record</th><th>Request</th></tr></thead><tbody>
                @foreach ($logs as $log)
                    <tr><td class="text-nowrap"><a href="{{ route('administration.audit-logs.show', $log->id) }}">{{ \Carbon\CarbonImmutable::parse($log->occurred_at)->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s') }}</a></td><td>{{ $log->actor_name ?? 'Sistem atau akun dihapus' }}</td><td>{{ $log->module }}</td><td><code>{{ $log->action }}</code></td><td>{{ $log->subject_type }}</td><td>{{ $log->subject_id }}</td><td>{{ $log->request_id ?: '—' }}</td></tr>
                @endforeach
            </tbody></table></div>
            <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap p-3"><small class="text-body-secondary">Menampilkan {{ $logs->firstItem() ?? 0 }}–{{ $logs->lastItem() ?? 0 }} dari {{ $logs->total() }} catatan</small><div class="d-flex gap-2">@if ($logs->previousPageUrl())<a class="btn btn-sm btn-outline-secondary" href="{{ $logs->previousPageUrl() }}">Sebelumnya</a>@endif @if ($logs->nextPageUrl())<a class="btn btn-sm btn-outline-secondary" href="{{ $logs->nextPageUrl() }}">Berikutnya</a>@endif</div></div>
        @endif
    </div>
</section>
@endsection
