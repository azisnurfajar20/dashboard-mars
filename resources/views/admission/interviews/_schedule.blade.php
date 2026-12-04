@php
    $isEdit = isset($interview);
    $fields = [
        'interviewer_id' => ['label' => 'Interviewer', 'type' => 'select', 'options' => $interviewers, 'value' => $interview->interviewer_id ?? null, 'required' => true],
        'mode' => ['label' => 'Metode', 'type' => 'select', 'options' => \App\Models\AdmissionInterview::MODES, 'value' => $interview->mode ?? null, 'required' => true],
        'starts_at' => ['label' => 'Mulai (WIB)', 'type' => 'datetime-local', 'value' => $isEdit ? $interview->starts_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i') : null, 'required' => true],
        'ends_at' => ['label' => 'Selesai (WIB)', 'type' => 'datetime-local', 'value' => $isEdit ? $interview->ends_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i') : null, 'required' => true],
        'location_or_link' => ['label' => 'Lokasi, nomor telepon, atau link rapat', 'value' => $interview->location_or_link ?? null, 'required' => true],
        'notes' => ['label' => 'Catatan', 'type' => 'textarea', 'value' => $interview->notes ?? null],
    ];
@endphp
<div class="row g-3">
    @include('marketing.partials.fields', ['fields' => $fields])
</div>
