@extends('layouts.admin')
@section('title', $activity ? 'Edit aktivitas' : 'Catat aktivitas')
@section('body-page', 'monitoring-activities')
@section('content')
@php
    $editing = (bool) ($activity?->exists ?? false);
    $occurredValue = old('occurred_at', $activity?->occurred_at
        ? \Carbon\CarbonImmutable::parse($activity->occurred_at)->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i')
        : now('Asia/Jakarta')->format('Y-m-d\TH:i'));
@endphp
<div class="mb-4"><h1 class="h3 mb-1">{{ $editing ? 'Edit aktivitas' : 'Catat aktivitas' }}</h1><p class="text-body-secondary mb-0">Catat kegiatan yang belum tercakup oleh modul lain. Aktivitas sumber tetap diperbarui dari modul asal.</p></div>
@if ($errors->any())<div class="alert alert-danger" role="alert"><p class="fw-semibold mb-1">Periksa kembali data aktivitas.</p><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@if (($editing && ! ($canEditActivity ?? false)) || (! $editing && ! ($canCreateActivity ?? false)))<div class="alert alert-warning" role="status">Akses pencatatan atau perubahan aktivitas ini tidak tersedia.</div>@else
<section class="card"><div class="card-body">
    <form method="POST" action="{{ $editing ? route('monitoring.activities.update', $activity->id) : route('monitoring.activities.store') }}" enctype="multipart/form-data" class="row g-3">
        @csrf @if($editing) @method('PUT') @endif
        <div class="col-12 col-lg-8"><label class="form-label" for="activity-title">Judul aktivitas <span class="text-danger" aria-hidden="true">*</span></label><input class="form-control" id="activity-title" name="title" value="{{ old('title', $activity?->title) }}" maxlength="180" required></div>
        <div class="col-12 col-sm-6 col-lg-4"><label class="form-label" for="activity-category">Jenis aktivitas <span class="text-danger" aria-hidden="true">*</span></label><select class="form-select" id="activity-category" name="category" required><option value="">Pilih jenis</option>@foreach (($options['types'] ?? []) as $value => $label)<option value="{{ $value }}" @selected(old('category', $activity?->category) === $value)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-12 col-sm-6 col-lg-4"><label class="form-label" for="activity-occurred-at">Tanggal dan waktu (WIB) <span class="text-danger" aria-hidden="true">*</span></label><input class="form-control" type="datetime-local" id="activity-occurred-at" name="occurred_at" value="{{ $occurredValue }}" required></div>
        <div class="col-12 col-sm-6 col-lg-4">
            <label class="form-label" for="activity-pic">Marketing PIC</label>
            <select class="form-select" id="activity-pic" name="assigned_user_id">
                <option value="">Belum ditentukan</option>
                @foreach (($options['users'] ?? []) as $id => $name)
                    <option value="{{ $id }}" @selected((string) old('assigned_user_id', $activity?->assigned_user_id ?? auth()->id()) === (string) $id)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-sm-6 col-lg-4">
            <label class="form-label" for="activity-school">Sekolah</label>
            <select class="form-select" id="activity-school" name="school_id">
                <option value="">Tidak terkait sekolah</option>
                @foreach (($options['schools'] ?? []) as $id => $name)
                    <option value="{{ $id }}" @selected((string) old('school_id', $activity?->school_id) === (string) $id)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12"><label class="form-label" for="activity-description">Deskripsi</label><textarea class="form-control" id="activity-description" name="description" rows="3" maxlength="4000">{{ old('description', $activity?->description) }}</textarea></div>
        <div class="col-12 col-md-6"><label class="form-label" for="activity-audience">Target audiens</label><input class="form-control" id="activity-audience" name="target_audience" value="{{ old('target_audience', $activity?->target_audience) }}" maxlength="180"></div>
        <div class="col-12 col-md-6"><label class="form-label" for="activity-participants">Jumlah peserta</label><input class="form-control" type="number" min="0" step="1" id="activity-participants" name="participant_count" value="{{ old('participant_count', $activity?->participant_count) }}"></div>
        <div class="col-12 col-md-6"><label class="form-label" for="activity-status">Status</label><select class="form-select" id="activity-status" name="status">@foreach (($options['statuses'] ?? []) as $value => $label)@if($value !== 'overdue')<option value="{{ $value }}" @selected(old('status', $activity?->status ?? 'planned') === $value)>{{ $label }}</option>@endif @endforeach</select></div>
        <div class="col-12 col-md-6"><label class="form-label" for="activity-result">Hasil aktivitas</label><input class="form-control" id="activity-result" name="result" value="{{ old('result', $activity?->result) }}" maxlength="1000"></div>
        <div class="col-12"><label class="form-label" for="activity-notes">Catatan dan kendala</label><textarea class="form-control" id="activity-notes" name="notes" rows="3" maxlength="4000">{{ old('notes', $activity?->notes) }}</textarea></div>
        <div class="col-12"><label class="form-label" for="activity-attachment">Dokumentasi (maks. 10 MB)</label><input class="form-control" type="file" id="activity-attachment" name="attachment" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx,.xls,.xlsx" aria-describedby="activity-attachment-help"><div class="form-text" id="activity-attachment-help">Berkas disimpan privat dan hanya dapat diakses oleh pengguna yang berwenang.@if ($editing && $activity->documentation_path) Dokumentasi yang sudah ada akan dipertahankan jika berkas baru tidak dipilih.@endif</div></div>
        <div class="col-12 d-flex flex-wrap gap-2 mt-4"><button class="btn btn-primary" type="submit">{{ $editing ? 'Simpan perubahan' : 'Simpan aktivitas' }}</button><a class="btn btn-outline-secondary" href="{{ route('monitoring.activities.index') }}">Batal</a></div>
    </form>
</div></section>
@endif
@endsection
