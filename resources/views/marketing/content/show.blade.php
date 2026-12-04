@extends('layouts.admin')
@section('title', 'Detail Konten')
@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h1 class="h3 mb-0 text-break">{{ $plan->title }}</h1>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('marketing.content.index') }}">Kembali</a>
            <a class="btn btn-primary" href="{{ route('marketing.content.edit', $plan) }}">Edit</a>
            <form method="POST" action="{{ route('marketing.content.duplicate', $plan) }}">
                @csrf
                <button class="btn btn-outline-secondary">Duplikat</button>
            </form>
        </div>
    </div>
    <div class="card mb-4"><div class="card-body">
        <dl class="row g-2">
            @foreach ([
                'Kategori' => $plan->category?->name, 'Status' => config('mars_marketing.content_statuses.'.$plan->status, $plan->status),
                'Channel' => config('mars_marketing.channels.'.$plan->distribution_channel, $plan->distribution_channel),
                'Jadwal WIB' => $plan->scheduled_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i'),
                'Publikasi dikonfirmasi (WIB)' => $plan->published_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i'),
                'Target' => $plan->target_audience, 'PIC' => $plan->assignee?->name, 'Ajakan bertindak' => $plan->call_to_action,
                'Catatan' => $plan->notes,
            ] as $label => $value)
                <dt class="col-sm-4">{{ $label }}</dt><dd class="col-sm-8 text-break">{{ $value ?: '—' }}</dd>
            @endforeach
        </dl>
        @if ($plan->support_url)
            <a href="{{ $plan->support_url }}" rel="noopener noreferrer">Buka link pendukung</a>
        @endif
        @if ($plan->media_path && str_starts_with($plan->media_path, 'marketing-content/'))
            <a class="btn btn-outline-secondary" href="{{ route('marketing.content.attachment', $plan) }}">Unduh lampiran</a>
        @endif
        <div class="mt-3">
            <label for="content-caption" class="form-label">Preview caption</label>
            <textarea id="content-caption" class="form-control" rows="6" readonly>{{ $plan->caption }}</textarea>
            @if (filled($plan->caption))
                <button class="btn btn-outline-secondary mt-2" type="button" data-copy-source="content-caption" data-copy-feedback="caption-feedback" hidden>Salin caption</button>
                <span class="small ms-2" id="caption-feedback" role="status"></span>
            @endif
        </div>
    </div></div>
    <div class="card mb-4"><div class="card-body">
        <h2 class="h5">Riwayat konten</h2>
        @forelse ($history as $entry)
            <p class="mb-2">{{ [
                'content.created' => 'Dibuat', 'content.updated' => 'Diperbarui', 'content.duplicated' => 'Disalin',
            ][$entry->action] ?? $entry->action }} · {{ $entry->actor_name ?? 'Akun lama' }} · {{ \Carbon\CarbonImmutable::parse($entry->occurred_at, config('app.timezone'))->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</p>
        @empty
            <p class="mb-0 text-body-secondary">Belum ada riwayat.</p>
        @endforelse
        {{ $history->links('leads._pagination') }}
    </div></div>
    <form method="POST" action="{{ route('marketing.content.destroy', $plan) }}">
        @csrf @method('DELETE')
        <button class="btn btn-outline-danger">Hapus konten</button>
    </form>
@endsection
