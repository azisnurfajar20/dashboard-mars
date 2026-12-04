@extends('layouts.admin')
@section('title', $plan ? 'Ubah Tagihan' : 'Buat Tagihan')
@section('content')
    @php use App\Services\AdmissionBilling; @endphp
    <h1 class="h3 mb-4">@yield('title')</h1>
    <div class="card"><div class="card-body">
        @if (! $plan && $registrations->isEmpty())
            <p class="mb-0">Belum ada registrasi aktif yang memerlukan tagihan.</p>
        @else
            <form method="POST" action="{{ $plan ? route('admission.payments.update', $plan) : route('admission.payments.store') }}">
                @csrf
                @if ($plan) @method('PATCH') @endif
                @php
                    $fields = $plan ? [] : [
                        'registration_id' => ['label' => 'Registrasi', 'type' => 'select', 'options' => $registrations->mapWithKeys(fn ($item) => [$item->id => $item->full_name.' · '.$item->program_name]), 'required' => true, 'value' => $selected, 'class' => 'col-12'],
                    ];
                    if (! $plan && $tariffs->isNotEmpty()) {
                        $fields['tariff_id'] = ['label' => 'Preset tarif untuk nominal biaya', 'type' => 'select', 'empty' => 'Isi biaya secara manual',
                            'value' => $tariff?->id, 'options' => $tariffs->mapWithKeys(fn ($tariff) => [$tariff->id => $tariff->name.' · '.$tariff->program_name.' · '.$tariff->period_name]), 'class' => 'col-12'];
                    }
                    $fields['name'] = ['label' => 'Judul tagihan', 'value' => $plan?->name, 'required' => true, 'class' => 'col-12'];
                    foreach (AdmissionBilling::COMPONENTS as $key => $label) {
                        $fields[$key] = ['label' => $label.' (Rp)', 'value' => $plan?->{$key} ?? ($tariff ?? null)?->{$key} ?? '0', 'required' => $key === 'tuition_fee'];
                    }
                    $fields += [
                        'custom_amounts' => ['label' => 'Nominal cicilan khusus (pisahkan dengan spasi atau baris baru)', 'type' => 'textarea', 'class' => 'col-12', 'value' => $plan?->installments()->orderBy('sequence')->get()->pluck('amount')->implode(' ')],
                        'installment_count' => ['label' => 'Jumlah cicilan (1–60)', 'type' => 'number', 'value' => $plan?->installment_count ?? ($tariff ?? null)?->installment_count ?? 1, 'required' => true],
                        'first_due_on' => ['label' => 'Jatuh tempo pertama', 'type' => 'date', 'value' => $plan?->installments()->orderBy('sequence')->first()?->due_on?->toDateString(), 'required' => true],
                        'payment_deadline' => ['label' => 'Batas pelunasan', 'type' => 'date', 'value' => ($plan ?? $tariff ?? null)?->payment_deadline?->toDateString(), 'required' => true],
                    ];
                    if ($plan) {
                        $fields['reason'] = ['label' => 'Alasan koreksi', 'class' => 'col-12', 'required' => true];
                    }
                @endphp
                <p class="text-body-secondary">Preset tarif mengisi komponen biaya. Jumlah cicilan dan batas pelunasan harus mengikuti ketentuan tarif. Masukkan nominal tanpa pemisah ribuan. Gunakan titik untuk desimal. Kosongkan nominal cicilan khusus untuk membagi tagihan secara merata. Sistem menyusun tenggat di antara dua tanggal yang dipilih.</p>
                <div class="row g-3">@include('marketing.partials.fields', compact('fields'))</div>
                <div class="d-flex gap-2 mt-4">
                    <button class="btn btn-primary">Simpan</button>
                    <a class="btn btn-outline-secondary" href="{{ $plan ? route('admission.payments.show', $plan) : route('admission.payments.index') }}">Batal</a>
                </div>
            </form>
        @endif
    </div></div>
@endsection
