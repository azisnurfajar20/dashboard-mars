@extends('layouts.admin')

@section('title', 'Pratinjau Template Pesan')

@section('content')
    <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-0">{{ $template->title }}</h1>
            <p class="text-muted mb-0">{{ \App\Models\MessageTemplate::CATEGORIES[$template->category] ?? $template->category }}</p>
        </div>
        @if ($canManage)
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-outline-secondary" href="{{ route('marketing.templates.edit', $template) }}">Edit</a>
                <form method="POST" action="{{ route('marketing.templates.duplicate', $template) }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-secondary">Duplikat</button>
                </form>
                @if ($template->is_active)
                    <form method="POST" action="{{ route('marketing.templates.destroy', $template) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger">Nonaktifkan</button>
                    </form>
                @endif
            </div>
        @endif
    </div>
    <div class="row g-4">
        <div class="col-lg-8">
            <section class="card">
                <div class="card-header"><h2 class="h5 card-title mb-0">Pratinjau pesan</h2></div>
                <div class="card-body">
                    <form method="GET" action="{{ route('marketing.templates.preview', $template) }}" class="row g-3">
                        @if ($followup)
                            <input type="hidden" name="follow_up_id" value="{{ $followup->id }}">
                            <div class="col-12">
                                Lead <a href="{{ route('leads.show', $lead) }}">{{ $lead->full_name }}</a>
                            </div>
                        @else
                            @include('leads._field', ['lead' => null, 'field' => 'lead_id', 'label' => 'Lead', 'options' => $leads, 'default' => $lead?->id])
                        @endif
                        @foreach (['tanggal' => ['date', 10], 'jam' => ['time', 5], 'link_pendaftaran' => ['url', 512], 'link_grup' => ['url', 512], 'nama_lembaga' => ['text', 160]] as $key => [$type, $max])
                            @if (in_array($key, $used, true))
                                @include('leads._field', [
                                    'lead' => null, 'field' => $key, 'label' => \App\Models\MessageTemplate::VARIABLES[$key],
                                    'type' => $type, 'default' => $values[$key], 'maxLength' => $max,
                                ])
                            @endif
                        @endforeach
                        <div class="col-12"><button type="submit" class="btn btn-outline-primary">Perbarui pratinjau</button></div>
                    </form>

                    @if (! $template->is_active)
                        <p class="alert alert-secondary mt-3">Aktifkan template sebelum menggunakan pesan.</p>
                    @elseif ($lead?->do_not_contact_at)
                        <p class="alert alert-warning mt-3">Kontak untuk lead ini dinonaktifkan.</p>
                    @endif
                    @if ($missing !== [])
                        <div class="alert alert-warning mt-3" role="status">
                            Lengkapi nilai untuk
                            @foreach ($missing as $key)
                                <code>&#123;&#123;{{ $key }}&#125;&#125;</code>{{ $loop->last ? '.' : ',' }}
                            @endforeach
                        </div>
                    @endif
                    <label for="template-preview-text" class="form-label mt-3">Isi pesan untuk WhatsApp</label>
                    <textarea class="form-control" id="template-preview-text" rows="8" readonly>{{ $message }}</textarea>
                    @if ($template->is_active && ! $lead?->do_not_contact_at && $missing === [])
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <form method="POST" action="{{ route('marketing.templates.use', ['template' => $template] + $contextQuery + $overrides) }}"
                                  data-copy-form data-copy-source="template-preview-text" data-copy-feedback="template-copy-status">
                                @csrf
                                <input type="hidden" name="action" value="copy">
                                <button type="submit" class="btn btn-primary" hidden>Salin pesan</button>
                            </form>
                            @if ($whatsAppUrl)
                                <form method="POST" action="{{ route('marketing.templates.use', ['template' => $template] + $contextQuery + $overrides) }}"
                                      target="_blank" rel="noopener noreferrer">
                                    @csrf
                                    <input type="hidden" name="action" value="whatsapp">
                                    <button type="submit" class="btn btn-outline-success">Buka WhatsApp</button>
                                </form>
                            @endif
                        </div>
                        <p class="text-body-secondary mt-2 mb-0" id="template-copy-status" role="status"></p>
                    @endif
                </div>
            </section>
        </div>
        <div class="col-lg-4">
            <section class="card">
                <div class="card-header"><h2 class="h5 card-title mb-0">Riwayat penggunaan</h2></div>
                <ul class="list-group list-group-flush">
                    @forelse ($usage as $entry)
                        <li class="list-group-item">
                            {{ $entry->action === 'message_template_copied' ? 'Pesan disalin' : 'WhatsApp dibuka' }}
                            <small class="d-block text-body-secondary">
                                @include('leads._time', ['date' => \Carbon\CarbonImmutable::parse($entry->occurred_at)->setTimezone('Asia/Jakarta')])
                            </small>
                        </li>
                    @empty
                        <li class="list-group-item text-body-secondary">Belum ada penggunaan yang tercatat.</li>
                    @endforelse
                </ul>
            </section>
            <a href="{{ route('marketing.templates.index', $contextQuery) }}" class="btn btn-outline-secondary mt-3">Kembali ke pustaka</a>
        </div>
    </div>
@endsection
