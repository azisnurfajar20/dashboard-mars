@extends('layouts.admin')
@section('title', ($row ? 'Ubah ' : 'Tambah ').$definition['label'])
@section('body-page', 'administration-master-data')
@section('content')
<div class="mb-4"><h1 class="h3 mb-1">{{ $row ? 'Ubah ' : 'Tambah ' }}{{ $definition['label'] }}</h1><p class="text-body-secondary mb-0">Perubahan akan digunakan pada transaksi baru di modul terkait.</p></div>
@if ($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="card"><div class="card-body"><form method="POST" action="{{ $row ? route('administration.master-data.update', [$category, $row->id]) : route('administration.master-data.store', $category) }}" class="row g-3">
    @csrf @if ($row) @method('PUT') @endif
    @if ($category === 'campaigns')
        <div class="col-12 col-md-6"><label class="form-label" for="master-period">Periode penerimaan</label><select class="form-select" id="master-period" name="admission_period_id" required><option value="">Pilih periode</option>@foreach ($periods as $id => $name)<option value="{{ $id }}" @selected((string) old('admission_period_id', $row?->admission_period_id) === (string) $id)>{{ $name }}</option>@endforeach</select></div>
    @endif
    @if (in_array($category, ['batches', 'targets'], true))
        <div class="col-12 col-md-6"><label class="form-label" for="master-period">Periode penerimaan</label><select class="form-select" id="master-period" name="admission_period_id" required><option value="">Pilih periode aktif</option>@foreach ($periods as $id => $name)<option value="{{ $id }}" @selected((string) old('admission_period_id', $row?->admission_period_id) === (string) $id)>{{ $name }}</option>@endforeach</select></div>
        <div class="col-12 col-md-6"><label class="form-label" for="master-program">Program</label><select class="form-select" id="master-program" name="program_id" required><option value="">Pilih program aktif</option>@foreach ($programs as $id => $name)<option value="{{ $id }}" @selected((string) old('program_id', $row?->program_id) === (string) $id)>{{ $name }}</option>@endforeach</select></div>
    @endif
    @if ($category === 'schools')
        <div class="col-12 col-md-6"><label class="form-label" for="master-code">Kode (opsional)</label><input class="form-control" id="master-code" name="code" value="{{ old('code', $row?->code) }}" maxlength="32"></div>
        <div class="col-12 col-md-6"><label class="form-label" for="master-name">Nama sekolah</label><input class="form-control" id="master-name" name="name" value="{{ old('name', $row?->name) }}" maxlength="180" required></div>
        <div class="col-12 col-md-6"><label class="form-label" for="master-city">Kota</label><input class="form-control" id="master-city" name="city" value="{{ old('city', $row?->city) }}" maxlength="120"></div>
    @elseif ($category === 'programs' || $category === 'sources' || $category === 'content-categories')
        <div class="col-12 col-md-6"><label class="form-label" for="master-code">Kode</label><input class="form-control" id="master-code" name="code" value="{{ old('code', $row?->code) }}" maxlength="{{ $category === 'programs' ? 32 : ($category === 'sources' ? 40 : 50) }}" required></div>
        <div class="col-12 col-md-6"><label class="form-label" for="master-name">Nama</label><input class="form-control" id="master-name" name="name" value="{{ old('name', $row?->name) }}" maxlength="{{ $category === 'programs' ? 120 : 100 }}" required></div>
    @elseif ($category === 'periods')
        <div class="col-12 col-md-6"><label class="form-label" for="master-code">Kode</label><input class="form-control" id="master-code" name="code" value="{{ old('code', $row?->code) }}" maxlength="32" required></div>
        <div class="col-12 col-md-6"><label class="form-label" for="master-name">Nama periode</label><input class="form-control" id="master-name" name="name" value="{{ old('name', $row?->name) }}" maxlength="120" required></div>
        <div class="col-12 col-md-4"><label class="form-label" for="master-year">Tahun</label><input class="form-control" type="number" id="master-year" name="year" min="2000" max="2200" value="{{ old('year', $row?->year) }}" required></div>
        <div class="col-12 col-md-4"><label class="form-label" for="master-start">Tanggal mulai</label><input class="form-control" type="date" id="master-start" name="starts_on" value="{{ old('starts_on', $row?->starts_on) }}" required></div>
        <div class="col-12 col-md-4"><label class="form-label" for="master-end">Tanggal selesai</label><input class="form-control" type="date" id="master-end" name="ends_on" value="{{ old('ends_on', $row?->ends_on) }}" required></div>
    @elseif ($category === 'campaigns')
        <div class="col-12 col-md-6"><label class="form-label" for="master-code">Kode</label><input class="form-control" id="master-code" name="code" value="{{ old('code', $row?->code) }}" maxlength="40" required></div>
        <div class="col-12 col-md-6"><label class="form-label" for="master-name">Nama kampanye</label><input class="form-control" id="master-name" name="name" value="{{ old('name', $row?->name) }}" maxlength="150" required></div>
        <div class="col-12 col-md-6"><label class="form-label" for="master-start">Tanggal mulai</label><input class="form-control" type="date" id="master-start" name="starts_on" value="{{ old('starts_on', $row?->starts_on) }}"></div>
        <div class="col-12 col-md-6"><label class="form-label" for="master-end">Tanggal selesai</label><input class="form-control" type="date" id="master-end" name="ends_on" value="{{ old('ends_on', $row?->ends_on) }}"></div>
    @elseif ($category === 'batches')
        <div class="col-12 col-md-6"><label class="form-label" for="master-name">Nama batch</label><input class="form-control" id="master-name" name="name" value="{{ old('name', $row?->name) }}" maxlength="100" required></div>
        <div class="col-12 col-md-6"><label class="form-label" for="master-capacity">Kapasitas</label><input class="form-control" type="number" id="master-capacity" name="capacity" min="1" max="65535" value="{{ old('capacity', $row?->capacity) }}"><small class="form-text">Kosongkan jika kapasitas belum ditetapkan.</small></div>
    @elseif ($category === 'targets')
        <div class="col-12 col-md-6"><label class="form-label" for="target-metric">Indikator target</label><select class="form-select" id="target-metric" name="metric" required>@foreach (['leads' => 'Lead', 'applicants' => 'Pendaftar', 'registrations' => 'Registrasi', 'follow_ups' => 'Follow-up selesai'] as $metric => $label)<option value="{{ $metric }}" @selected(old('metric', $row?->metric) === $metric)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-12 col-md-6"><label class="form-label" for="target-value">Jumlah target</label><input class="form-control" type="number" id="target-value" name="target_value" min="1" max="4294967295" value="{{ old('target_value', $row?->target_value) }}" required></div>
        <div class="col-12 col-md-6"><label class="form-label" for="target-start">Awal periode target</label><input class="form-control" type="date" id="target-start" name="window_starts_on" value="{{ old('window_starts_on', $row?->window_starts_on) }}" required></div>
        <div class="col-12 col-md-6"><label class="form-label" for="target-end">Akhir periode target</label><input class="form-control" type="date" id="target-end" name="window_ends_on" value="{{ old('window_ends_on', $row?->window_ends_on) }}" required></div>
    @endif
    <div class="col-12 col-md-6"><label class="form-label" for="master-active">Status</label><select class="form-select" id="master-active" name="is_active" required><option value="1" @selected((string) old('is_active', (string) ($row?->is_active ?? '1')) === '1')>Aktif</option><option value="0" @selected((string) old('is_active', (string) ($row?->is_active ?? '1')) === '0')>Nonaktif</option></select></div>
    <div class="col-12 d-flex gap-2 mt-4"><button class="btn btn-primary" type="submit">Simpan</button><a class="btn btn-outline-secondary" href="{{ route('administration.master-data.index', $category) }}">Batal</a></div>
</form></div></section>
@endsection
