@extends('layouts.admin')
@section('title', 'Content Planner')
@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h1 class="h3 mb-0">Content Planner</h1>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('marketing.calendar.index', ['source' => 'content']) }}">Kalender konten</a>
            <a class="btn btn-primary" href="{{ route('marketing.content.create') }}">Tambah konten</a>
        </div>
    </div>
    <div class="row g-3 mb-4">
        @foreach ($statuses as $key => $label)
            <div class="col-6 col-md-4 col-xl-2">
                <div class="card h-100"><div class="card-body">
                    <div class="text-body-secondary">{{ $label }}</div>
                    <div class="h4 mb-0">{{ $counts[$key] ?? 0 }}</div>
                </div></div>
            </div>
        @endforeach
    </div>
    <div class="card mb-4"><div class="card-body">
        <form method="GET" class="row g-3 align-items-end">
            @include('marketing.partials.fields', ['fields' => [
                'q' => ['label' => 'Cari judul atau caption', 'type' => 'search', 'value' => $filters['q'] ?? null, 'class' => 'col-md-3'],
                'category' => ['label' => 'Kategori', 'type' => 'select', 'options' => $categories, 'value' => $filters['category'] ?? null, 'empty' => 'Semua', 'class' => 'col-md-3'],
                'status' => ['label' => 'Status', 'type' => 'select', 'options' => $statuses, 'value' => $filters['status'] ?? null, 'empty' => 'Semua', 'class' => 'col-md-2'],
                'view' => ['label' => 'Tampilan', 'type' => 'select', 'options' => ['list' => 'Daftar', 'board' => 'Board'], 'value' => $filters['view'] ?? 'list', 'class' => 'col-md-2'],
            ]])
            <div class="col-md-2"><button class="btn btn-primary">Terapkan</button></div>
        </form>
    </div></div>
    @if ($plans->isEmpty())
        <div class="card"><div class="card-body"><p class="text-body-secondary mb-0">Belum ada konten yang cocok.</p></div></div>
    @elseif (($filters['view'] ?? 'list') === 'board')
        <div class="row g-3">
            @foreach ($plans->getCollection()->groupBy('status') as $status => $column)
                <section class="col-12 col-md-6 col-xl-4">
                    <h2 class="h5">{{ $statuses[$status] ?? $status }}</h2>
                    @foreach ($column as $plan)
                        <div class="card mb-3"><div class="card-body">
                            <a class="fw-semibold" href="{{ route('marketing.content.show', $plan) }}">{{ $plan->title }}</a>
                            <p class="small text-body-secondary mb-0">{{ $plan->category?->name }} · {{ $plan->scheduled_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') ?? 'Belum dijadwalkan' }}</p>
                        </div></div>
                    @endforeach
                </section>
            @endforeach
        </div>
    @else
        <div class="card"><div class="card-body"><div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th scope="col">Judul</th><th scope="col">Kategori</th><th scope="col">Status</th><th scope="col">Jadwal WIB</th><th scope="col">PIC</th></tr></thead>
                <tbody>
                    @foreach ($plans as $plan)
                        <tr>
                            <th scope="row"><a href="{{ route('marketing.content.show', $plan) }}">{{ $plan->title }}</a></th>
                            <td>{{ $plan->category?->name }}</td>
                            <td><span class="badge bg-secondary">{{ $statuses[$plan->status] ?? $plan->status }}</span></td>
                            <td>{{ $plan->scheduled_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '—' }}</td>
                            <td>{{ $plan->assignee?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div></div></div>
    @endif
    {{ $plans->links('leads._pagination') }}
@endsection
