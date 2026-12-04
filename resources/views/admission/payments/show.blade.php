@extends('layouts.admin')
@section('title', 'Detail Pembayaran')
@section('content')
    @php use App\Services\AdmissionBilling; @endphp
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
        <div>
            <h1 class="h3 text-break">{{ $plan->invoiceLabel() }}</h1>
            <p class="text-body-secondary mb-0">{{ $plan->participant }} · {{ $plan->program_name }}@if ($plan->batch_name) · {{ $plan->batch_name }} @endif</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a class="btn btn-outline-secondary" href="{{ route('admission.payments.index') }}">Kembali</a>
            @if (Route::has('admission.registrations.show'))
                <a class="btn btn-outline-secondary" href="{{ route('admission.registrations.show', $plan->linked_registration_id) }}">Lihat registrasi</a>
            @endif
            @if ($reminder)
                <a class="btn btn-outline-secondary" href="{{ $reminder }}" rel="noopener noreferrer">Pengingat WhatsApp</a>
            @endif
            @can('mars.admission.finance')
                @if ($canRevise && ! $plan->cancelled_at)
                    <a class="btn btn-outline-secondary" href="{{ route('admission.payments.edit', $plan) }}">Ubah nominal</a>
                @endif
            @endcan
        </div>
    </div>
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    <section class="card mb-4"><div class="card-body">
        <h2 class="h5">{{ $plan->name }}</h2>
        <dl class="row mb-0">
            @foreach ([
                'Beban kotor' => $totals['charges'], 'Total potongan' => $totals['discount'],
                'Total tagihan' => $totals['total'], 'Pembayaran terverifikasi' => $totals['verified'],
                'Sisa pembayaran' => $totals['balance'], 'Saldo lebih' => $totals['surplus'],
            ] as $label => $value)
                <dt class="col-sm-5">{{ $label }}</dt><dd class="col-sm-7">{{ AdmissionBilling::rupiah($value) }}</dd>
            @endforeach
            <dt class="col-sm-5">Status tagihan</dt><dd class="col-sm-7">{{ AdmissionBilling::STATES[$totals['status']] }}</dd>
            <dt class="col-sm-5">Batas pelunasan</dt><dd class="col-sm-7 mb-0">{{ $plan->payment_deadline?->format('d/m/Y') ?? '—' }}</dd>
        </dl>
    </div></section>
    @forelse ($installments as $installment)
        <section class="card mb-3">
            <div class="card-header">
                <h2 class="h5 mb-0">Cicilan {{ $installment->sequence }} · {{ AdmissionBilling::rupiah(AdmissionBilling::cents($installment->amount)) }}</h2>
                <small>Jatuh tempo {{ $installment->due_on->format('d/m/Y') }}</small>
            </div>
            <div class="card-body">
                @forelse ($installment->payments->sortByDesc('received_at') as $transaction)
                    <div class="border-bottom pb-3 mb-3">
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <strong>{{ $transaction->reference_number ?? 'TRX-'.$transaction->id }}</strong>
                            {{ AdmissionBilling::rupiah(AdmissionBilling::cents($transaction->amount)) }}
                            <span class="badge bg-secondary">{{ AdmissionBilling::TRANSACTION_STATES[$transaction->status] ?? $transaction->status }}</span>
                        </div>
                        <p class="small text-body-secondary mb-2">
                            {{ $transaction->received_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                            · {{ AdmissionBilling::METHODS[$transaction->method] ?? $transaction->method ?? '—' }}
                            @if ($transaction->verified_by) · {{ $transaction->verifier?->name }} @endif
                        </p>
                        @if ($transaction->notes) <p class="mb-2 text-break">{{ $transaction->notes }}</p> @endif
                        <div class="d-flex flex-wrap gap-2">
                            @if ($transaction->status === 'verified')
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('admission.payments.receipt', [$plan, $transaction]) }}">Kuitansi</a>
                            @endif
                            @can('mars.admission.finance')
                                @if ($transaction->proof_private_path && str_starts_with($transaction->proof_private_path, 'admission/payment-proofs/'))
                                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admission.payments.proof', [$plan, $transaction]) }}">Unduh bukti</a>
                                @endif
                            @endcan
                        </div>
                        @can('mars.admission.finance')
                            @if (! $plan->cancelled_at && in_array($transaction->status, ['pending', 'verified'], true))
                                <form method="POST" action="{{ route('admission.payments.transition', [$plan, $transaction]) }}" class="row g-2 align-items-end mt-2">
                                    @csrf @method('PATCH')
                                    <div class="col-sm-4">
                                        <label class="form-label" for="action-{{ $transaction->id }}">Tindakan</label>
                                        <select name="action" id="action-{{ $transaction->id }}" class="form-select">
                                            @if ($transaction->status === 'pending')
                                                <option value="verified">Verifikasi</option><option value="rejected">Tolak</option>
                                            @else
                                                <option value="voided">Void transaksi</option><option value="refunded">Catat refund penuh</option>
                                            @endif
                                        </select>
                                    </div>
                                    <div class="col-sm-5"><label for="reason-{{ $transaction->id }}" class="form-label">Alasan koreksi / penolakan</label><input id="reason-{{ $transaction->id }}" class="form-control" name="reason" maxlength="1000"></div>
                                    <div class="col-auto"><button class="btn btn-outline-primary">Proses</button></div>
                                </form>
                            @endif
                        @endcan
                    </div>
                @empty
                    <p class="text-body-secondary">Belum ada transaksi pada cicilan ini.</p>
                @endforelse
                @can('mars.admission.finance')
                    @if (! $plan->cancelled_at)
                        <details class="mb-3">
                            <summary>Catat pembayaran</summary>
                            <form method="POST" enctype="multipart/form-data" action="{{ route('admission.payments.record', [$plan, $installment]) }}" class="row g-3 mt-2">
                                @csrf
                                @php($prefix = 'record-'.$installment->id.'-')
                                <div class="col-md-6"><label class="form-label" for="{{ $prefix }}ref">Nomor referensi</label><input class="form-control" id="{{ $prefix }}ref" name="reference_number" maxlength="100" required></div>
                                <div class="col-md-6"><label class="form-label" for="{{ $prefix }}amount">Nominal (Rp tanpa pemisah ribuan)</label><input class="form-control" id="{{ $prefix }}amount" name="amount" inputmode="decimal" required></div>
                                <div class="col-md-6"><label class="form-label" for="{{ $prefix }}method">Metode</label><select class="form-select" id="{{ $prefix }}method" name="method" required>@foreach (AdmissionBilling::METHODS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
                                <div class="col-md-6"><label class="form-label" for="{{ $prefix }}at">Diterima (WIB)</label><input class="form-control" id="{{ $prefix }}at" name="received_at" type="datetime-local" value="{{ now('Asia/Jakarta')->format('Y-m-d\TH:i') }}" required></div>
                                <div class="col-md-6"><label class="form-label" for="{{ $prefix }}proof">Bukti (gambar atau PDF, maksimal 10 MB)</label><input class="form-control" id="{{ $prefix }}proof" name="proof" type="file"></div>
                                <div class="col-md-6"><label class="form-label" for="{{ $prefix }}notes">Catatan</label><input class="form-control" id="{{ $prefix }}notes" name="notes" maxlength="4000"></div>
                                <div class="col-auto"><button class="btn btn-primary">Simpan pembayaran</button></div>
                            </form>
                        </details>
                        <details>
                            <summary>Ubah jatuh tempo</summary>
                            <form method="POST" action="{{ route('admission.payments.reschedule', [$plan, $installment]) }}" class="row g-2 align-items-end mt-2">
                                @csrf @method('PATCH')
                                <div class="col-sm-4"><label class="form-label" for="due-{{ $installment->id }}">Jatuh tempo baru</label><input class="form-control" type="date" id="due-{{ $installment->id }}" name="due_on" value="{{ $installment->due_on->toDateString() }}" required></div>
                                <div class="col-sm-5"><label class="form-label" for="due-reason-{{ $installment->id }}">Alasan</label><input class="form-control" id="due-reason-{{ $installment->id }}" name="reason" maxlength="1000" required></div>
                                <div class="col-auto"><button class="btn btn-outline-primary">Simpan</button></div>
                            </form>
                        </details>
                    @endif
                @endcan
            </div>
        </section>
    @empty
        <p class="text-body-secondary">Belum ada cicilan untuk tagihan ini.</p>
    @endforelse
    @can('mars.admission.finance')
        @if (! $plan->cancelled_at)
            <details class="card mb-3">
                <summary class="card-header">Batalkan tagihan</summary>
                <div class="card-body">
                    <form method="POST" action="{{ route('admission.payments.cancel', $plan) }}" class="row g-2 align-items-end">
                        @csrf @method('PATCH')
                        <div class="col-sm-7"><label class="form-label" for="cancel-reason">Alasan pembatalan</label><input id="cancel-reason" class="form-control" name="reason" maxlength="1000" required></div>
                        <div class="col-auto"><button class="btn btn-outline-danger">Batalkan tagihan</button></div>
                    </form>
                </div>
            </details>
        @endif
    @endcan
    <section class="card"><div class="card-body">
        <h2 class="h5">Riwayat perubahan</h2>
        @forelse ($history as $entry)
            <p class="mb-2">
                {{ $entry->action }} · {{ $entry->actor_name ?? '—' }}
                @if ($entry->metadata && ($change = json_decode($entry->metadata, true)) && !empty($change['reason']))
                    · {{ $change['reason'] }}
                @endif
            </p>
        @empty
            <p class="mb-0 text-body-secondary">Belum ada riwayat.</p>
        @endforelse
        {{ $history->links('leads._pagination') }}
    </div></section>
@endsection
