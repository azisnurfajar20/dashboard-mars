@extends('layouts.admin')
@section('title', $plan->exists ? 'Edit Konten' : 'Tambah Konten')
@section('content')
    <h1 class="h3 mb-4">@yield('title')</h1>
    <div class="card">
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data" action="{{ $plan->exists ? route('marketing.content.update', $plan) : route('marketing.content.store') }}">
                @csrf
                @if ($plan->exists) @method('PUT') @endif
                @php
                    $fields = [
                        'title' => ['label' => 'Judul', 'value' => $plan->title, 'required' => true],
                        'content_category_id' => ['label' => 'Kategori', 'type' => 'select', 'options' => $categories, 'value' => $plan->content_category_id, 'required' => true],
                        'distribution_channel' => ['label' => 'Channel distribusi', 'type' => 'select', 'options' => config('mars_marketing.channels'), 'value' => $plan->distribution_channel, 'required' => true],
                        'target_audience' => ['label' => 'Target audiens', 'value' => $plan->target_audience],
                        'scheduled_at' => ['label' => 'Jadwal publikasi (WIB)', 'type' => 'datetime-local', 'value' => $plan->scheduled_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i')],
                        'status' => ['label' => 'Status', 'type' => 'select', 'options' => config('mars_marketing.content_statuses'), 'value' => $plan->status, 'required' => true],
                        'call_to_action' => ['label' => 'Ajakan bertindak', 'value' => $plan->call_to_action],
                        'support_url' => ['label' => 'Link pendukung', 'type' => 'url', 'value' => $plan->support_url],
                        'caption' => ['label' => 'Caption', 'type' => 'textarea', 'class' => 'col-12', 'value' => $plan->caption, 'rows' => 6],
                        'notes' => ['label' => 'Catatan internal', 'type' => 'textarea', 'class' => 'col-12', 'value' => $plan->notes],
                        'attachment' => ['label' => 'Lampiran (gambar, video, PDF, atau DOCX, maksimal 20 MB)', 'type' => 'file', 'class' => 'col-12'],
                    ];
                    if ($users->isNotEmpty()) {
                        $fields['assigned_user_id'] = ['label' => 'PIC', 'type' => 'select', 'options' => $users, 'value' => $plan->assigned_user_id, 'empty' => 'Saya'];
                    }
                @endphp
                <div class="row g-3">@include('marketing.partials.fields', ['fields' => $fields])</div>
                @if ($plan->media_path)
                    <div class="form-check mt-3">
                        <input name="remove_attachment" id="remove-attachment" value="1" class="form-check-input" type="checkbox" @checked(old('remove_attachment'))>
                        <label for="remove-attachment" class="form-check-label">Lepas lampiran saat ini</label>
                    </div>
                @endif
                <div class="form-check mt-3">
                    <input name="confirm_publish" id="confirm-publish" value="1" @class(['form-check-input', 'is-invalid' => $errors->has('confirm_publish')]) type="checkbox" @checked(old('confirm_publish'))>
                    <label for="confirm-publish" class="form-check-label">Saya sudah memublikasikan konten ini secara manual</label>
                    @error('confirm_publish') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="d-flex gap-2 mt-4">
                    <button class="btn btn-primary">Simpan</button>
                    <a class="btn btn-outline-secondary" href="{{ $plan->exists ? route('marketing.content.show', $plan) : route('marketing.content.index') }}">Batal</a>
                </div>
            </form>
        </div>
    </div>
@endsection
