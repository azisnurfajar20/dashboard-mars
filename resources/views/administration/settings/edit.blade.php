@extends('layouts.admin')
@section('title', 'Pengaturan')
@section('content')
<div class="mb-4"><h1 class="h3 mb-1">Pengaturan</h1><p class="text-body-secondary mb-0">Identitas lembaga dan tautan yang dipakai pada komunikasi Penerimaan.</p></div>
@if ($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="card"><div class="card-body"><form method="POST" action="{{ route('administration.settings.update') }}" class="row g-3">@csrf @method('PUT')
    <div class="col-12 col-lg-6"><label class="form-label" for="organization-name">Nama lembaga</label><input class="form-control" id="organization-name" name="organization_name" maxlength="120" value="{{ old('organization_name', $settings['general.organization_name']) }}" required></div>
    <div class="col-12 col-lg-6"><label class="form-label" for="registration-url">Tautan pendaftaran</label><input class="form-control" type="url" id="registration-url" name="registration_url" maxlength="2048" value="{{ old('registration_url', $settings['marketing.registration_url']) }}"></div>
    <div class="col-12 col-lg-6"><label class="form-label" for="group-url">Tautan grup peserta</label><input class="form-control" type="url" id="group-url" name="group_url" maxlength="2048" value="{{ old('group_url', $settings['marketing.group_url']) }}"></div>
    <div class="col-12 col-lg-6"><label class="form-label" for="follow-up-interval">Jeda tindak lanjut awal (hari)</label><input class="form-control" type="number" id="follow-up-interval" name="default_follow_up_interval_days" min="1" max="90" value="{{ old('default_follow_up_interval_days', $settings['marketing.default_follow_up_interval_days']) }}" required><small class="form-text">Dipakai saat sistem membuat tugas awal untuk lead baru.</small></div>
    <div class="col-12 col-lg-6"><label class="form-label" for="default-lead-priority">Prioritas lead baru</label><select class="form-select" id="default-lead-priority" name="default_lead_priority" required>@foreach (['hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold'] as $value => $label)<option value="{{ $value }}" @selected(old('default_lead_priority', $settings['marketing.default_lead_priority']) === $value)>{{ $label }}</option>@endforeach</select><small class="form-text">Dipakai jika lead baru tidak mengirim prioritas sendiri.</small></div>
    <div class="col-12 col-lg-6"><label class="form-label" for="default-lead-source">Sumber lead default</label><select class="form-select" id="default-lead-source" name="default_lead_source_id"><option value="">Tidak ditetapkan</option>@foreach ($sources as $id => $label)<option value="{{ $id }}" @selected((string) old('default_lead_source_id', $settings['marketing.default_lead_source_id']) === (string) $id)>{{ $label }}</option>@endforeach</select><small class="form-text">Pilihan ini hanya berisi sumber yang masih aktif.</small></div>
    <div class="col-12 col-lg-6"><label class="form-label" for="default-period">Periode penerimaan default</label><select class="form-select" id="default-period" name="default_period_id"><option value="">Tidak ditetapkan</option>@foreach ($periods as $id => $label)<option value="{{ $id }}" @selected((string) old('default_period_id', $settings['admission.default_period_id']) === (string) $id)>{{ $label }}</option>@endforeach</select><small class="form-text">Menjadi pilihan awal saat menambahkan lead. Daftar hanya memuat periode aktif.</small></div>
    <div class="col-12"><button class="btn btn-primary" type="submit">Simpan pengaturan</button></div>
</form></div></section>
<section class="card mt-4"><div class="card-header"><h2 class="h6 mb-0">Informasi sistem</h2></div><div class="card-body"><dl class="row mb-0">
    <dt class="col-sm-4">Environment</dt><dd class="col-sm-8">{{ app()->environment() }}</dd>
    <dt class="col-sm-4">Timezone aplikasi</dt><dd class="col-sm-8">{{ config('app.timezone') }} (jadwal otomasi menggunakan Asia/Jakarta)</dd>
    <dt class="col-sm-4">Scheduler</dt><dd class="col-sm-8">Event terdaftar; proses cron pada hosting tidak dapat dipastikan dari aplikasi.</dd>
    <dt class="col-sm-4">Queue worker</dt><dd class="col-sm-8">Tidak diverifikasi dari aplikasi.</dd>
    <dt class="col-sm-4">Eksekusi otomasi terakhir yang sukses</dt><dd class="col-sm-8">{{ $lastAutomation ? \Carbon\CarbonImmutable::parse($lastAutomation)->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s') : 'Belum ada' }}</dd>
    <dt class="col-sm-4">Penyimpanan aplikasi</dt><dd class="col-sm-8">{{ $storageWritable ? 'Dapat ditulis' : 'Tidak dapat ditulis' }}</dd>
</dl></div></section>
@endsection
