@extends('layouts.admin')
@section('title', 'Template Pesan Penerimaan')
@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h3 mb-0">Template Pesan Penerimaan</h1>
        <a class="btn btn-outline-secondary" href="{{ $backUrl }}">Kembali</a>
    </div>
    <div class="card"><div class="card-body">
        <p>{{ $application->registration_number }} · {{ $application->full_name }} · {{ $application->program_name }}</p>
        @if ($templates->isEmpty())
            <p class="mb-0 text-body-secondary">Belum ada template aktif untuk jenis pesan ini.</p>
        @else
            <form method="GET" action="{{ $actionUrl }}">
                <div class="row g-3">
                    @include('marketing.partials.fields', ['fields' => [
                        'template' => ['label' => 'Template', 'type' => 'select', 'options' => $templates, 'value' => $template?->id, 'required' => true],
                    ]])
                </div>
                <button class="btn btn-outline-primary mt-2">Pratinjau</button>
            </form>
        @endif
        @if ($rendered)
            <label for="admission-message" class="form-label mt-3">Pesan</label>
            <textarea class="form-control" id="admission-message" rows="8" readonly>{{ $rendered['message'] }}</textarea>
            @if ($rendered['missing'] !== [])
                <p class="text-danger mt-2">Variabel yang belum memiliki nilai: {{ implode(', ', $rendered['missing']) }}.</p>
            @else
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <form method="POST" action="{{ $actionUrl }}" data-copy-source="admission-message" data-copy-feedback="admission-copy">
                        @csrf
                        <input type="hidden" name="template" value="{{ $template->id }}">
                        <input type="hidden" name="action" value="copy">
                        <button type="submit" class="btn btn-outline-secondary" hidden>Salin pesan</button>
                    </form>
                    @if (\App\Support\WhatsApp::url($application->whatsapp))
                        <form method="POST" action="{{ $actionUrl }}">
                            @csrf
                            <input type="hidden" name="template" value="{{ $template->id }}">
                            <input type="hidden" name="action" value="whatsapp">
                            <button class="btn btn-primary">Buka WhatsApp</button>
                        </form>
                    @endif
                    <span id="admission-copy" class="align-self-center" role="status"></span>
                </div>
            @endif
        @endif
    </div></div>
@endsection
