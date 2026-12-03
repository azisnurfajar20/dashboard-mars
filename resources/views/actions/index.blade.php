@extends('layouts.admin')

@section('title', 'Pusat Tindakan')

@section('content')
    @php
        $taskStatuses = ['open' => 'Terbuka', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'];
        $statusColors = ['open' => 'primary', 'completed' => 'success', 'cancelled' => 'secondary'];
    @endphp

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">Pusat Tindakan</h1>
            <p class="text-muted mb-0">Lihat tugas tindak lanjut dan tandai tugas yang sudah dikerjakan. Tindakan ini tidak mengirim pesan.</p>
        </div>
    </div>

    <div class="row g-4">
        @forelse ($tasks as $task)
            @php
                $contactBlocked = $task->lead?->do_not_contact_at !== null && $task->isContactWork();
                $statusColor = $statusColors[$task->status] ?? 'secondary';
            @endphp
            <div class="col-md-6 col-xl-4">
                <section class="card h-100 text-break" aria-labelledby="task-title-{{ $task->id }}">
                    <div class="card-header">
                        <h2 class="h5 card-title mb-0" id="task-title-{{ $task->id }}">
                            <i class="bi bi-check2-square me-2 text-primary" aria-hidden="true"></i>{{ $task->title }}
                        </h2>
                    </div>
                    <div class="card-body">
                        <dl class="mb-0">
                            <dt>Status</dt>
                            <dd><span class="badge bg-{{ $statusColor }}-subtle text-{{ $statusColor }}-emphasis">{{ $taskStatuses[$task->status] ?? 'Tidak diketahui' }}</span></dd>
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
                    </div>
                    @if ($task->status === 'open')
                        <div class="card-footer text-body-secondary">
                            @if ($contactBlocked)
                                <p class="mb-0">Kontak dinonaktifkan untuk lead ini.</p>
                            @else
                                <form method="POST" action="{{ route('actions.complete', $task->id) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button class="btn btn-primary" type="submit" id="task-complete-{{ $task->id }}"
                                            aria-labelledby="task-complete-{{ $task->id }} task-title-{{ $task->id }}">
                                        <i class="bi bi-check-lg me-2" aria-hidden="true"></i>Tandai selesai
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endif
                </section>
            </div>
        @empty
            <div class="col-12">
                <section class="card" aria-labelledby="actions-empty">
                    <div class="card-header">
                        <h2 class="h5 card-title mb-0" id="actions-empty">Tidak ada tugas di halaman ini</h2>
                    </div>
                    <div class="card-body">
                        <p class="card-text">Tugas yang dapat Anda akses akan muncul di sini.</p>
                    </div>
                </section>
            </div>
        @endforelse
    </div>

    {{ $tasks->links('leads._pagination') }}
@endsection
