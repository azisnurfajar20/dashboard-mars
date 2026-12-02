@extends('layouts.admin')

@section('title', 'Pusat Tindakan')

@section('content')
    @php
        $taskStatuses = ['open' => 'Terbuka', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'];
    @endphp

    <header class="mb-4">
        <h1 class="h3 mb-0">Pusat Tindakan</h1>
        <p class="mb-0 text-body-secondary">Lihat tugas tindak lanjut dan tandai tugas yang sudah dikerjakan. Tindakan ini tidak mengirim pesan.</p>
    </header>

    @if ($tasks->isEmpty())
        <section class="card mb-4" aria-labelledby="actions-empty">
            <div class="card-body">
                <h2 class="h5" id="actions-empty">Tidak ada tugas di halaman ini</h2>
                <p class="mb-0 text-body-secondary">Tugas yang dapat Anda akses akan muncul di sini.</p>
            </div>
        </section>
    @else
        <ul class="list-unstyled mars-field-grid mb-4" role="list" aria-label="Daftar tugas">
            @foreach ($tasks as $task)
                @php($contactBlocked = $task->lead?->do_not_contact_at !== null && $task->isContactWork())
                <li class="card mars-wrap">
                    <div class="card-body d-flex flex-column">
                        <h2 class="h5 card-title" id="task-title-{{ $task->id }}"><i class="bi bi-check2-square me-2" aria-hidden="true"></i>{{ $task->title }}</h2>
                        <dl class="mb-3">
                            <dt>Status</dt>
                            <dd>{{ $taskStatuses[$task->status] ?? 'Tidak diketahui' }}</dd>
                            <dt>Lead</dt>
                            <dd>
                                @if ($task->lead)
                                    <a href="{{ route('leads.show', $task->lead->id) }}">{{ $task->lead->full_name }}</a>
                                @else
                                    Tidak tersedia
                                @endif
                            </dd>
                            <dt>Tenggat</dt>
                            <dd>@include('leads._time', ['date' => $task->due_at])</dd>
                            @if ($task->status === 'completed' && $task->completed_at)
                                <dt>Diselesaikan pada</dt>
                                <dd>@include('leads._time', ['date' => $task->completed_at])</dd>
                            @endif
                        </dl>
                        @if ($task->status === 'open' && $contactBlocked)
                            <p class="mb-0 mt-auto text-body-secondary">Kontak dinonaktifkan untuk lead ini.</p>
                        @elseif ($task->status === 'open')
                            <form class="mt-auto" method="POST" action="{{ route('actions.complete', $task->id) }}">
                                @csrf
                                @method('PATCH')
                                <button class="btn btn-primary" type="submit" id="task-complete-{{ $task->id }}"
                                        aria-labelledby="task-complete-{{ $task->id }} task-title-{{ $task->id }}"><i class="bi bi-check-lg me-2" aria-hidden="true"></i>Tandai selesai</button>
                            </form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    {{ $tasks->links('leads._pagination') }}
@endsection
