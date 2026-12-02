@extends('layouts.admin')

@section('title', 'Dasbor')

@section('content')
    @if (($dashboard ?? null) === null)
        <h1 class="h3 mb-4">Dasbor</h1>

        <section class="card mars-welcome" aria-labelledby="dashboard-welcome">
            <div class="card-body p-5">
                <h2 class="h4 card-title" id="dashboard-welcome">Selamat datang, {{ auth()->user()->name }}</h2>
                <p class="card-text text-body-secondary">Anda telah masuk ke ruang kerja MARS.</p>
            </div>
        </section>
    @else
        <div class="mars-dashboard">
            <header class="d-flex flex-column flex-md-row flex-wrap justify-content-between align-items-start align-items-md-center gap-3">
                    <div>
                        <h1 class="h3 mb-0">Dasbor</h1>
                        <p class="text-body-secondary mb-0">Cakupan data: {{ $dashboard['scopeLabel'] }} · WIB</p>
                    </div>
                    <div class="mars-dashboard__controls">
                        <a class="btn btn-primary" href="{{ route('leads.create') }}"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Tambah lead</a>
                        <a class="btn btn-outline-secondary" href="{{ route('actions.index') }}">Pusat Tindakan</a>
                        <a class="btn btn-outline-secondary" href="{{ route('leads.index') }}">Daftar Lead</a>
                    </div>
            </header>

            <section aria-labelledby="dashboard-metrics">
                <h2 class="h5 mb-3" id="dashboard-metrics">Ringkasan</h2>
                <dl class="row g-3 g-lg-4 mb-0">
                    @foreach ($dashboard['metrics'] as $metric)
                        <div class="col-sm-6 col-xl-4">
                            <div class="card stats-card h-100">
                              <div class="card-body d-flex align-items-center gap-3">
                                <div class="stats-icon bg-primary bg-opacity-10 text-primary flex-shrink-0" aria-hidden="true">
                                    <i class="bi bi-graph-up"></i>
                                </div>
                                <div>
                                    <dt class="mars-dashboard__stat-label">{{ $metric['label'] }}</dt>
                                    <dd class="mb-0">
                                        <strong class="h3 d-block">{{ number_format($metric['value'], 0, ',', '.') }}</strong>
                                        <small class="text-body-secondary">{{ $metric['hint'] }}</small>
                                    </dd>
                                </div>
                              </div>
                            </div>
                        </div>
                    @endforeach
                </dl>
            </section>

            @include('dashboard._filters', ['filters' => $dashboard['filters'], 'options' => $dashboard['options']])

            <div class="mars-dashboard__columns mars-dashboard__columns--overview">
                @include('dashboard._trend', ['trend' => $dashboard['trend']])
                <section class="card" aria-labelledby="dashboard-activity">
                    <div class="card-header"><h2 class="h5 card-title mb-0" id="dashboard-activity">Aktivitas terbaru</h2></div>
                    <div class="card-body">
                        @if ($dashboard['recentActivities'] === [])
                            <p class="text-body-secondary mb-0">Tidak ada aktivitas yang cocok dengan filter.</p>
                        @else
                            <ul class="activity-feed list-unstyled mb-0" role="list">
                                @foreach ($dashboard['recentActivities'] as $activity)
                                    <li class="activity-item">
                                        <span class="activity-icon" aria-hidden="true"><i class="bi bi-clock-history"></i></span>
                                        <div class="activity-content">
                                            <p>{{ $activity['label'] }}</p>
                                            <small class="text-body-secondary"><a href="{{ route('leads.show', $activity['lead_id']) }}">{{ $activity['lead_name'] }}</a> · @include('leads._time', ['date' => $activity['occurred_at']])</small>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </section>
            </div>

            <div class="mars-dashboard__columns">
                <section class="card" aria-labelledby="dashboard-tasks">
                    <div class="card-body">
                        <h2 class="h5 mb-3" id="dashboard-tasks">Tugas prioritas</h2>
                        @if ($dashboard['dueTasks'] === [])
                            <p class="text-body-secondary mb-0">Tidak ada tugas prioritas yang cocok dengan filter.</p>
                        @else
                            <ol class="mars-dashboard__entries mb-0" role="list">
                                @foreach ($dashboard['dueTasks'] as $task)
                                    <li>
                                        <strong>{{ $task['title'] }}</strong>
                                        @if ($task['lead_id'] !== null)
                                            <p class="mb-0">Lead: <a href="{{ route('leads.show', $task['lead_id']) }}">{{ $task['lead_name'] }}</a></p>
                                        @else
                                            <p class="mb-0"><a href="{{ route('actions.index') }}">Lihat di Pusat Tindakan</a></p>
                                        @endif
                                        <p class="mb-0 text-body-secondary">Tenggat: @include('leads._time', ['date' => $task['due_at']])</p>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </div>
                </section>
                <div class="mars-dashboard__stack">
                    @include('dashboard._distribution', [
                        'headingId' => 'dashboard-priorities', 'heading' => 'Lead menurut prioritas',
                        'items' => $dashboard['priorities'],
                    ])
                    @include('dashboard._distribution', [
                        'headingId' => 'dashboard-statuses', 'heading' => 'Lead menurut status',
                        'items' => $dashboard['statuses'],
                    ])
                </div>
            </div>
        </div>
    @endif
@endsection
