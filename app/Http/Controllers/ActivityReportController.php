<?php

namespace App\Http\Controllers;

use App\Models\ManualMarketingActivity;
use App\Models\Role;
use App\Models\User;
use App\Services\ActivityReport;
use App\Services\AdmissionSpreadsheetExport;
use App\Services\MarketingWorkspace;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityReportController extends Controller
{
    public function __construct(private readonly ActivityReport $report) {}

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $actor = $request->user();
        $activities = $this->report->page($actor, $filters);

        return view('monitoring.activities.index', [
            'activities' => $activities,
            'summary' => $this->report->summary($actor, $filters),
            'trend' => $this->report->trend($actor, $filters),
            'performance' => $this->report->performance($actor, $filters),
            'outreachAttributionAvailable' => false,
            'filters' => $filters,
            'options' => $this->report->options($actor),
            'report' => $this->reportMetadata($filters),
            'canCreateActivity' => true,
            'canExportActivities' => Gate::allows('mars.monitoring.export'),
        ]);
    }

    public function create(Request $request)
    {
        return view('monitoring.activities.form', [
            'activity' => new ManualMarketingActivity,
            'options' => $this->report->options($request->user()),
            'canEditActivity' => false,
            'canCreateActivity' => true,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateManual($request);
        $actor = $request->user();
        $data['created_by'] = $actor->id;

        if (! $actor->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER)) {
            $data['assigned_user_id'] = $actor->id;
        }

        $activity = DB::transaction(function () use ($data, $actor, $request): ManualMarketingActivity {
            $activity = ManualMarketingActivity::query()->create($data);
            $this->storeAttachment($request, $activity);
            $this->audit($actor, 'manual_activity.created', $activity);

            return $activity;
        });

        return to_route('monitoring.activities.index')->with('status', 'Aktivitas dicatat.');
    }

    public function edit(Request $request, ManualMarketingActivity $manualActivity)
    {
        $this->authorizeManualEdit($request->user(), $manualActivity);

        return view('monitoring.activities.form', [
            'activity' => $manualActivity,
            'options' => $this->report->options($request->user()),
            'canEditActivity' => true,
            'canCreateActivity' => false,
        ]);
    }

    public function update(Request $request, ManualMarketingActivity $manualActivity)
    {
        $this->authorizeManualEdit($request->user(), $manualActivity);
        $data = $this->validateManual($request);
        $actor = $request->user();

        if (! $actor->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER)) {
            $data['assigned_user_id'] = $manualActivity->assigned_user_id ?: $actor->id;
        }

        DB::transaction(function () use ($data, $actor, $manualActivity, $request): void {
            $manualActivity->fill($data)->save();
            $this->storeAttachment($request, $manualActivity);
            $this->audit($actor, 'manual_activity.updated', $manualActivity);
        });

        return to_route('monitoring.activities.index')->with('status', 'Aktivitas diperbarui.');
    }

    public function archive(Request $request, ManualMarketingActivity $manualActivity)
    {
        $this->authorizeManualEdit($request->user(), $manualActivity);
        $manualActivity->archived_at = now();
        $manualActivity->save();
        $this->audit($request->user(), 'manual_activity.archived', $manualActivity);

        return to_route('monitoring.activities.index')->with('status', 'Aktivitas diarsipkan.');
    }

    public function document(Request $request, ManualMarketingActivity $manualActivity)
    {
        $this->authorizeManualEdit($request->user(), $manualActivity);
        abort_unless($manualActivity->documentation_path && Storage::disk('local')->exists($manualActivity->documentation_path), 404);

        return Storage::disk('local')->download($manualActivity->documentation_path, $manualActivity->documentation_name ?: 'dokumentasi-aktivitas');
    }

    public function export(Request $request)
    {
        Gate::authorize('mars.monitoring.export');
        $filters = $this->filters($request);
        $format = $request->validate(['format' => ['required', Rule::in(['csv', 'xlsx', 'pdf'])]])['format'];
        $rows = $this->report->exportQuery($request->user(), $filters);
        $headers = ['Referensi', 'Waktu (WIB)', 'Sumber', 'Jenis', 'Judul', 'Deskripsi', 'PIC', 'Sekolah', 'Wilayah', 'Status', 'Hasil', 'Target audiens', 'Jumlah peserta'];
        $filename = 'laporan-aktivitas-'.now('Asia/Jakarta')->format('Ymd-His');

        if ($format === 'xlsx') {
            $spreadsheetRows = (function () use ($rows): iterable {
                foreach ($rows->cursor() as $row) {
                    yield $this->exportRow($row);
                }
            })();

            return app(AdmissionSpreadsheetExport::class)->download($filename.'.xlsx', $headers, $spreadsheetRows);
        }

        if ($format === 'pdf') {
            abort_if((clone $rows)->count() > 1000, 413, 'Laporan PDF dibatasi 1.000 baris. Gunakan CSV atau Excel untuk periode lebih panjang.');
            $renderedRows = $rows->limit(1000)->get()->map(fn ($row) => $this->exportRow($row));
            $dompdf = new Dompdf(['isRemoteEnabled' => false]);
            $dompdf->loadHtml(view('monitoring.activities.pdf', [
                'headers' => $headers, 'rows' => $renderedRows, 'report' => $this->reportMetadata($filters),
                'generatedAt' => now('Asia/Jakarta')->format('d/m/Y H:i').' WIB', 'author' => $request->user()->name,
            ])->render(), 'UTF-8');
            $dompdf->setPaper('a4', 'landscape');
            $dompdf->render();

            return response($dompdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        return new StreamedResponse(function () use ($rows, $headers): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, $headers);
            foreach ($rows->cursor() as $row) {
                fputcsv($output, array_map($this->safeCsv(...), $this->exportRow($row)));
            }
            fclose($output);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.csv"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'pic' => ['nullable', 'integer', 'exists:users,id'], 'school' => ['nullable', 'integer', 'exists:schools,id'],
            'region' => ['nullable', 'string', 'max:120'],
            'program' => ['nullable', 'integer', 'exists:programs,id'], 'type' => ['nullable', 'string', 'max:48'],
            'status' => ['nullable', Rule::in(['planned', 'in_progress', 'completed', 'postponed', 'cancelled', 'overdue'])],
            'report' => ['nullable', Rule::in(['custom', 'daily', 'weekly', 'monthly', 'outreach', 'individual'])],
            'q' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $mode = $filters['report'] ?? 'custom';
        if ($mode === 'daily' || $mode === 'weekly' || $mode === 'monthly') {
            $anchor = isset($filters['from']) ? $this->parseDay($filters['from']) : CarbonImmutable::now('Asia/Jakarta');
            if ($mode === 'daily') {
                $start = $anchor->startOfDay();
                $end = $anchor->endOfDay();
            } elseif ($mode === 'weekly') {
                $start = $anchor->startOfWeek();
                $end = $anchor->endOfWeek();
            } else {
                $start = $anchor->startOfMonth();
                $end = $anchor->endOfMonth();
            }
            $filters['from'] = $start->toDateString();
            $filters['to'] = $end->toDateString();
        } elseif ($mode === 'outreach') {
            $filters['type'] = null;
        } elseif ($mode === 'individual' && ! $request->user()->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER)) {
            $filters['pic'] = $request->user()->id;
        }
        if (empty($filters['from']) && empty($filters['to'])) {
            $filters['from'] = CarbonImmutable::now('Asia/Jakarta')->startOfMonth()->toDateString();
            $filters['to'] = CarbonImmutable::now('Asia/Jakarta')->toDateString();
        }

        return $filters + ['report' => $mode];
    }

    private function parseDay(string $day): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $day, 'Asia/Jakarta');
    }

    /** @return array<string, mixed> */
    private function reportMetadata(array $filters): array
    {
        $start = $filters['from'] ?? null;
        $end = $filters['to'] ?? null;

        return [
            'type' => $filters['report'] ?? 'custom',
            'from' => $start,
            'to' => $end,
            'label' => ($start ? CarbonImmutable::parse($start)->format('d/m/Y') : 'Semua tanggal').($end && $end !== $start ? ' – '.CarbonImmutable::parse($end)->format('d/m/Y') : '').' WIB',
        ];
    }

    /** @return array<string, mixed> */
    private function validateManual(Request $request): array
    {
        $assignedRule = app(MarketingWorkspace::class)->assignedRule($request->user());
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(ManualMarketingActivity::CATEGORIES))],
            'title' => ['required', 'string', 'max:180'],
            'occurred_at' => ['required', 'date_format:Y-m-d\\TH:i'],
            'description' => ['nullable', 'string', 'max:10000'],
            'assigned_user_id' => $assignedRule,
            'school_id' => ['nullable', 'integer', 'exists:schools,id'],
            'target_audience' => ['nullable', 'string', 'max:160'],
            'participant_count' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'status' => ['required', Rule::in(array_keys(ManualMarketingActivity::STATUSES))],
            'result' => ['nullable', 'string', 'max:160'], 'notes' => ['nullable', 'string', 'max:10000'],
            'attachment' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,pdf,doc,docx,xls,xlsx'],
        ]);
        $data['occurred_at'] = CarbonImmutable::createFromFormat('Y-m-d\\TH:i', $data['occurred_at'], 'Asia/Jakarta')
            ->setTimezone(config('app.timezone'))->toDateTimeString();
        unset($data['attachment']);

        return $data;
    }

    private function storeAttachment(Request $request, ManualMarketingActivity $activity): void
    {
        if (! $request->hasFile('attachment')) {
            return;
        }
        $file = $request->file('attachment');
        $path = $file->store('monitoring/activities/'.$activity->id, 'local');
        $oldPath = $activity->documentation_path;
        $activity->documentation_path = $path;
        $activity->documentation_name = $file->getClientOriginalName();
        $activity->save();
        if ($oldPath && $oldPath !== $path) {
            Storage::disk('local')->delete($oldPath);
        }
    }

    private function authorizeManualEdit(User $actor, ManualMarketingActivity $activity): void
    {
        abort_unless($actor->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER)
            || $activity->created_by === $actor->id || $activity->assigned_user_id === $actor->id, 403);
        abort_if($activity->archived_at !== null, 404);
    }

    private function audit(User $actor, string $action, ManualMarketingActivity $activity): void
    {
        $now = now();
        DB::table('audit_logs')->insert([
            'actor_id' => $actor->id, 'action' => $action, 'subject_type' => ManualMarketingActivity::class,
            'subject_id' => (string) $activity->id, 'request_id' => substr((string) request()->headers->get('X-Request-ID'), 0, 64) ?: null,
            'metadata' => json_encode(['reference' => 'manual:'.$activity->id], JSON_THROW_ON_ERROR),
            'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    /** @return array<int, string|null> */
    private function exportRow(object $row): array
    {
        $occurred = CarbonImmutable::parse($row->occurred_at, config('app.timezone'))->setTimezone('Asia/Jakarta');

        return [
            $row->reference, $occurred->format('d/m/Y H:i'), $row->source_label, $row->type,
            $row->title, $row->description, $row->pic, $row->school, $row->region, $row->status,
            $row->result, $row->target_audience, $row->participants === null ? null : (string) $row->participants,
        ];
    }

    private function safeCsv(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^[\s]*[=+\-@]/u', $value) ? "'".$value : $value;
    }
}
