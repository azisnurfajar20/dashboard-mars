@extends('layouts.admin')

@section('title', 'Template Pesan')

@section('content')
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0">Template Pesan</h1>
            @if ($lead)
                <p class="text-muted mb-0">Pilih template untuk {{ $lead->full_name }}.</p>
            @endif
        </div>
        @if ($canManage && ! $lead)
            <a class="btn btn-primary" href="{{ route('marketing.templates.create') }}">Tambah template</a>
        @endif
    </div>

    <section class="card mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('marketing.templates.index') }}" class="row g-3 align-items-end">
                @foreach ($contextQuery as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <div class="col-sm-6 col-lg">
                    <label class="form-label" for="template-search">Cari pesan</label>
                    <input class="form-control" id="template-search" name="q" type="search" maxlength="160" value="{{ $filters['q'] ?? '' }}">
                </div>
                <div class="col-sm-6 col-lg">
                    <label class="form-label" for="template-category">Kategori</label>
                    <select class="form-select" id="template-category" name="category">
                        <option value="">Semua kategori</option>
                        @foreach (\App\Models\MessageTemplate::CATEGORIES as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['category'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($canManage && ! $lead)
                    <div class="col-sm-6 col-lg">
                        <label class="form-label" for="template-status">Status</label>
                        <select class="form-select" id="template-status" name="status">
                            <option value="">Semua status</option>
                            <option value="active" @selected(($filters['status'] ?? '') === 'active')>Aktif</option>
                            <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Nonaktif</option>
                        </select>
                    </div>
                @endif
                <div class="col-auto">
                    <div class="form-check my-2">
                        <input class="form-check-input" id="template-favorites" type="checkbox" name="favorite" value="1" @checked($filters['favorite'] ?? false)>
                        <label class="form-check-label" for="template-favorites">Favorit saja</label>
                    </div>
                </div>
                <div class="col-auto">
                    <button class="btn btn-primary" type="submit">Terapkan</button>
                    <a class="btn btn-outline-secondary" href="{{ route('marketing.templates.index', $contextQuery) }}">Reset</a>
                </div>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr><th scope="col">Template</th><th scope="col">Kategori</th><th scope="col">Status</th><th scope="col">Tindakan</th></tr>
                </thead>
                <tbody>
                @forelse ($templates as $template)
                    <tr>
                        <th scope="row">
                            {{ $template->title }}
                            <small class="d-block text-body-secondary">{{ $template->code }}</small>
                        </th>
                        <td>{{ \App\Models\MessageTemplate::CATEGORIES[$template->category] ?? $template->category }}</td>
                        <td>
                            <span class="badge {{ $template->is_active ? 'bg-success-subtle text-success-emphasis' : 'bg-secondary-subtle text-secondary-emphasis' }}">
                                {{ $template->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-2">
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('marketing.templates.preview', ['template' => $template] + $contextQuery) }}">Pratinjau</a>
                                <form method="POST" action="{{ route('marketing.templates.favorite', $template) }}">
                                    @csrf
                                    <input type="hidden" name="favorite" value="{{ $template->is_favorite ? '0' : '1' }}">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">
                                        {{ $template->is_favorite ? 'Hapus favorit' : 'Favoritkan' }}
                                    </button>
                                </form>
                                @if ($canManage && ! $lead)
                                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('marketing.templates.edit', $template) }}">Edit</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-body-secondary p-3">Tidak ada template yang cocok.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $templates->links('leads._pagination') }}
    </section>
@endsection
