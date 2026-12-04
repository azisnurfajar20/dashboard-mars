@extends('layouts.admin')

@section('title', 'Impor Lead')

@section('content')
    <div class="d-flex justify-content-between flex-wrap align-items-center gap-2 mb-4">
        <h1 class="h3 mb-0">Impor Lead</h1>
        <a class="btn btn-outline-secondary" href="{{ route('leads.index') }}">Daftar Lead</a>
    </div>
    <div class="row">
        <div class="col-lg-8">
            <section class="card" aria-labelledby="lead-csv-heading">
                <div class="card-header">
                    <h2 class="h5 card-title mb-0" id="lead-csv-heading">Unggah CSV</h2>
                </div>
                <div class="card-body">
                    <p>Gunakan CSV UTF-8 dengan pemisah koma, maksimal 500 lead atau 2 MB per berkas. Isi nama dan ID periode penerimaan pada setiap baris. Kolom sekolah, program, dan sumber menggunakan ID data MARS.</p>
                    <p>Impor batal jika ada baris yang gagal validasi atau memiliki email atau nomor WhatsApp yang sama dalam satu periode.</p>
                    <form method="POST" action="{{ route('marketing.pipeline.import.store') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label" for="lead-csv">Berkas CSV</label>
                            <input type="file" name="file" id="lead-csv" accept=".csv,text/csv" @class(['form-control', 'is-invalid' => $errors->has('file')]) required
                                   @error('file') aria-invalid="true" aria-describedby="lead-csv-error" @enderror>
                            @error('file')
                                <div class="invalid-feedback" id="lead-csv-error">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-primary" type="submit">Impor lead</button>
                            <a class="btn btn-outline-primary" href="{{ route('marketing.pipeline.import.template') }}">Unduh template CSV</a>
                        </div>
                    </form>
                </div>
            </section>
        </div>
    </div>
@endsection
