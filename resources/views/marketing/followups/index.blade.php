@extends('layouts.admin')

@section('title', 'Follow-up Center')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h3 mb-0">Follow-up Center</h1>
            <p class="text-muted mb-0">Pantau jadwal dan catat hasil komunikasi tim marketing. Waktu ditampilkan dalam WIB.</p>
        </div>
        <a class="btn btn-primary" href="{{ route('marketing.followups.create') }}">Jadwalkan tindak lanjut</a>
    </div>
    <div class="row row-cols-2 row-cols-lg-5 g-3 mb-4" aria-label="Ringkasan tindak lanjut">
        @foreach ($categories as $key => $label)
            <div class="col">
                <div class="card h-100">
                    <div class="card-body">
                        <a class="stretched-link text-body-secondary text-decoration-none"
                           href="{{ route('marketing.followups.index', array_replace($filters, ['category' => $key])) }}"
                           @if (($filters['category'] ?? '') === $key) aria-current="true" @endif>{{ $label }}</a>
                        <div class="h4 mb-0">{{ number_format($counts[$key], 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <section class="card mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('marketing.followups.index') }}" class="row g-3 align-items-end">
                <div class="col-sm-6 col-lg">
                    <label class="form-label" for="followup-search">Cari lead</label>
                    <input class="form-control" id="followup-search" name="q" type="search" maxlength="160" value="{{ $filters['q'] ?? '' }}">
                </div>
                @foreach (['category' => ['Kategori', $categories], 'channel' => ['Jenis', \App\Models\FollowUp::CHANNELS], 'priority' => ['Prioritas', \App\Models\FollowUp::PRIORITIES]] as $field => [$label, $options])
                    <div class="col-sm-6 col-lg">
                        <label class="form-label" for="followup-{{ $field }}">{{ $label }}</label>
                        <select class="form-select" id="followup-{{ $field }}" name="{{ $field }}">
                            <option value="">Semua</option>
                            @foreach ($options as $key => $option)
                                <option value="{{ $key }}" @selected(($filters[$field] ?? '') === $key)>{{ $option }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <div class="col-auto">
                    <button type="submit" class="btn btn-primary">Terapkan</button>
                    <a href="{{ route('marketing.followups.index') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr><th scope="col">Lead</th><th scope="col">Jenis</th><th scope="col">Jadwal</th><th scope="col">Prioritas</th><th scope="col">Status</th><th scope="col">Tindakan</th></tr>
                </thead>
                <tbody>
                @forelse ($followups as $followup)
                    @php
                        $overdue = $followup->status === 'scheduled' && $followup->due_at->isPast();
                        $label = $overdue ? 'Terlambat' : ($categories[$followup->status] ?? 'Dijadwalkan');
                    @endphp
                    <tr>
                        <th scope="row">
                            @if ($followup->lead)
                                <a href="{{ route('leads.show', $followup->lead) }}">{{ $followup->lead->full_name }}</a>
                            @else
                                Lead tidak tersedia
                            @endif
                        </th>
                        <td>{{ \App\Models\FollowUp::CHANNELS[$followup->channel] ?? ($followup->channel ?: '—') }}</td>
                        <td>@include('leads._time', ['date' => $followup->due_at->setTimezone('Asia/Jakarta')])</td>
                        <td>{{ \App\Models\FollowUp::PRIORITIES[$followup->priority] ?? $followup->priority }}</td>
                        <td><span class="badge {{ $overdue ? 'bg-danger-subtle text-danger-emphasis' : 'bg-secondary-subtle text-secondary-emphasis' }}">{{ $label }}</span></td>
                        <td><a href="{{ route('marketing.followups.edit', $followup) }}" class="btn btn-sm btn-outline-primary">Lihat detail</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-body-secondary p-3">Tidak ada tindak lanjut yang cocok.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $followups->links('leads._pagination') }}
    </section>
@endsection
