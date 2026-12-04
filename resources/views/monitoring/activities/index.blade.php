@extends('layouts.admin')
@section('title', 'Laporan Aktivitas')
@section('body-page', 'monitoring-activities')
@section('content')
@php
    $periodLinks = ['daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan', 'outreach' => 'Sosialisasi & kunjungan', 'individual' => 'Perorangan'];
    $statusTone = ['planned' => 'secondary', 'in_progress' => 'primary', 'completed' => 'success', 'postponed' => 'warning', 'cancelled' => 'dark', 'overdue' => 'danger'];
    $optionKeys = ['pic' => 'users', 'school' => 'schools', 'program' => 'programs', 'type' => 'types', 'status' => 'statuses'];
    $reportHeading = $periodLinks[$filters['report'] ?? ''] ?? 'Aktivitas';
    $performance = collect($performance ?? []);
@endphp
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div><h1 class="h3 mb-1">Laporan Aktivitas</h1><p class="text-body-secondary mb-0">Aktivitas terpadu Marketing dan Penerimaan · WIB</p></div>
    <div class="d-flex flex-wrap gap-2">
        @if ($canCreateActivity ?? false)<a class="btn btn-primary" href="{{ route('monitoring.activities.create') }}"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Catat aktivitas</a>@endif
        @if ($canExportActivities ?? false)
            <div class="d-flex flex-wrap gap-2" role="group" aria-label="Ekspor laporan aktivitas">
                @foreach (['csv' => 'CSV', 'xlsx' => 'Excel', 'pdf' => 'PDF'] as $format => $label)
                    <a class="btn btn-outline-secondary" href="{{ route('monitoring.activities.export', array_merge(request()->query(), ['format' => $format])) }}">{{ $label }}</a>
                @endforeach
            </div>
        @endif
    </div>
</div>

<nav class="mb-4" aria-label="Jenis laporan aktivitas"><div class="nav nav-pills gap-2 flex-wrap">
    @foreach ($periodLinks as $period => $label)
        <a class="nav-link{{ ($filters['report'] ?? '') === $period ? ' active' : '' }}" href="{{ route('monitoring.activities.index', array_filter(array_merge($filters, ['report' => $period]), fn ($value) => $value !== null && $value !== '')) }}" @if (($filters['report'] ?? '') === $period) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</div></nav>

<section class="card mb-4" aria-labelledby="activity-filter-heading"><div class="card-header"><h2 class="h6 mb-0" id="activity-filter-heading">Filter aktivitas</h2></div><div class="card-body">
    <form method="GET" action="{{ route('monitoring.activities.index') }}" class="row g-3 align-items-end">
        @foreach (['from' => 'Dari tanggal', 'to' => 'Sampai tanggal'] as $key => $label)<div class="col-12 col-sm-6 col-xl-2"><label class="form-label" for="activity-{{ $key }}">{{ $label }}</label><input class="form-control" type="date" id="activity-{{ $key }}" name="{{ $key }}" value="{{ $filters[$key] ?? '' }}"></div>@endforeach
        <input type="hidden" name="report" value="{{ $filters['report'] ?? '' }}">
        <div class="col-12 col-sm-6 col-xl-2"><label class="form-label" for="activity-query">Cari aktivitas</label><input class="form-control" id="activity-query" type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Judul, PIC, sekolah..."></div>
        @foreach (['pic' => 'Marketing PIC', 'school' => 'Sekolah', 'program' => 'Program', 'type' => 'Jenis aktivitas', 'status' => 'Status'] as $key => $label)
            <div class="col-12 col-sm-6 col-xl-2">
                <label class="form-label" for="activity-{{ $key }}">{{ $label }}</label>
                <select class="form-select" id="activity-{{ $key }}" name="{{ $key }}">
                    <option value="">Semua</option>
                    @foreach (($options[$optionKeys[$key]] ?? []) as $value => $optionLabel)
                        <option value="{{ $value }}" @selected((string) ($filters[$key] ?? '') === (string) $value)>{{ $optionLabel }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
        <div class="col-auto"><button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Terapkan</button></div><div class="col-auto"><a class="btn btn-outline-secondary" href="{{ route('monitoring.activities.index') }}">Reset</a></div>
    </form>
</div></section>

<div class="row g-3 mb-4">
    @foreach (['today' => 'Hari ini', 'week' => 'Minggu ini', 'month' => 'Bulan ini', 'completed' => 'Selesai', 'pending' => 'Tertunda', 'overdue' => 'Terlambat', 'follow_ups' => 'Follow-up', 'school_outreach' => 'Sosialisasi & kunjungan', 'content' => 'Distribusi konten', 'meetings' => 'Meeting', 'admission' => 'Aktivitas Penerimaan'] as $key => $label)
        <div class="col-6 col-md-4 col-xl-3"><div class="card h-100"><div class="card-body"><small class="text-body-secondary">{{ $label }}</small><strong class="h4 d-block mb-0">{{ number_format((int) ($summary[$key] ?? 0)) }}</strong></div></div></div>
    @endforeach
</div>

<div class="row g-4 mb-4">
    <div class="col-12 col-xl-7"><section class="card h-100" aria-labelledby="activity-trend-heading"><div class="card-header"><h2 class="h5 mb-0" id="activity-trend-heading">Tren aktivitas</h2></div><div class="card-body">
        @if (!empty($trend['labels']) && (array_sum($trend['planned']) + array_sum($trend['completed']) + array_sum($trend['overdue']) > 0))
            <div data-monitoring-chart data-chart="{{ \Illuminate\Support\Js::encode(['type' => 'line', 'labels' => $trend['labels'], 'series' => [['name' => 'Direncanakan', 'data' => $trend['planned']], ['name' => 'Selesai', 'data' => $trend['completed']], ['name' => 'Terlambat', 'data' => $trend['overdue']]]]) }}"></div>
        @else <p class="text-body-secondary mb-0">Belum ada aktivitas pada rentang filter ini.</p>@endif
    </div></section></div>
    <div class="col-12 col-xl-5"><section class="card h-100" aria-labelledby="activity-performance-heading"><div class="card-header"><h2 class="h5 mb-0" id="activity-performance-heading">Kinerja per PIC</h2></div><div class="card-body">
        @if ($performance->isEmpty())<p class="text-body-secondary mb-0">Belum ada aktivitas per PIC untuk filter ini.</p>@else
            <div class="table-responsive"><table class="table table-sm align-middle mb-0"><caption class="visually-hidden">Ringkasan aktivitas per marketing PIC</caption><thead><tr><th>PIC</th><th>Direncanakan</th><th>Selesai</th><th>Follow-up</th><th>Lead</th><th>Pendaftar</th><th>Registrasi</th><th>Penyelesaian FU</th></tr></thead><tbody>
                @foreach ($performance as $member)<tr><th scope="row">{{ $member['name'] }}</th><td>{{ number_format($member['planned']) }}</td><td>{{ number_format($member['completed']) }}</td><td>{{ number_format($member['followups']) }}</td><td>{{ number_format($member['leads']) }}</td><td>{{ number_format($member['applicants']) }}</td><td>{{ number_format($member['registrations']) }}</td><td>{{ $member['followup_rate'] === null ? 'N/A' : number_format($member['followup_rate'], 1, ',', '.').'%' }}</td></tr>@endforeach
            </tbody></table></div>
        @endif
    </div></section></div>
</div>

<section class="card mb-4" aria-labelledby="activity-report-summary"><div class="card-header d-flex flex-wrap justify-content-between gap-2"><h2 class="h5 mb-0" id="activity-report-summary">{{ $reportHeading }}</h2><span class="text-body-secondary">{{ $report['label'] ?? '' }}</span></div><div class="card-body">
    @if (($filters['report'] ?? '') === 'outreach')
        <div class="alert alert-info" role="status">Laporan ini menggabungkan kegiatan sosialisasi dan kunjungan yang tercatat. Konversi lead atau pendaftar per kegiatan belum dapat diatribusikan karena hubungan tersebut belum tersimpan pada data sumber.</div>
    @endif
    @if ($activities->isEmpty())
        <p class="text-body-secondary mb-0">Belum ada aktivitas untuk periode dan filter ini.</p>
    @else
        <div class="table-responsive"><table class="table table-hover align-middle mb-0"><caption class="visually-hidden">Daftar aktivitas MARS berdasarkan filter</caption>
            <thead><tr><th scope="col">Tanggal & waktu</th><th scope="col">Aktivitas</th><th scope="col">Jenis / sumber</th><th scope="col">PIC</th><th scope="col">Sekolah / wilayah</th><th scope="col">Status</th><th scope="col">Hasil</th><th scope="col"><span class="visually-hidden">Tindakan</span></th></tr></thead><tbody>
            @foreach ($activities as $activity)
                @php $activity = (array) $activity; @endphp
                @php $status = $activity['status'] ?? 'planned'; @endphp
                <tr>
                    <td class="text-nowrap">{{ \Carbon\CarbonImmutable::parse($activity['occurred_at'])->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td>
                    <th scope="row"><div class="text-break">{{ $activity['title'] }}</div>@if (!empty($activity['description']))<small class="text-body-secondary d-block text-break">{{ \Illuminate\Support\Str::limit($activity['description'], 140) }}</small>@endif @if (!empty($activity['target_audience']))<small class="text-body-secondary">Audiens: {{ $activity['target_audience'] }}</small>@endif</th>
                    <td><span>{{ $options['types'][$activity['type']] ?? ucfirst(str_replace('_', ' ', $activity['type'])) }}</span><small class="d-block text-body-secondary">{{ $activity['source_label'] }}</small></td>
                    <td>{{ $activity['pic'] ?: '—' }}</td>
                    <td>{{ $activity['school'] ?: '—' }}@if (!empty($activity['region']))<small class="d-block text-body-secondary">{{ $activity['region'] }}</small>@endif</td>
                    <td><span class="badge text-bg-{{ $statusTone[$status] ?? 'secondary' }}">{{ ucfirst(str_replace('_', ' ', $status)) }}</span>@if (!empty($activity['participants']))<small class="d-block text-body-secondary mt-1">{{ number_format((int) $activity['participants']) }} peserta</small>@endif</td>
                    <td class="text-break">{{ $activity['result'] ?: '—' }}@if (!empty($activity['documentation'])) @if (!empty($activity['documentation_url']))<a class="d-block small" href="{{ $activity['documentation_url'] }}">{{ $activity['documentation'] }}</a> @else <small class="d-block text-body-secondary">{{ $activity['documentation'] }}</small>@endif @endif</td>
                    <td class="text-nowrap">
                        @if (!empty($activity['url']) && (auth()->user()->can('mars.admission') || !str_starts_with($activity['url'], '/admission/')))<a class="btn btn-sm btn-outline-secondary" href="{{ $activity['url'] }}">Buka sumber</a>@endif
                        @if (!empty($activity['editable']) && !empty($activity['manual_activity_id']))
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('monitoring.activities.edit', $activity['manual_activity_id']) }}">Edit</a>
                            <form method="POST" action="{{ route('monitoring.activities.archive', $activity['manual_activity_id']) }}" class="d-inline" onsubmit="return confirm('Arsipkan aktivitas ini?')">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-danger" type="submit">Arsipkan</button></form>
                        @endif
                    </td>
                </tr>
                @if (!empty($activity['notes']))<tr class="table-light"><td></td><td colspan="7"><small><strong>Catatan:</strong> {{ $activity['notes'] }}</small></td></tr>@endif
            @endforeach
            </tbody></table></div>
        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mt-3">
            <small class="text-body-secondary">Menampilkan {{ $activities->firstItem() ?? 0 }}–{{ $activities->lastItem() ?? 0 }} dari {{ $activities->total() }} aktivitas</small>
            <div class="d-flex gap-2">@if ($activities->previousPageUrl())<a class="btn btn-sm btn-outline-secondary" href="{{ $activities->previousPageUrl() }}">Sebelumnya</a>@endif @if ($activities->nextPageUrl())<a class="btn btn-sm btn-outline-secondary" href="{{ $activities->nextPageUrl() }}">Berikutnya</a>@endif</div>
        </div>
    @endif
</div></section>
@endsection
