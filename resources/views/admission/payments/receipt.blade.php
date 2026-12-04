@extends('layouts.admin')
@section('title', 'Kuitansi')
@section('content')
    @php use App\Services\AdmissionBilling; @endphp
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
        <h1 class="h3 mb-0">Kuitansi pembayaran</h1>
        <a class="btn btn-outline-secondary d-print-none" href="{{ route('admission.payments.show', $plan) }}">Kembali</a>
    </div>
    <article class="card"><div class="card-body">
        <dl class="row mb-0">
            @foreach ([
                'Nomor referensi' => $transaction->reference_number ?? 'TRX-'.$transaction->id,
                'Nomor invoice' => $plan->invoiceLabel(), 'Peserta' => $plan->participant, 'Program' => $plan->program_name,
                'Nominal' => AdmissionBilling::rupiah(AdmissionBilling::cents($transaction->amount)),
                'Diterima' => $transaction->received_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
                'Diverifikasi oleh' => $transaction->verifier?->name ?? '—',
                'Verifikasi' => $transaction->verified_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i'),
            ] as $label => $value)
                <dt class="col-sm-5">{{ $label }}</dt><dd class="col-sm-7">{{ $value }}</dd>
            @endforeach
        </dl>
        <p class="small text-body-secondary mb-0 d-print-none">Gunakan fitur cetak browser untuk menyimpan atau mencetak kuitansi ini.</p>
    </div></article>
@endsection
