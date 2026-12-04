@extends('layouts.admin')
@section('title', 'Detail Log Audit')
@section('body-page', 'administration-audit-log-detail')
@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div><h1 class="h3 mb-1">Detail Log Audit</h1><p class="text-body-secondary mb-0">Catatan bersifat hanya-baca untuk menjaga jejak perubahan.</p></div>
    <a class="btn btn-outline-secondary" href="{{ route('administration.audit-logs.index') }}">Kembali ke Log Audit</a>
</div>
<section class="card mb-4" aria-labelledby="audit-summary-heading">
    <div class="card-header"><h2 class="h6 mb-0" id="audit-summary-heading">Ringkasan aktivitas</h2></div>
    <div class="card-body"><dl class="row mb-0">
        <dt class="col-sm-3">ID audit</dt><dd class="col-sm-9">{{ $log->id }}</dd>
        <dt class="col-sm-3">Waktu</dt><dd class="col-sm-9">{{ \Carbon\CarbonImmutable::parse($log->occurred_at)->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s') }}</dd>
        <dt class="col-sm-3">Pengguna</dt><dd class="col-sm-9">{{ $log->actor_name ?? 'Sistem atau akun dihapus' }}</dd>
        <dt class="col-sm-3">Modul</dt><dd class="col-sm-9">{{ $module }}</dd>
        <dt class="col-sm-3">Aksi</dt><dd class="col-sm-9"><code>{{ $log->action }}</code></dd>
        <dt class="col-sm-3">Record terkait</dt><dd class="col-sm-9">{{ $log->subject_type }} #{{ $log->subject_id }}</dd>
        <dt class="col-sm-3">Request ID</dt><dd class="col-sm-9">{{ $log->request_id ?: '—' }}</dd>
    </dl></div>
</section>
<section class="card" aria-labelledby="audit-values-heading">
    <div class="card-header"><h2 class="h6 mb-0" id="audit-values-heading">Perubahan dan konteks</h2></div>
    <div class="card-body">
        @if (is_array($metadata) && (array_key_exists('before', $metadata) || array_key_exists('after', $metadata)))
            <div class="row g-3">
                @foreach (['before' => 'Sebelum', 'after' => 'Sesudah'] as $key => $label)
                    <div class="col-12 col-lg-6"><h3 class="h6">{{ $label }}</h3><pre class="bg-body-tertiary border rounded p-3 mb-0 text-wrap"><code>{{ json_encode($metadata[$key] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</code></pre></div>
                @endforeach
            </div>
            @if (count(array_diff(array_keys($metadata), ['before', 'after'])) > 0)
                <h3 class="h6 mt-4">Konteks tambahan</h3><pre class="bg-body-tertiary border rounded p-3 mb-0 text-wrap"><code>{{ json_encode(array_diff_key($metadata, ['before' => true, 'after' => true]), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</code></pre>
            @endif
        @else
            <pre class="bg-body-tertiary border rounded p-3 mb-0 text-wrap"><code>{{ json_encode($metadata ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</code></pre>
        @endif
    </div>
</section>
@endsection
