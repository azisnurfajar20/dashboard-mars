@extends('layouts.admin')
@section('title', 'Impor Data Master')
@section('body-page', 'administration-master-data-import')
@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div><h1 class="h3 mb-1">Impor {{ $definition['label'] }}</h1><p class="text-body-secondary mb-0">Unggah CSV untuk melihat preview dan validasi sebelum menyimpan.</p></div>
    <a class="btn btn-outline-secondary" href="{{ route('administration.master-data.index', $category) }}">Kembali ke Data Master</a>
</div>
@if ($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="card mb-4"><div class="card-body">
    <p class="mb-2">File CSV boleh berisi maksimal 500 baris data dan 5 MB. Header harus memakai nama kolom berikut:</p>
    <code class="d-block text-wrap mb-3">{{ implode(',', $definition['fields']) }}</code>
    <p class="small text-body-secondary">Relasi seperti program atau periode memakai ID dari database. Nilai status aktif gunakan 1 atau 0. Duplikat dan data yang tidak valid harus diperbaiki sebelum import dapat dikonfirmasi. Import hanya menambahkan data baru.</p>
    <form method="POST" enctype="multipart/form-data" action="{{ route('administration.master-data.import.preview', $category) }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-12 col-lg-8"><label class="form-label" for="master-data-csv">File CSV</label><input class="form-control" id="master-data-csv" type="file" name="file" accept=".csv,text/csv" required></div>
        <div class="col-auto"><button class="btn btn-primary" type="submit">Preview &amp; validasi</button></div>
    </form>
</div></section>
@isset($rows)
<section class="card"><div class="card-header d-flex justify-content-between"><h2 class="h6 mb-0">Hasil preview</h2><span>{{ count($rows) }} baris valid · {{ count($importErrors) }} kesalahan</span></div><div class="card-body">
    @if ($importErrors !== [])<div class="alert alert-warning"><strong>Import belum dapat dilanjutkan.</strong><ul class="mb-0 mt-2">@foreach ($importErrors as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if ($rows !== [])<div class="table-responsive mb-3"><table class="table table-sm table-striped"><thead><tr>@foreach (array_keys($rows[0]) as $field)<th>{{ $field }}</th>@endforeach</tr></thead><tbody>@foreach (array_slice($rows, 0, 10) as $row)<tr>@foreach ($row as $value)<td>{{ is_scalar($value) ? $value : json_encode($value) }}</td>@endforeach</tr>@endforeach</tbody></table></div>@if (count($rows) > 10)<p class="small text-body-secondary">Menampilkan 10 dari {{ count($rows) }} baris valid.</p>@endif @endif
    @if ($importErrors === [] && $rows !== [])<form method="POST" action="{{ route('administration.master-data.import.confirm', $category) }}">@csrf<input type="hidden" name="token" value="{{ $token }}"><button class="btn btn-success" type="submit">Konfirmasi import {{ count($rows) }} baris</button></form>@endif
</div></section>
@endisset
@endsection
