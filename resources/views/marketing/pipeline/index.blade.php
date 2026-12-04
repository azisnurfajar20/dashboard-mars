@extends('layouts.admin')

@section('title', 'Pipeline')

@section('content')
    <div class="d-flex justify-content-between flex-wrap align-items-center gap-3 mb-4">
        <h1 class="h3 mb-0">Pipeline</h1>
        @include('marketing.pipeline._navigation')
    </div>

    @include('marketing.pipeline._filters', ['filterAction' => route('marketing.pipeline.index')])

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <p class="text-body-secondary small mb-2">Geser kartu ke tahap lain atau gunakan menu Ubah tahap pada kartu.</p>
    <div class="row g-3 flex-nowrap overflow-x-auto pb-3" data-pipeline-board>
        @foreach ($columns as $stage => $column)
            <section class="col-10 col-sm-6 col-lg-4 col-xxl-3" aria-labelledby="stage-{{ $stage }}"
                     @unless ($stage === '_unmapped') data-stage="{{ $stage }}" @endunless>
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2 class="h5 card-title mb-0" id="stage-{{ $stage }}">{{ $column['label'] }}</h2>
                        <span class="badge bg-primary-subtle text-primary-emphasis">{{ $column['leads']->total() }}</span>
                    </div>
                    <div class="card-body">
                        @forelse ($column['leads'] as $lead)
                            <article class="card mb-3" draggable="true" data-pipeline-lead>
                                <div class="card-body">
                                    <h3 class="h6 card-title text-break"><a href="{{ route('leads.show', $lead->id) }}">{{ $lead->full_name }}</a></h3>
                                    <div class="mb-2">@include('marketing.pipeline._priority')</div>
                                    <p class="small mb-1 text-break">PIC {{ $lead->assignedUser?->name ?? 'belum ditentukan' }}</p>
                                    <p class="small text-body-secondary mb-2">Tindak lanjut @include('leads._time', ['date' => $lead->next_follow_up_at])</p>
                                    <details>
                                        <summary class="small">Ubah tahap</summary>
                                        <div class="pt-2">@include('marketing.pipeline._stage-form')</div>
                                    </details>
                                </div>
                            </article>
                        @empty
                            <p class="mb-0 text-body-secondary">Tidak ada lead di tahap ini.</p>
                        @endforelse
                    </div>
                    @if ($column['leads']->hasPages() || ! $column['leads']->onFirstPage())
                        <nav class="card-footer d-flex flex-wrap align-items-center gap-2" aria-label="Halaman {{ $column['label'] }}">
                            @if ($column['leads']->previousPageUrl())
                                <a class="btn btn-sm btn-outline-secondary" href="{{ $column['leads']->previousPageUrl() }}">Sebelumnya</a>
                            @endif
                            @if ($column['leads']->nextPageUrl())
                                <a class="btn btn-sm btn-outline-secondary" href="{{ $column['leads']->nextPageUrl() }}">Berikutnya</a>
                            @endif
                        </nav>
                    @endif
                </div>
            </section>
        @endforeach
    </div>

    <script type="module">
        const board = document.querySelector('[data-pipeline-board]');
        let movingCard = null;

        board.addEventListener('dragstart', (event) => {
            if (!event.target.matches('[data-pipeline-lead]')) return;

            movingCard = event.target;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', movingCard.querySelector('h3').textContent.trim());
        });

        board.addEventListener('dragend', () => { movingCard = null; });

        board.addEventListener('dragover', (event) => {
            const column = event.target.closest('[data-stage]');
            if (movingCard && column && !column.contains(movingCard)) {
                event.preventDefault();
                event.dataTransfer.dropEffect = 'move';
            }
        });

        board.addEventListener('drop', (event) => {
            const column = event.target.closest('[data-stage]');
            if (!movingCard || !column || column.contains(movingCard)) return;
            event.preventDefault();

            const form = movingCard.querySelector('[data-stage-form]');
            const stage = column.dataset.stage;
            if (stage === 'registered') {
                const confirmed = window.confirm('Apakah pendaftaran lead ini sudah dikonfirmasi?');
                if (!confirmed) return;
                form.elements.registration_confirmed.checked = true;
            } else {
                form.elements.registration_confirmed.checked = false;
            }

            form.elements.stage.value = stage;
            form.requestSubmit();
        });
    </script>
@endsection
