@extends('layouts.admin')
@section('title', 'Kalender Marketing')
@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h1 class="h3 mb-0">Kalender Marketing</h1>
        <a class="btn btn-primary" href="{{ route('marketing.calendar.create') }}">Tambah kegiatan</a>
    </div>
    <div class="card mb-4"><div class="card-body">
        <form method="GET" class="row g-3 align-items-end">
            @php
                $fields = [
                    'q' => ['label' => 'Cari kegiatan atau lead', 'type' => 'search', 'value' => $filters['q'] ?? null, 'class' => 'col-md-3'],
                    'date' => ['label' => 'Tanggal (WIB)', 'type' => 'date', 'value' => $date->toDateString(), 'class' => 'col-md-3'],
                    'view' => ['label' => 'Tampilan', 'type' => 'select', 'options' => ['month' => 'Bulanan', 'week' => 'Mingguan', 'day' => 'Harian', 'agenda' => 'Agenda'], 'value' => $mode, 'class' => 'col-md-3'],
                    'source' => ['label' => 'Sumber', 'type' => 'select', 'options' => ['event' => 'Kegiatan', 'followup' => 'Follow-up', 'content' => 'Konten'] + (auth()->user()->can('mars.admission') ? ['interview' => 'Interview'] : []), 'value' => $filters['source'] ?? null, 'empty' => 'Semua', 'class' => 'col-md-3'],
                    'kind' => ['label' => 'Kategori', 'type' => 'select', 'options' => config('mars_marketing.event_kinds'), 'value' => $filters['kind'] ?? null, 'empty' => 'Semua', 'class' => 'col-md-3'],
                ];
                if ($users->isNotEmpty()) {
                    $fields['pic'] = ['label' => 'PIC', 'type' => 'select', 'options' => $users, 'value' => $filters['pic'] ?? null, 'empty' => 'Semua', 'class' => 'col-md-3'];
                }
            @endphp
            @include('marketing.partials.fields', ['fields' => $fields])
            <div class="col-auto"><button class="btn btn-primary">Terapkan</button></div>
        </form>
    </div></div>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex flex-wrap gap-2" role="group" aria-label="Navigasi tanggal">
            <a class="btn btn-outline-secondary" href="{{ route('marketing.calendar.index', array_replace($filters, ['date' => $previous->toDateString()])) }}">Sebelumnya</a>
            <a class="btn btn-outline-secondary" href="{{ route('marketing.calendar.index', array_replace($filters, ['date' => $today->toDateString()])) }}">Hari ini</a>
            <a class="btn btn-outline-secondary" href="{{ route('marketing.calendar.index', array_replace($filters, ['date' => $next->toDateString()])) }}">Berikutnya</a>
        </div>
        <h2 class="h5 mb-0">{{ $mode === 'month' ? $date->locale('id')->isoFormat('MMMM Y') : $days[0]->format('d/m/Y').' – '.end($days)->format('d/m/Y') }} · WIB</h2>
    </div>
    @if (in_array($mode, ['month', 'week'], true))
        <div class="card"><div class="card-body"><div class="table-responsive">
            <table class="table table-bordered align-top mb-0">
                <caption class="visually-hidden">Jadwal Marketing</caption>
                <thead><tr>
                    @foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'] as $dayName)
                        <th scope="col">{{ $dayName }}</th>
                    @endforeach
                </tr></thead>
                <tbody>
                    @foreach (array_chunk($days, 7) as $week)
                        <tr>
                            @foreach ($week as $day)
                                <td class="{{ $day->isSameDay($today) ? 'table-primary' : '' }}">
                                    <a class="fw-semibold" aria-label="{{ $day->format('d/m/Y') }}" href="{{ route('marketing.calendar.index', array_replace($filters, ['view' => 'day', 'date' => $day->toDateString()])) }}">{{ $day->format('j') }}</a>
                                    @foreach ($items->get($day->toDateString(), []) as $item)
                                        @include('marketing.calendar.item', ['item' => $item])
                                    @endforeach
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div></div></div>
        @if ($items->isEmpty()) <p class="text-body-secondary mt-3">Tidak ada kegiatan pada rentang ini.</p> @endif
    @else
        <div class="card"><div class="card-body">
            @forelse ($items as $day => $entries)
                <section class="mb-3">
                    <h3 class="h6">{{ \Carbon\CarbonImmutable::parse($day)->locale('id')->isoFormat('dddd, D MMMM Y') }}</h3>
                    @foreach ($entries as $item)
                        @include('marketing.calendar.item', ['item' => $item])
                    @endforeach
                </section>
            @empty
                <p class="text-body-secondary mb-0">Tidak ada kegiatan pada rentang ini.</p>
            @endforelse
        </div></div>
    @endif
@endsection
