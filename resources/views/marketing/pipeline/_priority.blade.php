@php
    $color = ['hot' => 'danger', 'warm' => 'warning', 'cold' => 'info'][$lead->priority] ?? 'secondary';
@endphp
<span class="badge bg-{{ $color }}-subtle text-{{ $color }}-emphasis">{{ ucfirst($lead->priority ?? '—') }}</span>
