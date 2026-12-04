<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MasterDataController extends Controller
{
    private const CATEGORIES = [
        'schools' => ['label' => 'Sekolah', 'table' => 'schools', 'fields' => ['code', 'name', 'city', 'is_active']],
        'programs' => ['label' => 'Program', 'table' => 'programs', 'fields' => ['code', 'name', 'is_active']],
        'periods' => ['label' => 'Periode Penerimaan', 'table' => 'admission_periods', 'fields' => ['code', 'name', 'year', 'starts_on', 'ends_on', 'is_active']],
        'sources' => ['label' => 'Sumber Lead', 'table' => 'lead_sources', 'fields' => ['code', 'name', 'is_active']],
        'campaigns' => ['label' => 'Kampanye', 'table' => 'campaigns', 'fields' => ['admission_period_id', 'code', 'name', 'starts_on', 'ends_on', 'is_active']],
        'batches' => ['label' => 'Batch Penerimaan', 'table' => 'admission_batches', 'fields' => ['program_id', 'admission_period_id', 'name', 'capacity', 'is_active']],
        'targets' => ['label' => 'Target Marketing', 'table' => 'marketing_targets', 'fields' => ['admission_period_id', 'program_id', 'metric', 'window_starts_on', 'window_ends_on', 'target_value', 'is_active']],
        'content-categories' => ['label' => 'Kategori Konten', 'table' => 'content_categories', 'fields' => ['code', 'name', 'is_active']],
    ];

    public function index(Request $request, string $category): View
    {
        $definition = $this->definition($category);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = match ($category) {
            'batches' => DB::table('admission_batches')->join('programs', 'programs.id', '=', 'admission_batches.program_id')
                ->join('admission_periods', 'admission_periods.id', '=', 'admission_batches.admission_period_id')
                ->select('admission_batches.*', 'programs.name as program_name', 'admission_periods.name as period_name'),
            'targets' => DB::table('marketing_targets')->join('programs', 'programs.id', '=', 'marketing_targets.program_id')
                ->join('admission_periods', 'admission_periods.id', '=', 'marketing_targets.admission_period_id')
                ->select('marketing_targets.*', 'programs.name as program_name', 'admission_periods.name as period_name')
                ->selectRaw("CONCAT(programs.name, ' · ', marketing_targets.metric) as name"),
            default => DB::table($definition['table']),
        };
        if (! empty($filters['q'])) {
            $query->where(function ($builder) use ($filters, $definition): void {
                foreach (['code', 'name', 'city'] as $column) {
                    if (in_array($column, $definition['fields'], true) && Schema::hasColumn($definition['table'], $column)) {
                        $builder->orWhere($definition['table'].'.'.$column, 'like', '%'.addcslashes(trim($filters['q']), '%_\\').'%');
                    }
                }
                if (isset($definition['table']) && in_array($definition['table'], ['admission_batches', 'marketing_targets'], true)) {
                    $builder->orWhere('programs.name', 'like', '%'.addcslashes(trim($filters['q']), '%_\\').'%');
                }
                if (($definition['table'] ?? null) === 'marketing_targets') {
                    $builder->orWhere('marketing_targets.metric', 'like', '%'.addcslashes(trim($filters['q']), '%_\\').'%');
                }
            });
        }
        if (isset($filters['status'])) {
            $query->where($definition['table'].'.is_active', $filters['status'] === 'active');
        }

        return view('administration.master-data.index', [
            'category' => $category, 'definition' => $definition, 'categories' => self::CATEGORIES,
            'filters' => $filters, 'rows' => $query->orderByDesc($definition['table'].'.is_active')
                ->orderBy($category === 'targets' ? 'name' : $definition['table'].'.name')->paginate(25)->withQueryString(),
            'periods' => DB::table('admission_periods')->where('is_active', true)->orderByDesc('year')->pluck('name', 'id'),
            'programs' => DB::table('programs')->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function export(Request $request, string $category): StreamedResponse
    {
        $definition = $this->definition($category);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = DB::table($definition['table']);
        if (! empty($filters['q'])) {
            $query->where(function ($builder) use ($filters, $definition): void {
                foreach (['code', 'name', 'city', 'metric'] as $column) {
                    if (in_array($column, $definition['fields'], true) && Schema::hasColumn($definition['table'], $column)) {
                        $builder->orWhere($column, 'like', '%'.addcslashes(trim($filters['q']), '%_\\').'%');
                    }
                }
            });
        }
        if (isset($filters['status'])) {
            $query->where('is_active', $filters['status'] === 'active');
        }
        $columns = ['id', ...array_values(array_filter($definition['fields'], fn ($field) => Schema::hasColumn($definition['table'], $field)))];
        $now = now();
        DB::table('audit_logs')->insert([
            'actor_id' => $request->user()->id, 'action' => 'master_data.exported',
            'subject_type' => $definition['table'], 'subject_id' => 'collection',
            'request_id' => substr((string) $request->headers->get('X-Request-ID'), 0, 64) ?: null,
            'metadata' => json_encode(['category' => $category, 'filters' => $filters], JSON_THROW_ON_ERROR),
            'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return response()->streamDownload(function () use ($query, $columns): void {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $columns);
            $query->select($columns)->orderBy('id')->chunkById(500, function ($rows) use ($stream, $columns): void {
                foreach ($rows as $row) {
                    fputcsv($stream, array_map(fn ($column) => $this->csvSafe($row->{$column} ?? null), $columns));
                }
            }, 'id');
            fclose($stream);
        }, 'mars-'.$category.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function importForm(string $category): View
    {
        return view('administration.master-data.import', [
            'category' => $category, 'definition' => $this->definition($category), 'preview' => null,
        ]);
    }

    public function previewImport(Request $request, string $category): View
    {
        $definition = $this->definition($category);
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);
        $handle = fopen($request->file('file')->getRealPath(), 'r');
        abort_if($handle === false, 422, 'File CSV tidak dapat dibaca.');
        $headers = fgetcsv($handle);
        if (! is_array($headers) || $headers === []) {
            fclose($handle);
            throw ValidationException::withMessages(['file' => 'Baris header CSV tidak ditemukan.']);
        }
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        $allowed = ['id', ...array_values(array_filter($definition['fields'], fn ($field) => Schema::hasColumn($definition['table'], $field)))];
        if (count($headers) !== count(array_unique($headers)) || array_diff($headers, $allowed) !== [] || ! in_array('name', $headers, true) && $category !== 'targets') {
            fclose($handle);
            throw ValidationException::withMessages(['file' => 'Header CSV harus berisi nama kolom yang didukung kategori ini.']);
        }

        $rows = [];
        $errors = [];
        $seen = [];
        $line = 1;
        while (($values = fgetcsv($handle)) !== false) {
            $line++;
            if ($line > 501) {
                $errors[] = 'File melebihi batas 500 baris data.';
                break;
            }
            if (count($values) === 1 && trim((string) $values[0]) === '') {
                continue;
            }
            if (count($values) !== count($headers)) {
                $errors[] = "Baris {$line}: jumlah kolom tidak sama dengan header.";

                continue;
            }
            $input = array_combine($headers, array_map(fn ($value) => trim((string) $value) === '' ? null : trim((string) $value), $values));
            $rowRequest = Request::create('/', 'POST', $input);
            try {
                $data = $this->validatedData($rowRequest, $category);
                $uniqueKey = $this->importUniqueKey($category, $data);
                if ($uniqueKey !== null && isset($seen[$uniqueKey])) {
                    $errors[] = "Baris {$line}: duplikat dengan baris {$seen[$uniqueKey]}.";

                    continue;
                }
                if ($uniqueKey !== null) {
                    $seen[$uniqueKey] = $line;
                }
                $rows[] = $data;
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first() ?? 'Data tidak valid.';
                $errors[] = "Baris {$line}: {$message}";
            }
        }
        fclose($handle);

        $token = (string) Str::uuid();
        foreach (Storage::disk('local')->files('master-data-imports') as $oldPreview) {
            if (Storage::disk('local')->lastModified($oldPreview) < now()->subHour()->timestamp) {
                Storage::disk('local')->delete($oldPreview);
            }
        }
        Storage::disk('local')->put('master-data-imports/'.$token.'.json', json_encode([
            'user_id' => $request->user()->id, 'category' => $category, 'rows' => $rows,
            'errors' => $errors, 'created_at' => now()->timestamp,
        ], JSON_THROW_ON_ERROR));

        return view('administration.master-data.import', [
            'category' => $category, 'definition' => $definition, 'rows' => $rows, 'importErrors' => $errors, 'token' => $token,
        ]);
    }

    public function confirmImport(Request $request, string $category): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'uuid']]);
        $path = 'master-data-imports/'.$data['token'].'.json';
        abort_unless(Storage::disk('local')->exists($path), 404);
        $preview = json_decode(Storage::disk('local')->get($path), true, flags: JSON_THROW_ON_ERROR);
        abort_unless($preview['user_id'] === $request->user()->id && $preview['category'] === $category, 404);
        if (now()->timestamp - $preview['created_at'] > 3600) {
            Storage::disk('local')->delete($path);
            abort(410, 'Preview kedaluwarsa. Unggah ulang file CSV.');
        }
        abort_if($preview['errors'] !== [] || $preview['rows'] === [], 422, 'Perbaiki semua kesalahan preview sebelum import.');
        $definition = $this->definition($category);

        DB::transaction(function () use ($preview, $category, $definition, $request): void {
            foreach ($preview['rows'] as $row) {
                $validated = $this->validatedData(Request::create('/', 'POST', $row), $category);
                $id = DB::table($definition['table'])->insertGetId($validated + ['created_at' => now(), 'updated_at' => now()]);
                $this->audit($request->user(), 'master_data.imported', $definition['table'], $id, $validated);
            }
        });
        Storage::disk('local')->delete($path);

        return to_route('administration.master-data.index', $category)->with('status', count($preview['rows']).' baris berhasil diimpor.');
    }

    public function create(string $category): View
    {
        return $this->form($category, null);
    }

    public function store(Request $request, string $category): RedirectResponse
    {
        $definition = $this->definition($category);
        $data = $this->validatedData($request, $category);
        $id = 0;
        DB::transaction(function () use ($definition, $data, $request, &$id): void {
            $id = DB::table($definition['table'])->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
            $this->audit($request->user(), 'master_data.created', $definition['table'], $id, $data);
        });

        return to_route('administration.master-data.index', $category)->with('status', $definition['label'].' ditambahkan.');
    }

    public function edit(string $category, int $record): View
    {
        $definition = $this->definition($category);
        $row = DB::table($definition['table'])->find($record);
        abort_if($row === null, 404);

        return $this->form($category, $row);
    }

    public function update(Request $request, string $category, int $record): RedirectResponse
    {
        $definition = $this->definition($category);
        $query = DB::table($definition['table'])->where('id', $record);
        $before = (array) (clone $query)->first();
        abort_if($before === [], 404);
        $data = $this->validatedData($request, $category, $record);
        DB::transaction(function () use ($query, $data, $request, $definition, $record, $before): void {
            $query->update($data + ['updated_at' => now()]);
            $this->audit($request->user(), 'master_data.updated', $definition['table'], $record, ['before' => $before, 'after' => $data]);
        });

        return to_route('administration.master-data.index', $category)->with('status', $definition['label'].' diperbarui.');
    }

    public function toggle(Request $request, string $category, int $record): RedirectResponse
    {
        $definition = $this->definition($category);
        $row = DB::table($definition['table'])->find($record);
        abort_if($row === null, 404);
        $active = ! (bool) $row->is_active;
        DB::transaction(function () use ($definition, $record, $active, $request): void {
            DB::table($definition['table'])->where('id', $record)->update(['is_active' => $active, 'updated_at' => now()]);
            $this->audit($request->user(), $active ? 'master_data.activated' : 'master_data.deactivated', $definition['table'], $record, ['is_active' => $active]);
        });

        return to_route('administration.master-data.index', $category)->with('status', $definition['label'].($active ? ' diaktifkan.' : ' dinonaktifkan.'));
    }

    public function destroy(Request $request, string $category, int $record): RedirectResponse
    {
        $definition = $this->definition($category);
        $row = DB::table($definition['table'])->find($record);
        abort_if($row === null, 404);
        $dependencies = $this->dependencies($category, $record);
        if ($dependencies !== []) {
            return to_route('administration.master-data.index', $category)
                ->withErrors(['delete' => 'Data masih digunakan oleh '.implode(', ', $dependencies).'. Nonaktifkan data agar riwayat tetap terjaga.']);
        }
        DB::transaction(function () use ($definition, $record, $request, $row): void {
            DB::table($definition['table'])->where('id', $record)->delete();
            $this->audit($request->user(), 'master_data.deleted', $definition['table'], $record, (array) $row);
        });

        return to_route('administration.master-data.index', $category)->with('status', $definition['label'].' dihapus.');
    }

    private function form(string $category, ?object $row): View
    {
        return view('administration.master-data.form', [
            'category' => $category, 'definition' => $this->definition($category), 'row' => $row,
            'periods' => DB::table('admission_periods')->where('is_active', true)->orderByDesc('year')->pluck('name', 'id'),
            'programs' => DB::table('programs')->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    private function definition(string $category): array
    {
        abort_unless(isset(self::CATEGORIES[$category]), 404);

        return self::CATEGORIES[$category];
    }

    private function validatedData(Request $request, string $category, ?int $record = null): array
    {
        $rules = match ($category) {
            'schools' => [
                'code' => ['nullable', 'string', 'max:32', Rule::unique('schools', 'code')->ignore($record)],
                'name' => ['required', 'string', 'max:180'], 'city' => ['nullable', 'string', 'max:120'],
                'is_active' => ['required', 'boolean'],
            ],
            'programs' => [
                'code' => ['required', 'string', 'max:32', Rule::unique('programs', 'code')->ignore($record)],
                'name' => ['required', 'string', 'max:120'], 'is_active' => ['required', 'boolean'],
            ],
            'periods' => [
                'code' => ['required', 'string', 'max:32', Rule::unique('admission_periods', 'code')->ignore($record)],
                'name' => ['required', 'string', 'max:120'], 'year' => ['required', 'integer', 'min:2000', 'max:2200'],
                'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
                'is_active' => ['required', 'boolean'],
            ],
            'sources' => [
                'code' => ['required', 'string', 'max:40', Rule::unique('lead_sources', 'code')->ignore($record)],
                'name' => ['required', 'string', 'max:100'], 'is_active' => ['required', 'boolean'],
            ],
            'campaigns' => [
                'admission_period_id' => ['required', 'integer', 'exists:admission_periods,id'],
                'code' => ['required', 'string', 'max:40'], 'name' => ['required', 'string', 'max:150'],
                'starts_on' => ['nullable', 'date_format:Y-m-d'], 'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
                'is_active' => ['required', 'boolean'],
            ],
            'batches' => [
                'program_id' => ['required', 'integer', Rule::exists('programs', 'id')->where('is_active', true)],
                'admission_period_id' => ['required', 'integer', Rule::exists('admission_periods', 'id')->where('is_active', true)],
                'name' => ['required', 'string', 'max:100'], 'capacity' => ['nullable', 'integer', 'min:1', 'max:65535'],
                'is_active' => ['required', 'boolean'],
            ],
            'targets' => [
                'admission_period_id' => ['required', 'integer', Rule::exists('admission_periods', 'id')->where('is_active', true)],
                'program_id' => ['required', 'integer', Rule::exists('programs', 'id')->where('is_active', true)],
                'metric' => ['required', Rule::in(['leads', 'applicants', 'registrations', 'follow_ups'])],
                'window_starts_on' => ['required', 'date_format:Y-m-d'],
                'window_ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:window_starts_on'],
                'target_value' => ['required', 'integer', 'min:1', 'max:4294967295'], 'is_active' => ['required', 'boolean'],
            ],
            'content-categories' => [
                'code' => ['required', 'string', 'max:50', Rule::unique('content_categories', 'code')->ignore($record)],
                'name' => ['required', 'string', 'max:120'], 'is_active' => ['required', 'boolean'],
            ],
        };
        if ($category === 'campaigns') {
            $rules['code'][] = Rule::unique('campaigns', 'code')->where('admission_period_id', $request->input('admission_period_id'))->ignore($record);
        }
        if ($category === 'batches') {
            $rules['name'][] = Rule::unique('admission_batches', 'name')->where('program_id', $request->input('program_id'))
                ->where('admission_period_id', $request->input('admission_period_id'))->ignore($record);
        }
        if ($category === 'targets') {
            $rules['metric'][] = Rule::unique('marketing_targets', 'metric')
                ->where('admission_period_id', $request->input('admission_period_id'))
                ->where('program_id', $request->input('program_id'))
                ->where('window_starts_on', $request->input('window_starts_on'))
                ->where('window_ends_on', $request->input('window_ends_on'))
                ->ignore($record);
            $duplicate = DB::table('marketing_targets')->where('admission_period_id', $request->input('admission_period_id'))
                ->where('program_id', $request->input('program_id'))->where('metric', $request->input('metric'))
                ->where('window_starts_on', $request->input('window_starts_on'))->where('window_ends_on', $request->input('window_ends_on'))
                ->when($record, fn ($query) => $query->where('id', '<>', $record))->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['metric' => 'Target untuk program, periode, metrik, dan rentang tanggal ini sudah ada.']);
            }
        }
        $data = $request->validate($rules);
        if ($category === 'schools' && ($data['code'] ?? null) === '') {
            $data['code'] = null;
        }

        return $data;
    }

    private function dependencies(string $category, int $record): array
    {
        $references = match ($category) {
            'schools' => ['leads' => 'school_id', 'manual_marketing_activities' => 'school_id'],
            'programs' => ['leads' => 'program_id', 'applications' => 'program_id', 'payment_plans' => 'program_id', 'admission_batches' => 'program_id', 'marketing_targets' => 'program_id'],
            'periods' => ['leads' => 'admission_period_id', 'applications' => 'admission_period_id', 'campaigns' => 'admission_period_id', 'payment_plans' => 'admission_period_id', 'admission_batches' => 'admission_period_id', 'marketing_targets' => 'admission_period_id'],
            'sources' => ['leads' => 'lead_source_id'], 'campaigns' => ['leads' => 'campaign_id'],
            'batches' => ['registrations' => 'admission_batch_id'],
            'content-categories' => ['content_plans' => 'content_category_id'],
        };
        $dependencies = [];
        foreach ($references as $table => $column) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column) && DB::table($table)->where($column, $record)->exists()) {
                $dependencies[] = $table;
            }
        }

        return $dependencies;
    }

    private function importUniqueKey(string $category, array $data): ?string
    {
        $fields = match ($category) {
            'schools', 'programs', 'periods', 'sources', 'content-categories' => ['code'],
            'campaigns' => ['admission_period_id', 'code'],
            'batches' => ['program_id', 'admission_period_id', 'name'],
            'targets' => ['admission_period_id', 'program_id', 'metric', 'window_starts_on', 'window_ends_on'],
        };
        if ($category === 'schools' && blank($data['code'] ?? null)) {
            return null;
        }

        return $category.':'.implode('|', array_map(fn ($field) => (string) ($data[$field] ?? ''), $fields));
    }

    private function audit(User $actor, string $action, string $table, int $id, array $metadata): void
    {
        $now = now();
        DB::table('audit_logs')->insert([
            'actor_id' => $actor->id, 'action' => $action, 'subject_type' => $table, 'subject_id' => (string) $id,
            'request_id' => substr((string) request()->headers->get('X-Request-ID'), 0, 64) ?: null,
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR), 'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function csvSafe(mixed $value): string
    {
        $text = is_scalar($value) || $value === null ? (string) ($value ?? '') : json_encode($value, JSON_THROW_ON_ERROR);

        return preg_match('/^[\s]*[=+@\-]/', $text) ? "'".$text : $text;
    }
}
