<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Aktivitas MARS</title>
    <style>
        @page { margin: 18px 20px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color: #172033; }
        h1 { font-size: 16px; margin: 0 0 5px; }
        .meta { margin-bottom: 12px; color: #536078; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #dce1e9; padding: 4px; text-align: left; vertical-align: top; }
        th { background: #f3f5f9; font-weight: bold; }
        .muted { color: #65728a; }
    </style>
</head>
<body>
    <h1>Laporan Aktivitas MARS</h1>
    <div class="meta">Periode {{ $report['label'] }} · Dibuat {{ $generatedAt }} · Oleh {{ $author }} · {{ $rows->count() }} aktivitas</div>
    <table>
        <thead><tr>@foreach ($headers as $header)<th>{{ $header }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>@foreach ($row as $value)<td>{{ $value ?? '—' }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($headers) }}" class="muted">Tidak ada aktivitas pada filter ini.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
