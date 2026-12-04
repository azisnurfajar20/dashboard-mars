@extends('layouts.admin')
@section('title', 'Pembayaran')
@section('content')
    @php use App\Services\AdmissionBilling; @endphp
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h1 class="h3 mb-0">Pembayaran</h1>
        <div class="d-flex gap-2 flex-wrap">
            <a class="btn btn-outline-secondary" href="{{ route('admission.payments.export', $filters) }}">Ekspor CSV</a>
            @can('mars.admission.finance')
                <a class="btn btn-outline-secondary" href="{{ route('admission.payments.tariffs') }}">Tarif program</a>
                <a class="btn btn-primary" href="{{ route('admission.payments.create') }}">Buat tagihan</a>
            @endcan
        </div>
    </div>
    <div class="row g-3 mb-4">
        @foreach ($totals as $label => $value)
            <div class="col-6 col-lg-3">
                <div class="card h-100"><div class="card-body">
                    <div class="small text-body-secondary">{{ $label }}</div>
                    <div class="h5 mb-0 text-break">{{ $value }}</div>
                </div></div>
            </div>
        @endforeach
    </div>
    <div class="card mb-4"><div class="card-body">
        <form method="GET" class="row g-3 align-items-end">
            @include('marketing.partials.fields', ['fields' => [
                'q' => ['label' => 'Cari peserta atau invoice', 'type' => 'search', 'value' => $filters['q'] ?? null, 'class' => 'col-md-3'],
                'program_id' => ['label' => 'Program', 'type' => 'select', 'options' => $programs, 'value' => $filters['program_id'] ?? null, 'empty' => 'Semua', 'class' => 'col-md-2'],
                'period_id' => ['label' => 'Periode', 'type' => 'select', 'options' => $periods, 'value' => $filters['period_id'] ?? null, 'empty' => 'Semua', 'class' => 'col-md-2'],
                'status' => ['label' => 'Status', 'type' => 'select', 'options' => AdmissionBilling::STATES, 'value' => $filters['status'] ?? null, 'empty' => 'Semua', 'class' => 'col-md-3'],
            ]])
            <div class="col-auto"><button class="btn btn-primary">Terapkan</button></div>
        </form>
    </div></div>
    <div class="card mb-4"><div class="card-body"><div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <caption class="visually-hidden">Daftar tagihan peserta</caption>
            <thead><tr><th scope="col">Invoice</th><th scope="col">Peserta</th><th scope="col">Program</th><th scope="col">Total</th><th scope="col">Dibayar</th><th scope="col">Sisa</th><th scope="col">Status</th></tr></thead>
            <tbody>
                @forelse ($plans as $row)
                    <tr>
                        <th scope="row"><a href="{{ route('admission.payments.show', $row['plan']) }}">{{ $row['plan']->invoiceLabel() }}</a><div class="small text-body-secondary fw-normal">{{ $row['plan']->name }}</div></th>
                        <td>{{ $row['plan']->participant }}</td>
                        <td>{{ $row['plan']->program_name }}</td>
                        <td>{{ AdmissionBilling::rupiah($row['total']) }}</td>
                        <td>{{ AdmissionBilling::rupiah($row['verified']) }}</td>
                        <td>{{ AdmissionBilling::rupiah($row['balance']) }}</td>
                        <td><span class="badge bg-secondary">{{ AdmissionBilling::STATES[$row['status']] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-body-secondary">Belum ada tagihan yang cocok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div></div></div>
    {{ $plans->links('leads._pagination') }}
    <div class="card mt-4"><div class="card-body">
        <h2 class="h5">Pembayaran terbaru</h2>
        @forelse ($recent as $transaction)
            <div class="py-2">
                <a href="{{ route('admission.payments.show', $transaction->plan_id) }}">{{ $transaction->reference_number ?? 'TRX-'.$transaction->id }}</a>
                · {{ AdmissionBilling::rupiah(AdmissionBilling::cents($transaction->amount)) }} · {{ AdmissionBilling::TRANSACTION_STATES[$transaction->status] ?? $transaction->status }}
            </div>
        @empty
            <p class="text-body-secondary mb-0">Belum ada transaksi.</p>
        @endforelse
    </div></div>
@endsection
