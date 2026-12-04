@extends('layouts.admin')

@section('title', $template ? 'Edit Template Pesan' : 'Tambah Template Pesan')

@section('content')
    <h1 class="h3 mb-4">@yield('title')</h1>
    <div class="row g-4">
        <div class="col-lg-8">
            <section class="card">
                <div class="card-body">
                    <form method="POST" action="{{ $template ? route('marketing.templates.update', $template) : route('marketing.templates.store') }}">
                        @csrf
                        @if ($template)
                            @method('PATCH')
                        @endif
                        <div class="row g-3">
                            @include('leads._field', ['lead' => $template, 'field' => 'title', 'label' => 'Judul', 'required' => true, 'maxLength' => 160])
                            @include('leads._field', ['lead' => $template, 'field' => 'code', 'label' => 'Kode', 'required' => true, 'maxLength' => 60])
                            @include('leads._field', ['lead' => $template, 'field' => 'category', 'label' => 'Kategori', 'required' => true, 'options' => \App\Models\MessageTemplate::CATEGORIES])
                            @include('leads._field', ['lead' => null, 'field' => 'is_active', 'label' => 'Status', 'default' => $template?->is_active === false ? '0' : '1', 'required' => true, 'options' => ['1' => 'Aktif', '0' => 'Nonaktif']])
                            <div class="col-12">
                                <label class="form-label" for="template-body">Isi pesan (wajib)</label>
                                <textarea @class(['form-control', 'is-invalid' => $errors->has('body')]) id="template-body" name="body" rows="9" required maxlength="8000"
                                          @error('body') aria-invalid="true" aria-describedby="template-body-error" @enderror>{{ old('body', $template?->body) }}</textarea>
                                @error('body')<p class="invalid-feedback" id="template-body-error">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <button type="submit" class="btn btn-primary">Simpan template</button>
                            <a href="{{ route('marketing.templates.index') }}" class="btn btn-outline-secondary">Batal</a>
                        </div>
                    </form>
                </div>
            </section>
        </div>
        <div class="col-lg-4">
            <section class="card">
                <div class="card-header"><h2 class="h5 card-title mb-0">Variabel pesan</h2></div>
                <div class="card-body">
                    <ul class="list-unstyled mb-0">
                        @foreach (\App\Models\MessageTemplate::VARIABLES as $key => $label)
                            <li class="mb-2"><code>&#123;&#123;{{ $key }}&#125;&#125;</code> {{ $label }}</li>
                        @endforeach
                    </ul>
                </div>
            </section>
        </div>
    </div>
@endsection
