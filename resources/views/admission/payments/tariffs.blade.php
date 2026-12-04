@extends('layouts.admin')
@section('title', 'Tarif Program')
@section('content')
    @php use App\Services\AdmissionBilling; @endphp
    <div class="d-flex justify-content-between flex-wrap gap-3 mb-4">
        <h1 class="h3">Tarif program</h1>
        <a class="btn btn-outline-secondary" href="{{ route('admission.payments.index') }}">Kembali ke Pembayaran</a>
    </div>
    <section class="card mb-4"><div class="card-body">
        <h2 class="h5">Tambah preset tarif</h2>
        <p class="text-body-secondary">Preset dapat dipakai kembali untuk program dan periode yang sama.</p>
        <form method="POST" action="{{ route('admission.payments.tariffs.store') }}">
            @csrf
            @php
                $fields = [
                    'name' => ['label' => 'Nama tarif', 'required' => true, 'class' => 'col-12'],
                    'program_id' => ['label' => 'Program', 'type' => 'select', 'options' => $programs, 'required' => true],
                    'admission_period_id' => ['label' => 'Periode', 'type' => 'select', 'options' => $periods, 'required' => true],
                ];
                foreach (AdmissionBilling::COMPONENTS as $key => $label) {
                    $fields[$key] = ['label' => $label.' (Rp)', 'value' => '0', 'required' => $key === 'tuition_fee'];
                }
                $fields['installment_count'] = ['label' => 'Jumlah maksimal cicilan', 'type' => 'number', 'value' => 1, 'required' => true];
                $fields['payment_deadline'] = ['label' => 'Batas pelunasan', 'type' => 'date'];
            @endphp
            <div class="row g-3">@include('marketing.partials.fields', compact('fields'))</div>
            <button class="btn btn-primary mt-3">Simpan tarif</button>
        </form>
    </div></section>
    <section class="card"><div class="card-body">
        <h2 class="h5">Preset tersedia</h2>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th scope="col">Nama tarif</th><th scope="col">Program</th><th scope="col">Periode</th><th scope="col">Cicilan</th><th scope="col">Status</th><th scope="col">Aksi</th></tr></thead>
                <tbody>
                    @forelse ($plans as $plan)
                        <tr>
                            <th scope="row">{{ $plan->name }}</th><td>{{ $plan->program_name }}</td><td>{{ $plan->period_name }}</td><td>{{ $plan->installment_count }}</td>
                            <td><span class="badge text-bg-{{ $plan->is_active ? 'success' : 'secondary' }}">{{ $plan->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td class="d-flex gap-2">@if ($plan->is_active)<a class="btn btn-sm btn-outline-secondary" href="{{ route('admission.payments.create', ['tariff_id' => $plan->id]) }}">Pakai tarif</a>@endif<form method="POST" action="{{ route('admission.payments.tariffs.toggle', $plan->id) }}">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-secondary" type="submit">{{ $plan->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button></form></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-body-secondary">Belum ada tarif program.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $plans->links('leads._pagination') }}
    </div></section>
@endsection
