@extends('layouts.admin')
@section('title', 'Analitik Marketing')
@section('body-page', 'monitoring-analytics')
@section('content')
@php
    $sources = collect($sources);
    $team = collect($team['rows'] ?? $team);
    $schools = collect($schools);
    $regions = collect($regions);
    $regionRegistrations = $regions->filter(static fn ($region) => is_numeric($region['registrations'] ?? null) && (float) $region['registrations'] > 0)->values();
    $formatMetric = static function ($metric): string {
        if (! ($metric['available'] ?? true) || $metric['value'] === null) return 'N/A';
        return match ($metric['format'] ?? 'count') {
            'percent' => number_format((float) $metric['value'], 1, ',', '.').'%',
            'currency' => 'Rp '.number_format((float) $metric['value'], 0, ',', '.'),
            default => number_format((float) $metric['value'], 0, ',', '.'),
        };
    };
    $trendSeries = [
        ['name' => 'Lead', 'data' => $trends['leads'] ?? []],
        ['name' => 'Pendaftar', 'data' => $trends['applicants'] ?? []],
        ['name' => 'Registrasi', 'data' => $trends['registrations'] ?? []],
    ];
@endphp
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div><h1 class="h3 mb-1">Analitik Marketing</h1><p class="text-body-secondary mb-0">Ringkasan kinerja berdasarkan data MARS · WIB</p></div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="{{ route('monitoring.activities.index', array_filter(['from' => $filters['from'] ?? null, 'to' => $filters['to'] ?? null])) }}"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i>Laporan Aktivitas</a>
        @can('mars.monitoring.export')<a class="btn btn-outline-primary" href="{{ route('monitoring.analytics.export', array_merge(request()->query(), ['format' => 'csv'])) }}">Ekspor CSV</a>@endcan
    </div>
</div>

<section class="card mb-4" aria-labelledby="analytics-filter-heading">
    <div class="card-header"><h2 class="h6 mb-0" id="analytics-filter-heading">Filter analitik</h2></div>
    <div class="card-body">
        <form method="GET" action="{{ route('monitoring.analytics.index') }}" class="row g-3 align-items-end">
            <div class="col-12 col-sm-6 col-xl-2"><label class="form-label" for="analytics-from">Dari tanggal</label><input class="form-control" id="analytics-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></div>
            <div class="col-12 col-sm-6 col-xl-2"><label class="form-label" for="analytics-to">Sampai tanggal</label><input class="form-control" id="analytics-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}"></div>
            @foreach (['pic' => 'Marketing PIC', 'school' => 'Sekolah', 'province' => 'Provinsi', 'city' => 'Kota/Kabupaten', 'program' => 'Program', 'period' => 'Periode penerimaan', 'source' => 'Sumber lead', 'stage' => 'Tahap Pipeline', 'applicant_status' => 'Status pendaftar'] as $key => $label)
                <div class="col-12 col-sm-6 col-xl-2"><label class="form-label" for="analytics-{{ $key }}">{{ $label }}</label><select class="form-select" id="analytics-{{ $key }}" name="{{ $key }}"><option value="">Semua</option>@foreach (($options[$key] ?? []) as $value => $optionLabel)<option value="{{ $value }}" @selected((string) ($filters[$key] ?? '') === (string) $value)>{{ $optionLabel }}</option>@endforeach</select></div>
            @endforeach
            <div class="col-auto"><button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Terapkan</button></div>
            <div class="col-auto"><a class="btn btn-outline-secondary" href="{{ route('monitoring.analytics.index') }}">Reset</a></div>
        </form>
        @php
            $today = \Carbon\CarbonImmutable::now('Asia/Jakarta');
            $datePresets = [
                'Hari ini' => [$today->toDateString(), $today->toDateString()],
                'Minggu ini' => [$today->startOfWeek()->toDateString(), $today->toDateString()],
                'Bulan ini' => [$today->startOfMonth()->toDateString(), $today->toDateString()],
                'Bulan lalu' => [$today->subMonth()->startOfMonth()->toDateString(), $today->subMonth()->endOfMonth()->toDateString()],
                'Kuartal ini' => [$today->startOfQuarter()->toDateString(), $today->toDateString()],
                'Tahun ini' => [$today->startOfYear()->toDateString(), $today->toDateString()],
            ];
        @endphp
        <div class="d-flex flex-wrap gap-2 mt-3" aria-label="Rentang tanggal cepat">
            @foreach ($datePresets as $label => [$startDate, $endDate])
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('monitoring.analytics.index', array_merge(request()->except('page'), ['from' => $startDate, 'to' => $endDate])) }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>
</section>

<section class="mb-4" aria-labelledby="analytics-kpi-heading">
    <h2 class="h5 mb-3" id="analytics-kpi-heading">Performa periode ini</h2>
    <div class="row g-3">
        @foreach ($metrics as $metric)
            @if (($metric['key'] ?? '') !== 'fully_paid_students' || auth()->user()->can('mars.monitoring.finance'))
                <div class="col-12 col-sm-6 col-xl-3">
                    <article class="card h-100 stats-card">
                        <div class="card-body">
                            <div class="d-flex align-items-start justify-content-between gap-2">
                                <h3 class="h6 text-body-secondary mb-2">{{ $metric['label'] }}</h3>
                                @if (!empty($metric['href']) && (auth()->user()->can('mars.admission') || !str_contains($metric['href'], '/admission/')))<a class="small" href="{{ $metric['href'] }}" aria-label="Lihat data {{ strtolower($metric['label']) }}">Detail</a>@endif
                            </div>
                            <p class="h3 mb-1">{{ $formatMetric($metric) }}</p>
                            @if (($metric['key'] ?? '') === 'target_achievement' && ! ($metric['available'] ?? false))
                                <small class="text-body-secondary">Target belum dikonfigurasi</small>
                            @elseif (($metric['change_percent'] ?? null) !== null)
                                <small class="{{ $metric['change'] > 0 ? 'text-success' : ($metric['change'] < 0 ? 'text-danger' : 'text-body-secondary') }}">
                                    {{ $metric['change'] > 0 ? '+' : '' }}{{ $formatMetric(['available' => true, 'value' => $metric['change'], 'format' => $metric['format'] ?? 'count']) }} · {{ $metric['change_percent'] > 0 ? '+' : '' }}{{ number_format((float) $metric['change_percent'], 1, ',', '.') }}% dibanding periode sebelumnya
                                </small>
                            @else
                                <small class="text-body-secondary">Belum ada data pembanding</small>
                            @endif
                        </div>
                    </article>
                </div>
            @endif
        @endforeach
    </div>
</section>

<div class="row g-4 mb-4">
    <div class="col-12 col-xl-8"><section class="card h-100" aria-labelledby="analytics-trend-heading"><div class="card-header"><h2 class="h5 mb-0" id="analytics-trend-heading">Tren lead, pendaftar, dan registrasi</h2></div><div class="card-body">
        @if (array_sum($trends['leads'] ?? []) + array_sum($trends['applicants'] ?? []) + array_sum($trends['registrations'] ?? []) > 0)
            <div data-monitoring-chart data-chart="{{ \Illuminate\Support\Js::encode(['type' => 'line', 'labels' => $trends['labels'] ?? [], 'series' => $trendSeries]) }}"></div>
            <ul class="visually-hidden">@foreach (($trends['labels'] ?? []) as $i => $label)<li>{{ $label }}: {{ $trends['leads'][$i] ?? 0 }} lead, {{ $trends['applicants'][$i] ?? 0 }} pendaftar, {{ $trends['registrations'][$i] ?? 0 }} registrasi</li>@endforeach</ul>
        @else <p class="text-body-secondary mb-0">Belum ada data tren untuk filter ini.</p>@endif
    </div></section></div>
    <div class="col-12 col-xl-4"><section class="card h-100" aria-labelledby="analytics-funnel-heading"><div class="card-header"><h2 class="h5 mb-0" id="analytics-funnel-heading">Funnel penerimaan</h2></div><div class="card-body">
        @php $funnelTop = max(1, (int) ($funnel[0]['value'] ?? 0)); @endphp
        <ol class="list-unstyled mb-0">
            @foreach ($funnel as $stage)
                @if (($stage['key'] ?? '') !== 'fully_paid' || auth()->user()->can('mars.monitoring.finance'))
                    <li class="mb-3">
                        <div class="d-flex justify-content-between gap-2">
                            <span>{{ $stage['label'] }}</span>
                            <strong>{{ number_format((int) $stage['value'], 0, ',', '.') }}</strong>
                        </div>
                        <div class="progress mt-1" role="progressbar" aria-label="{{ $stage['label'] }}"
                             aria-valuenow="{{ min(100, (int) round(($stage['value'] / $funnelTop) * 100)) }}" aria-valuemin="0" aria-valuemax="100">
                            <div class="progress-bar" style="width: {{ min(100, (int) round(($stage['value'] / $funnelTop) * 100)) }}%"></div>
                        </div>
                        <small class="text-body-secondary">
                            {{ $stage['conversion_rate'] === null ? 'N/A' : number_format((float) $stage['conversion_rate'], 1, ',', '.').'%' }} konversi
                            @if ($stage['dropoff_rate'] !== null)
                                · {{ number_format((float) $stage['dropoff_rate'], 1, ',', '.') }}% drop-off
                            @endif
                        </small>
                    </li>
                @endif
            @endforeach
        </ol>
    </div></section></div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12 col-lg-6"><section class="card h-100" aria-labelledby="analytics-source-heading"><div class="card-header"><h2 class="h5 mb-0" id="analytics-source-heading">Perolehan berdasarkan sumber</h2></div><div class="card-body">
        @if ($sources->isNotEmpty())
            <div data-monitoring-chart data-chart="{{ \Illuminate\Support\Js::encode(['type' => 'donut', 'labels' => $sources->pluck('label')->all(), 'values' => $sources->pluck('leads')->all()]) }}"></div>
        @else <p class="text-body-secondary">Belum ada data sumber lead.</p>@endif
        <div class="table-responsive"><table class="table table-sm align-middle"><caption class="visually-hidden">Kinerja sumber lead</caption><thead><tr><th>Sumber</th><th>Lead</th><th>Pendaftar</th><th>Registrasi</th><th>Konversi</th></tr></thead><tbody>
            @forelse ($sources as $source)<tr><th scope="row">{{ $source['label'] }}</th><td>{{ number_format($source['leads']) }}</td><td>{{ number_format($source['applicants']) }}</td><td>{{ number_format($source['registrations']) }}</td><td>{{ $source['conversion_rate'] === null ? 'N/A' : number_format($source['conversion_rate'], 1, ',', '.').'%' }}</td></tr>@empty<tr><td colspan="5" class="text-body-secondary">Tidak ada data.</td></tr>@endforelse
        </tbody></table></div>
    </div></section></div>
    <div class="col-12 col-lg-6"><section class="card h-100" aria-labelledby="analytics-followup-heading"><div class="card-header"><h2 class="h5 mb-0" id="analytics-followup-heading">Efektivitas follow-up</h2></div><div class="card-body">
        <p class="h3">{{ $followUps['completion_rate'] === null ? 'N/A' : number_format($followUps['completion_rate'], 1, ',', '.').'%' }} <span class="small text-body-secondary">tingkat penyelesaian</span></p>
        @php $followStatuses = $followUps['outcomes'] ?? []; @endphp
        @if (collect($followStatuses)->sum('value') > 0)<div data-monitoring-chart data-chart="{{ \Illuminate\Support\Js::encode(['type' => 'donut', 'labels' => collect($followStatuses)->pluck('label')->all(), 'values' => collect($followStatuses)->pluck('value')->all()]) }}"></div>@else<p class="text-body-secondary">Belum ada follow-up pada filter ini.</p>@endif
        @if (!empty($followUps['trend']['labels']) && array_sum($followUps['trend']['scheduled']) > 0)<h3 class="h6">Follow-up terjadwal dan selesai per hari</h3><div data-monitoring-chart data-chart="{{ \Illuminate\Support\Js::encode(['type' => 'line', 'labels' => $followUps['trend']['labels'], 'series' => [['name' => 'Terjadwal', 'data' => $followUps['trend']['scheduled']], ['name' => 'Selesai', 'data' => $followUps['trend']['completed']]]]) }}"></div>@endif
        <ul class="list-unstyled row g-2 mb-3">@foreach (['scheduled' => 'Terjadwal', 'completed' => 'Selesai', 'pending' => 'Tertunda', 'overdue' => 'Terlambat', 'cancelled' => 'Dibatalkan', 'never_contacted' => 'Belum pernah dihubungi', 'no_next_followup' => 'Tanpa jadwal berikutnya'] as $key => $label)<li class="col-6"><span class="text-body-secondary">{{ $label }}</span><strong class="d-block">{{ number_format((int) ($followUps[$key] ?? 0)) }}</strong></li>@endforeach</ul>
        <a class="btn btn-sm btn-outline-primary" href="{{ route('marketing.followups.index', array_filter(['from' => $filters['from'] ?? null, 'to' => $filters['to'] ?? null, 'pic' => $filters['pic'] ?? null])) }}">Buka Follow-up Center</a>
    </div></section></div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12 col-lg-6"><section class="card h-100" aria-labelledby="analytics-content-heading"><div class="card-header"><h2 class="h5 mb-0" id="analytics-content-heading">Performa distribusi konten</h2></div><div class="card-body">
        @php $channelRows = $content['by_channel'] ?? []; @endphp
        @if (collect($channelRows)->sum('value') > 0)<div data-monitoring-chart data-chart="{{ \Illuminate\Support\Js::encode(['type' => 'donut', 'labels' => collect($channelRows)->pluck('label')->all(), 'values' => collect($channelRows)->pluck('value')->all()]) }}"></div>@else<p class="text-body-secondary">Belum ada data distribusi konten.</p>@endif
        <div class="row g-3 text-center mb-3"><div class="col-6 col-md-3"><strong class="d-block">{{ number_format($content['planned'] ?? 0) }}</strong><small>Direncanakan</small></div><div class="col-6 col-md-3"><strong class="d-block">{{ number_format($content['scheduled'] ?? 0) }}</strong><small>Terjadwal</small></div><div class="col-6 col-md-3"><strong class="d-block">{{ number_format($content['published'] ?? 0) }}</strong><small>Dipublikasikan</small></div><div class="col-6 col-md-3"><strong class="d-block">{{ number_format($content['overdue'] ?? 0) }}</strong><small>Terlambat</small></div></div>
        @if (!empty($content['trend']['labels']) && array_sum($content['trend']['planned']) > 0)<h3 class="h6">Konten terjadwal dan dipublikasikan per hari</h3><div data-monitoring-chart data-chart="{{ \Illuminate\Support\Js::encode(['type' => 'line', 'labels' => $content['trend']['labels'], 'series' => [['name' => 'Terjadwal', 'data' => $content['trend']['planned']], ['name' => 'Dipublikasikan', 'data' => $content['trend']['published']]]]) }}"></div>@endif
        <p class="mb-2">Tingkat publikasi: <strong>{{ $content['publication_rate'] === null ? 'N/A' : number_format($content['publication_rate'], 1, ',', '.').'%' }}</strong></p><a class="btn btn-sm btn-outline-primary" href="{{ route('marketing.content.index') }}">Buka Content Planner</a>
    </div></section></div>
    <div class="col-12 col-lg-6"><section class="card h-100" aria-labelledby="analytics-target-heading"><div class="card-header"><h2 class="h5 mb-0" id="analytics-target-heading">Target marketing</h2></div><div class="card-body">
        @if (($targets['status'] ?? 'not_configured') === 'not_configured')<div class="alert alert-secondary mb-0" role="status"><strong>Belum dikonfigurasi.</strong> Data target belum tersedia; tidak ada persentase capaian yang ditampilkan.</div>
        @else <ul class="list-unstyled mb-0">@foreach (($targets['items'] ?? []) as $target)<li class="mb-3"><div class="d-flex justify-content-between"><span>{{ $target['label'] }}</span><span>{{ $target['actual'] }} / {{ $target['target'] }}</span></div><div class="progress"><div class="progress-bar" style="width: {{ min(100, $target['percentage']) }}%"></div></div><small>{{ number_format($target['percentage'], 1, ',', '.') }}% · sisa {{ $target['remaining'] }}</small></li>@endforeach</ul>@endif
    </div></section></div>
</div>

@if (!empty($admission))
<section class="card mb-4" aria-labelledby="analytics-admission-heading"><div class="card-header"><h2 class="h5 mb-0" id="analytics-admission-heading">Kinerja Penerimaan</h2></div><div class="card-body"><div class="row g-3">
    @foreach (['applicants' => 'Pendaftar', 'verified' => 'Terverifikasi', 'interviews_scheduled' => 'Interview dijadwalkan', 'interviews_completed' => 'Interview selesai', 'accepted' => 'Diterima', 'conditionally_accepted' => 'Diterima bersyarat', 'rejected' => 'Tidak diterima', 'registered' => 'Registrasi selesai', 'withdrawn' => 'Mengundurkan diri', 'acceptance_rate' => 'Tingkat penerimaan', 'registration_completion_rate' => 'Penyelesaian registrasi'] as $key => $label)
        @if (array_key_exists($key, $admission))<div class="col-6 col-md-4 col-xl-2"><div class="border rounded p-3 h-100"><small class="text-body-secondary">{{ $label }}</small><strong class="d-block">{{ str_ends_with($key, '_rate') ? ($admission[$key] === null ? 'N/A' : number_format($admission[$key], 1, ',', '.').'%') : number_format((int) $admission[$key]) }}</strong></div></div>@endif
    @endforeach
    @can('mars.admission')<div class="col-12"><a class="btn btn-sm btn-outline-primary" href="{{ route('admission.applicants.index') }}">Buka Pendaftar</a> <a class="btn btn-sm btn-outline-secondary" href="{{ route('admission.registrations.index') }}">Buka Registrasi</a></div>@endcan
</div></div></section>
@endif

<div class="row g-4 mb-4">
    <div class="col-12"><section class="card" aria-labelledby="analytics-team-heading"><div class="card-header"><h2 class="h5 mb-0" id="analytics-team-heading">Kinerja berdasarkan PIC Marketing</h2><p class="small text-body-secondary mb-0">Atribusi mengikuti PIC lead saat ini; entitas tim dan histori PIC belum tersedia.</p></div><div class="card-body"><div class="table-responsive">
        <table class="table table-hover align-middle"><caption class="visually-hidden">Kinerja marketing per PIC</caption><thead><tr><th>PIC</th><th>Lead</th><th>Lead baru</th><th>Dihubungi</th><th>Follow-up</th><th>Terlambat</th><th>Pendaftar</th><th>Interview</th><th>Diterima</th><th>Registrasi</th><th>Konversi lead</th></tr></thead><tbody>
            @forelse ($team as $member)<tr><th scope="row">{{ $member['name'] }}</th><td>{{ number_format($member['leads']) }}</td><td>{{ number_format($member['new_leads']) }}</td><td>{{ number_format($member['contacted']) }}</td><td>{{ number_format($member['followups']) }}</td><td>{{ number_format($member['followups_overdue']) }}</td><td>{{ number_format($member['applicants']) }}</td><td>{{ number_format($member['interviews']) }}</td><td>{{ number_format($member['accepted']) }}</td><td>{{ number_format($member['registrations']) }}</td><td>{{ $member['lead_conversion_rate'] === null ? 'N/A' : number_format($member['lead_conversion_rate'], 1, ',', '.').'%' }}</td></tr>@empty<tr><td colspan="11" class="text-body-secondary">Belum ada data PIC untuk filter ini.</td></tr>@endforelse
        </tbody></table></div></div></section></div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12"><section class="card" aria-labelledby="analytics-schools-heading"><div class="card-header"><h2 class="h5 mb-0" id="analytics-schools-heading">Sekolah dan wilayah</h2></div><div class="card-body"><div class="table-responsive">
        <table class="table table-hover align-middle"><caption class="visually-hidden">Kinerja sekolah</caption><thead><tr><th>Sekolah</th><th>Kota/Kabupaten</th><th>Provinsi</th><th>Lead</th><th>Pendaftar</th><th>Registrasi</th><th>Konversi</th></tr></thead><tbody>
            @forelse ($schools as $school)<tr><th scope="row">{{ $school['name'] }}</th><td>{{ $school['city'] ?: '—' }}</td><td>{{ $school['province'] ?: '—' }}</td><td>{{ number_format($school['leads']) }}</td><td>{{ number_format($school['applicants']) }}</td><td>{{ number_format($school['registrations']) }}</td><td>{{ $school['conversion_rate'] === null ? 'N/A' : number_format($school['conversion_rate'], 1, ',', '.').'%' }}</td></tr>@empty<tr><td colspan="7" class="text-body-secondary">Belum ada data sekolah.</td></tr>@endforelse
        </tbody></table></div>
        @if ($regions->isNotEmpty())
            <h3 class="h6 mt-3">Registrasi per wilayah</h3>
            @if ($regionRegistrations->isNotEmpty())
                <div data-monitoring-chart data-chart="{{ \Illuminate\Support\Js::encode(['type' => 'bar-horizontal', 'labels' => $regionRegistrations->pluck('label')->all(), 'values' => $regionRegistrations->pluck('registrations')->all()]) }}"></div>
            @else
                <p class="text-body-secondary mb-0">Belum ada registrasi pada filter wilayah ini.</p>
            @endif
        @endif
        <div class="d-flex gap-2 flex-wrap"><a class="btn btn-sm btn-outline-primary" href="{{ route('leads.index', array_filter(['school_id' => $filters['school'] ?? null, 'province' => $filters['province'] ?? null, 'city' => $filters['city'] ?? null])) }}">Buka Daftar Lead</a><a class="btn btn-sm btn-outline-secondary" href="{{ route('marketing.pipeline.index', array_filter(['source' => $filters['source'] ?? null, 'stage' => $filters['stage'] ?? null])) }}">Buka Pipeline</a></div>
    </div></section></div>
</div>

@can('mars.monitoring.finance')
    @if ($finance !== null)
        <section class="card mb-4" aria-labelledby="analytics-finance-heading"><div class="card-header"><h2 class="h5 mb-0" id="analytics-finance-heading">Ringkasan keuangan</h2></div><div class="card-body"><div class="row g-3">
            @foreach (['billed' => 'Total tagihan', 'verified_net' => 'Pembayaran terverifikasi bersih', 'outstanding' => 'Piutang', 'fully_paid' => 'Peserta lunas', 'installments' => 'Dalam cicilan', 'unpaid' => 'Belum membayar', 'overdue' => 'Tagihan terlambat', 'collection_rate' => 'Tingkat penagihan'] as $key => $label)
                @if (array_key_exists($key, $finance))<div class="col-6 col-md-3"><div class="border rounded p-3 h-100"><small class="text-body-secondary">{{ $label }}</small><strong class="d-block">{{ $key === 'collection_rate' ? ($finance[$key] === null ? 'N/A' : number_format($finance[$key], 1, ',', '.').'%') : (in_array($key, ['billed', 'verified_net', 'outstanding'], true) ? 'Rp '.number_format((float) $finance[$key], 0, ',', '.') : number_format((int) $finance[$key])) }}</strong></div></div>@endif
            @endforeach
            <div class="col-12"><a class="btn btn-sm btn-outline-primary" href="{{ route('admission.payments.index') }}">Buka Pembayaran</a></div>
        </div></div></section>
    @endif
@endcan
@endsection
