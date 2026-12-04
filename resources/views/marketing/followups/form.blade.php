@extends('layouts.admin')

@section('title', $followup ? 'Detail Tindak Lanjut' : 'Jadwalkan Tindak Lanjut')

@section('content')
    @php
        $canContact = $lead?->do_not_contact_at === null;
        $scheduled = $followup?->status === 'scheduled';
        $pageTitle = $followup ? 'Detail tindak lanjut' : 'Jadwalkan tindak lanjut';
    @endphp
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h3 mb-0">{{ $pageTitle }}</h1>
            @if ($lead)
                <a href="{{ route('leads.show', $lead) }}">{{ $lead->full_name }}</a>
            @endif
        </div>
        <a href="{{ route('marketing.followups.index') }}" class="btn btn-outline-secondary">Kembali ke Follow-up Center</a>
    </div>

    @if (! $canContact)
        <p class="alert alert-warning" role="status">Kontak untuk lead ini dinonaktifkan.</p>
    @endif

    <div class="row g-4">
        <div class="col-lg-8">
            <section class="card mb-4">
                <div class="card-header"><h2 class="h5 card-title mb-0">Jadwal</h2></div>
                <div class="card-body">
                    @if ((! $followup || $scheduled) && $canContact)
                        <form method="POST" action="{{ $followup ? route('marketing.followups.update', $followup) : route('marketing.followups.store') }}">
                            @csrf
                            @if ($followup)
                                @method('PATCH')
                            @endif
                            <div class="row g-3">
                                @if (! $followup)
                                    @include('leads._field', ['lead' => null, 'field' => 'lead_id', 'label' => 'Lead', 'required' => true, 'default' => $lead?->id, 'options' => $leads])
                                @endif
                                @include('leads._field', ['lead' => $followup, 'field' => 'channel', 'label' => 'Jenis tindak lanjut', 'required' => true, 'options' => \App\Models\FollowUp::CHANNELS])
                                @include('leads._field', ['lead' => $followup, 'field' => 'priority', 'label' => 'Prioritas', 'required' => true, 'default' => 'normal', 'options' => \App\Models\FollowUp::PRIORITIES])
                                @include('leads._field', ['lead' => null, 'field' => 'due_at', 'label' => 'Tanggal dan jam (WIB)', 'required' => true, 'type' => 'datetime-local', 'maxLength' => 16, 'default' => $followup?->due_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i')])
                                <div class="col-12">
                                    <label class="form-label" for="followup-notes">Catatan persiapan</label>
                                    <textarea @class(['form-control', 'is-invalid' => $errors->has('notes')]) id="followup-notes" name="notes" rows="4" maxlength="5000">{{ old('notes', $followup?->notes) }}</textarea>
                                    @error('notes')<p class="invalid-feedback">{{ $message }}</p>@enderror
                                </div>
                            </div>
                            <button class="btn btn-primary mt-3" type="submit" @disabled(! $followup && $leads->isEmpty())>{{ $followup ? 'Simpan perubahan jadwal' : 'Jadwalkan tindak lanjut' }}</button>
                            @if (! $followup && $leads->isEmpty())
                                <p class="text-body-secondary mt-2 mb-0">Belum ada lead yang dapat dihubungi.</p>
                            @endif
                        </form>
                    @elseif ($followup)
                        <dl class="mb-0">
                            <dt>Jadwal</dt>
                            <dd>@include('leads._time', ['date' => $followup->due_at->setTimezone('Asia/Jakarta')])</dd>
                            <dt>Status</dt>
                            <dd>{{ ['completed' => 'Selesai', 'cancelled' => 'Dibatalkan', 'scheduled' => 'Dijadwalkan'][$followup->status] ?? $followup->status }}</dd>
                            @if ($followup->result)
                                <dt>Hasil</dt>
                                <dd>{{ \App\Models\FollowUp::RESULTS[$followup->result] ?? $followup->result }}</dd>
                            @endif
                            @if ($followup->notes)
                                <dt>Catatan persiapan</dt>
                                <dd class="mb-0">{{ $followup->notes }}</dd>
                            @endif
                        </dl>
                    @endif
                </div>
            </section>

            @if ($scheduled && $canContact)
                <section class="card mb-4">
                    <div class="card-header"><h2 class="h5 card-title mb-0">Konfirmasi hasil komunikasi</h2></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('marketing.followups.complete', $followup) }}">
                            @csrf
                            @method('PATCH')
                            <div class="row g-3">
                                @include('leads._field', ['lead' => null, 'field' => 'result', 'label' => 'Hasil komunikasi', 'required' => true, 'options' => \App\Models\FollowUp::RESULTS])
                                @include('leads._field', ['lead' => null, 'field' => 'next_due_at', 'label' => 'Jadwal selanjutnya (WIB)', 'type' => 'datetime-local', 'maxLength' => 16])
                                <div class="col-12">
                                    <label class="form-label" for="followup-communication">Catatan komunikasi</label>
                                    <textarea @class(['form-control', 'is-invalid' => $errors->has('communication_notes')]) id="followup-communication" name="communication_notes" rows="4" maxlength="5000">{{ old('communication_notes') }}</textarea>
                                    @error('communication_notes')<p class="invalid-feedback">{{ $message }}</p>@enderror
                                </div>
                            </div>
                            <button class="btn btn-primary mt-3" type="submit">Konfirmasi selesai</button>
                        </form>
                    </div>
                </section>
            @endif

            @if ($scheduled)
                <form method="POST" action="{{ route('marketing.followups.cancel', $followup) }}">
                    @csrf
                    @method('PATCH')
                    <button class="btn btn-outline-danger" type="submit">Batalkan jadwal</button>
                </form>
            @endif
        </div>
        @if ($lead)
            <div class="col-lg-4">
                @if ($canContact)
                    <section class="card mb-4">
                        <div class="card-header"><h2 class="h5 card-title mb-0">Komunikasi</h2></div>
                        <div class="card-body d-flex flex-wrap gap-2">
                            @if ($whatsApp = \App\Support\WhatsApp::url($lead->whatsapp))
                                <a class="btn btn-outline-success" target="_blank" rel="noopener noreferrer" href="{{ $whatsApp }}">Buka WhatsApp</a>
                            @endif
                            <a class="btn btn-outline-primary" href="{{ route('marketing.templates.index', array_filter(['lead_id' => $lead->id, 'follow_up_id' => $followup?->id])) }}">Pilih template pesan</a>
                        </div>
                    </section>
                @endif
                @if ($followup)
                    <section class="card">
                        <div class="card-header"><h2 class="h5 card-title mb-0">Riwayat komunikasi</h2></div>
                        <ul class="list-group list-group-flush">
                            @forelse ($history as $activity)
                                <li class="list-group-item text-break">
                                    {!! nl2br(e($activity->notes)) !!}
                                    <small class="d-block text-body-secondary">@include('leads._time', ['date' => $activity->occurred_at->setTimezone('Asia/Jakarta')])</small>
                                </li>
                            @empty
                                <li class="list-group-item text-body-secondary">Belum ada aktivitas komunikasi.</li>
                            @endforelse
                        </ul>
                    </section>
                @endif
            </div>
        @endif
    </div>
@endsection
