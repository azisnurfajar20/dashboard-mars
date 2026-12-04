<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    private const MODULE_PREFIXES = [
        'auth' => ['auth'], 'users' => ['user', 'users'], 'roles' => ['role'],
        'automation' => ['automation_rule'], 'master_data' => ['master_data'], 'settings' => ['settings'],
        'marketing' => ['lead', 'follow_up', 'task', 'content', 'marketing_event', 'message_template'],
        'admission' => ['applicant', 'interview', 'selection', 'registration', 'billing', 'payment'],
    ];

    private const MODULE_LABELS = [
        'auth' => 'Autentikasi', 'users' => 'Pengguna', 'roles' => 'Peran & izin',
        'automation' => 'Otomasi', 'master_data' => 'Data master', 'settings' => 'Pengaturan',
        'marketing' => 'Marketing', 'admission' => 'Penerimaan',
    ];

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $query = $this->query($filters);
        $logs = $query->orderByDesc('audit_logs.occurred_at')->orderByDesc('audit_logs.id')
            ->paginate(30)->withQueryString();
        $logs->getCollection()->transform(function ($log) {
            $log->module = $this->moduleLabel((string) $log->action);

            return $log;
        });

        return view('administration.audit-logs.index', [
            'logs' => $logs,
            'filters' => $filters,
            'actors' => DB::table('users')->join('audit_logs', 'users.id', '=', 'audit_logs.actor_id')
                ->distinct()->orderBy('users.name')->pluck('users.name', 'users.id'),
            'actions' => DB::table('audit_logs')->distinct()->orderBy('action')->pluck('action'),
            'modules' => self::MODULE_LABELS,
        ]);
    }

    public function show(int $auditLog)
    {
        $log = DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')
            ->where('audit_logs.id', $auditLog)
            ->first(['audit_logs.*', 'users.name as actor_name']);
        abort_if($log === null, 404);
        $metadata = json_decode($log->metadata ?? 'null', true);

        return view('administration.audit-logs.show', [
            'log' => $log, 'metadata' => $this->redact($metadata),
            'module' => $this->moduleLabel((string) $log->action),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless(Gate::forUser($request->user())->allows('mars.admin.audit.export'), 403);
        $filters = $this->filters($request);
        $query = $this->query($filters)->orderByDesc('audit_logs.occurred_at')->orderByDesc('audit_logs.id');
        $this->recordExport($request, $filters);

        return response()->streamDownload(function () use ($query): void {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['ID', 'Waktu', 'Aktor', 'Aksi', 'Jenis record', 'ID record', 'Request ID']);
            $query->orderBy('audit_logs.id')->chunk(500, function ($rows) use ($stream): void {
                foreach ($rows as $row) {
                    fputcsv($stream, array_map($this->csvSafe(...), [
                        $row->id, $row->occurred_at, $row->actor_name ?? 'Sistem atau akun dihapus',
                        $row->action, $row->subject_type, $row->subject_id, $row->request_id,
                    ]));
                }
            });
            fclose($stream);
        }, 'mars-audit-logs.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'actor' => ['nullable', 'integer', 'exists:users,id'],
            'module' => ['nullable', Rule::in(array_keys(self::MODULE_PREFIXES))],
            'action' => ['nullable', 'string', 'max:60'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
    }

    private function query(array $filters)
    {
        $query = DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')
            ->select([
                'audit_logs.id', 'audit_logs.action', 'audit_logs.subject_type', 'audit_logs.subject_id',
                'audit_logs.request_id', 'audit_logs.occurred_at', 'users.name as actor_name',
            ]);

        if (! empty($filters['q'])) {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($filters['q'])).'%';
            $query->where(fn ($builder) => $builder->where('audit_logs.action', 'like', $term)
                ->orWhere('audit_logs.subject_type', 'like', $term)
                ->orWhere('audit_logs.subject_id', 'like', $term)
                ->orWhere('users.name', 'like', $term));
        }
        if (! empty($filters['actor'])) {
            $query->where('audit_logs.actor_id', $filters['actor']);
        }
        if (! empty($filters['action'])) {
            $query->where('audit_logs.action', $filters['action']);
        }
        if (! empty($filters['module'])) {
            $query->where(function ($builder) use ($filters): void {
                foreach (self::MODULE_PREFIXES[$filters['module']] as $prefix) {
                    $builder->orWhere('audit_logs.action', 'like', $prefix.'.%');
                }
            });
        }
        if (! empty($filters['from'])) {
            $query->where('audit_logs.occurred_at', '>=', $filters['from'].' 00:00:00');
        }
        if (! empty($filters['to'])) {
            $query->where('audit_logs.occurred_at', '<', CarbonImmutable::parse($filters['to'])->addDay()->toDateString().' 00:00:00');
        }

        return $query;
    }

    private function redact(mixed $value, ?string $key = null): mixed
    {
        if ($key !== null && preg_match('/password|secret|token|credential|session|document/i', $key)) {
            return '[redacted]';
        }
        if (! is_array($value)) {
            return $value;
        }

        foreach ($value as $childKey => $child) {
            $value[$childKey] = $this->redact($child, (string) $childKey);
        }

        return $value;
    }

    private function csvSafe(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return preg_match('/^[\s]*[=+@\-]/', $text) ? "'".$text : $text;
    }

    private function moduleLabel(string $action): string
    {
        $prefix = explode('.', $action, 2)[0];
        foreach (self::MODULE_PREFIXES as $module => $prefixes) {
            if (in_array($prefix, $prefixes, true)) {
                return self::MODULE_LABELS[$module];
            }
        }

        return 'Lainnya';
    }

    private function recordExport(Request $request, array $filters): void
    {
        $now = now();
        DB::table('audit_logs')->insert([
            'actor_id' => $request->user()->id, 'action' => 'audit_logs.exported',
            'subject_type' => self::class, 'subject_id' => 'collection',
            'request_id' => substr((string) $request->headers->get('X-Request-ID'), 0, 64) ?: null,
            'metadata' => json_encode(['filters' => $filters], JSON_THROW_ON_ERROR),
            'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }
}
