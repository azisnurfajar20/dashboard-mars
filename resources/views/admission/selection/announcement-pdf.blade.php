<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Pengumuman Seleksi</title>
    <style>
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #20252b; }
        h1 { font-size: 16pt; }
        table { border-collapse: collapse; width: 100%; }
        th, td { text-align: left; border: 1px solid #aaa; padding: 7pt; }
        thead { display: table-header-group; }
    </style>
</head>
<body>
    <h1>{{ $individual ? 'Pengumuman Seleksi Individu' : 'Pengumuman Seleksi Kolektif' }}</h1>
    @include('admission.selection._announcement-table')
</body>
</html>
