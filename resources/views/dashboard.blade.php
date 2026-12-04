@extends('layouts.admin')
@section('title', 'Dasbor')
@section('body-page', 'dashboard')
@section('content')
@if ($dashboard === null)
    <h1 class="h3 mb-4">Dashboard</h1>
    <section class="card" aria-labelledby="dashboard-welcome">
        <div class="card-body">
            <h2 class="h4 card-title" id="dashboard-welcome">Selamat datang, {{ auth()->user()->name }}</h2>
            <p class="card-text text-body-secondary">Anda telah masuk ke ruang kerja MARS.</p>
        </div>
    </section>
@else
    @php
        ['trend' => $trend, 'priorities' => $priorities, 'statuses' => $statuses,
            'scopeLabel' => $scopeLabel, 'metrics' => $metrics, 'recentActivities' => $recentActivities,
            'dueTasks' => $dueTasks, 'filters' => $filters, 'options' => $options] = $dashboard;
        $trendTotal = array_sum(array_column($trend, 'value'));
        $statusTotal = array_sum(array_column($statuses, 'value'));
    @endphp
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
        <div>
            <h1 class="h3 mb-0">Dasbor</h1>
            <p class="text-muted mb-0">Cakupan data: {{ $scopeLabel }} · WIB</p>
        </div>
        <div class="d-flex gap-2 flex-shrink-0 flex-wrap">
            <a class="btn btn-primary" href="{{ route('leads.create') }}" aria-label="Tambah lead">
                <i class="bi bi-plus-lg me-2" aria-hidden="true"></i>
                <span class="d-none d-sm-inline">Tambah lead</span>
            </a>
            <a class="btn btn-outline-secondary" href="{{ route('actions.index') }}">Pusat Tindakan</a>
            <a class="btn btn-outline-secondary" href="{{ route('leads.index') }}">Daftar Lead</a>
            <a class="btn btn-outline-secondary" href="#dashboard-filters" aria-label="Filter dasbor" title="Filter dasbor"><i class="bi bi-funnel" aria-hidden="true"></i></a>
        </div>
    </div>

    <div class="row g-3 g-lg-4 mb-4">
        @foreach ($metrics as $metric)
            @php
                $tone = ['primary', 'success', 'warning', 'info'][$loop->index % 4];
                $icon = ['bi-people', 'bi-person-plus', 'bi-telephone', 'bi-flag', 'bi-calendar-check', 'bi-clock-history'][$loop->index] ?? 'bi-speedometer2';
            @endphp
            <div class="col-sm-6 col-xl-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-shrink-0">
                                <div class="stats-icon bg-{{ $tone }} bg-opacity-10 text-{{ $tone }}">
                                    <i class="bi {{ $icon }}" aria-hidden="true"></i>
                                </div>
                            </div>
                            <div class="flex-grow-1 ms-3">
                                <p class="h6 mb-0 text-muted">{{ $metric['label'] }}</p>
                                <div class="h3 mb-0">{{ number_format($metric['value'], 0, ',', '.') }}</div>
                                <small class="text-body-secondary">{{ $metric['hint'] }}</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h2 class="h5 card-title mb-0">Ringkasan lead · 7 hari terakhir</h2>
                    <div class="d-flex flex-wrap gap-2 btn-group-sm" role="group" aria-label="Rentang filter lead">
                        @foreach ([7 => '7H', 30 => '30H', 90 => '90H', 'all' => 'Semua'] as $range => $label)
                            <a class="btn btn-outline-primary{{ (string) $filters['range'] === (string) $range ? ' active' : '' }}"
                               href="{{ route('dashboard', array_filter(array_replace($filters, ['range' => $range]), fn ($value) => $value !== '')) }}"
                               @if ((string) $filters['range'] === (string) $range) aria-current="true" @endif>{{ $label }}</a>
                        @endforeach
                    </div>
                </div>
                <div class="card-body">
                    @if ($trendTotal > 0)
                        <div id="revenueChart" data-chart="{{ \Illuminate\Support\Js::encode($trend) }}"></div>
                        <ul class="visually-hidden" aria-label="Jumlah lead per hari">
                            @foreach ($trend as $day)
                                <li>{{ $day['label'] }}: {{ $day['value'] }}</li>
                            @endforeach
                        </ul>
                    @else
                        <p class="text-body-secondary mb-0">Belum ada lead baru selama 7 hari terakhir pada filter ini.</p>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card card-fill-row">
                <div class="card-header">
                    <h2 class="h5 card-title mb-0">Aktivitas terbaru</h2>
                </div>
                <div class="card-body">
                    <div class="activity-feed">
                        @if ($recentActivities === [])
                        <p class="text-body-secondary mb-0">Tidak ada aktivitas yang cocok dengan filter.</p>
                        @else
                        @foreach ($recentActivities as $activity)
                        <div class="activity-item">
                            <div class="activity-icon bg-primary bg-opacity-10 text-primary" aria-hidden="true">
                                <i class="bi bi-clock-history"></i>
                            </div>
                            <div class="activity-content">
                                <p>{{ $activity['label'] ?? 'Aktivitas tercatat' }}</p>
                                <small><a href="{{ route('leads.show', $activity['lead_id']) }}">{{ $activity['lead_name'] }}</a> · @include('leads._time', ['date' => $activity['occurred_at']])</small>
                            </div>
                        </div>
                        @endforeach
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header">
                    <h2 class="h5 card-title mb-0">Lead menurut prioritas</h2>
                </div>
                <div class="card-body">
                    @if (array_sum(array_column($priorities, 'value')) > 0)
                        <div id="userGrowthChart" data-chart="{{ \Illuminate\Support\Js::encode($priorities) }}"></div>
                        <ul class="visually-hidden" aria-label="Jumlah lead menurut prioritas">
                            @foreach ($priorities as $priority)
                                <li>{{ $priority['label'] }}: {{ $priority['value'] }}</li>
                            @endforeach
                        </ul>
                    @else
                        <p class="text-body-secondary mb-0">Tidak ada lead yang cocok dengan filter.</p>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header">
                    <h2 class="h5 card-title mb-0">Lead menurut status</h2>
                </div>
                <div class="card-body">
                    @if ($statusTotal > 0)
                        <div id="orderStatusChart" data-chart="{{ \Illuminate\Support\Js::encode($statuses) }}"></div>
                        <ul class="visually-hidden" aria-label="Jumlah lead menurut status">
                            @foreach ($statuses as $status)
                                <li>{{ $status['label'] }}: {{ $status['value'] }}</li>
                            @endforeach
                        </ul>
                    @else
                        <p class="text-body-secondary mb-0">Tidak ada lead yang cocok dengan filter.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @include('dashboard._filters')

    <div class="row g-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h2 class="h5 card-title mb-0">Tugas prioritas</h2>
                </div>
                <div class="card-body">
                    @if ($dueTasks === [])
                    <p class="text-body-secondary mb-0">Tidak ada tugas prioritas yang cocok dengan filter.</p>
                    @else
                    <ol class="activity-feed list-unstyled mb-0" role="list">
                        @foreach ($dueTasks as $task)
                        <li class="activity-item">
                            <div class="activity-icon bg-warning bg-opacity-10 text-warning flex-shrink-0" aria-hidden="true">
                                <i class="bi bi-flag"></i>
                            </div>
                            <div class="activity-content">
                                <p>{{ $task['title'] }}</p>
                                <small>
                                    @if ($task['lead_id'] !== null)
                                        Lead: <a href="{{ route('leads.show', $task['lead_id']) }}">{{ $task['lead_name'] }}</a>
                                    @else
                                        <a href="{{ route('actions.index') }}">Lihat di Pusat Tindakan</a>
                                    @endif
                                    · Tenggat: @include('leads._time', ['date' => $task['due_at']])
                                </small>
                            </div>
                        </li>
                        @endforeach
                    </ol>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endif
@endsection
