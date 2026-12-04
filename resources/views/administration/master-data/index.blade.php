@extends('layouts.admin')
@section('title', 'Data Master')
@section('body-page', 'administration-master-data')
@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div><h1 class="h3 mb-1">Data Master</h1><p class="text-body-secondary mb-0">Kelola referensi yang digunakan modul Marketing dan Penerimaan.</p></div>
    <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="{{ route('administration.master-data.import.form', $category) }}"><i class="bi bi-upload me-1" aria-hidden="true"></i>Impor CSV</a>@can('mars.admin.master-data.export')<a class="btn btn-outline-primary" href="{{ route('administration.master-data.export', [$category] + request()->query()) }}"><i class="bi bi-download me-1" aria-hidden="true"></i>Ekspor CSV</a>@endcan<a class="btn btn-primary" href="{{ route('administration.master-data.create', $category) }}"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah {{ $definition['label'] }}</a></div>
</div>
<nav class="mb-4" aria-label="Kategori data master"><div class="nav nav-pills gap-2 flex-wrap">
    @foreach ($categories as $key => $item)
        <a class="nav-link{{ $category === $key ? ' active' : '' }}" href="{{ route('administration.master-data.index', $key) }}" @if ($category === $key) aria-current="page" @endif>{{ $item['label'] }}</a>
    @endforeach
</div></nav>
@if ($errors->has('delete'))<div class="alert alert-warning" role="alert">{{ $errors->first('delete') }}</div>@endif
<section class="card mb-4" aria-labelledby="master-filter-heading"><div class="card-header"><h2 class="h6 mb-0" id="master-filter-heading">Filter {{ $definition['label'] }}</h2></div><div class="card-body">
    <form method="GET" action="{{ route('administration.master-data.index', $category) }}" class="row g-3 align-items-end">
        <div class="col-12 col-md-6"><label class="form-label" for="master-query">Cari</label><input class="form-control" id="master-query" type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Kode, nama, atau kota"></div>
        <div class="col-12 col-md-3"><label class="form-label" for="master-status">Status</label><select class="form-select" id="master-status" name="status"><option value="">Semua</option><option value="active" @selected(($filters['status'] ?? '') === 'active')>Aktif</option><option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Nonaktif</option></select></div>
        <div class="col-auto"><button class="btn btn-primary" type="submit">Terapkan</button></div><div class="col-auto"><a class="btn btn-outline-secondary" href="{{ route('administration.master-data.index', $category) }}">Reset</a></div>
    </form>
</div></section>
<section class="card" aria-labelledby="master-table-heading"><div class="card-header d-flex justify-content-between align-items-center"><h2 class="h6 mb-0" id="master-table-heading">{{ $definition['label'] }}</h2><span class="text-body-secondary">{{ number_format($rows->total()) }} data</span></div><div class="card-body p-0">
    @if ($rows->isEmpty())<p class="text-body-secondary p-4 mb-0">Belum ada data untuk kategori dan filter ini.</p>@else
        <div class="table-responsive"><table class="table table-hover align-middle mb-0"><caption class="visually-hidden">Daftar {{ $definition['label'] }}</caption><thead><tr><th>Kode</th><th>Nama</th>@if ($category === 'schools')<th>Kota</th>@endif @if ($category === 'periods')<th>Tahun</th><th>Rentang</th>@endif @if ($category === 'campaigns')<th>Periode</th><th>Jadwal</th>@endif @if (in_array($category, ['batches', 'targets'], true))<th>Program</th><th>Periode</th>@endif @if ($category === 'targets')<th>Target</th><th>Rentang</th>@endif<th>Status</th><th><span class="visually-hidden">Tindakan</span></th></tr></thead><tbody>
            @foreach ($rows as $row)
                <tr><td><code>{{ $row->code ?? '—' }}</code></td><th scope="row">{{ $row->name }}</th>
                    @if ($category === 'schools')<td>{{ $row->city ?: '—' }}</td>@endif
                    @if ($category === 'periods')<td>{{ $row->year }}</td><td>{{ \Carbon\CarbonImmutable::parse($row->starts_on)->format('d/m/Y') }}–{{ \Carbon\CarbonImmutable::parse($row->ends_on)->format('d/m/Y') }}</td>@endif
                    @if ($category === 'campaigns')<td>{{ $periods[$row->admission_period_id] ?? 'Periode tidak tersedia' }}</td><td>{{ $row->starts_on ? \Carbon\CarbonImmutable::parse($row->starts_on)->format('d/m/Y') : '—' }} – {{ $row->ends_on ? \Carbon\CarbonImmutable::parse($row->ends_on)->format('d/m/Y') : '—' }}</td>@endif
                    @if (in_array($category, ['batches', 'targets'], true))<td>{{ $row->program_name }}</td><td>{{ $row->period_name }}</td>@endif
                    @if ($category === 'targets')<td>{{ $row->target_value }} {{ ['leads' => 'lead', 'applicants' => 'pendaftar', 'registrations' => 'registrasi', 'follow_ups' => 'follow-up selesai'][$row->metric] ?? $row->metric }}</td><td>{{ \Carbon\CarbonImmutable::parse($row->window_starts_on)->format('d/m/Y') }}–{{ \Carbon\CarbonImmutable::parse($row->window_ends_on)->format('d/m/Y') }}</td>@endif
                    <td><span class="badge text-bg-{{ $row->is_active ? 'success' : 'secondary' }}">{{ $row->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                    <td class="text-nowrap"><a class="btn btn-sm btn-outline-primary" href="{{ route('administration.master-data.edit', [$category, $row->id]) }}">Ubah</a>
                        <form method="POST" action="{{ route('administration.master-data.toggle', [$category, $row->id]) }}" class="d-inline">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-secondary" type="submit">{{ $row->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button></form>
                        <form method="POST" action="{{ route('administration.master-data.destroy', [$category, $row->id]) }}" class="d-inline" onsubmit="return confirm('Hapus data master ini?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Hapus</button></form>
                    </td>
                </tr>
            @endforeach
        </tbody></table></div>
        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap p-3"><small class="text-body-secondary">Menampilkan {{ $rows->firstItem() ?? 0 }}–{{ $rows->lastItem() ?? 0 }} dari {{ $rows->total() }} data</small><div class="d-flex gap-2">@if ($rows->previousPageUrl())<a class="btn btn-sm btn-outline-secondary" href="{{ $rows->previousPageUrl() }}">Sebelumnya</a>@endif @if ($rows->nextPageUrl())<a class="btn btn-sm btn-outline-secondary" href="{{ $rows->nextPageUrl() }}">Berikutnya</a>@endif</div></div>
    @endif
</div></section>
@endsection
