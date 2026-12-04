<table class="table">
                    <thead><tr><th>Nomor pendaftaran</th><th>Program</th><th>Hasil</th><th>Tanggal pengumuman</th><th>Nomor surat</th></tr></thead>
                    <tbody>
                        @foreach ($applications as $entry)
                            <tr><th scope="row">{{ $entry->registration_number }}</th><td>{{ $entry->program_name }}</td><td>{{ \App\Models\SelectionDecision::OUTCOMES[$entry->outcome] ?? $entry->outcome }}</td><td>{{ \Carbon\CarbonImmutable::parse($entry->published_at, config('app.timezone'))->setTimezone('Asia/Jakarta')->format('d/m/Y') }}</td><td>{{ $entry->announcement_number ?? '—' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
