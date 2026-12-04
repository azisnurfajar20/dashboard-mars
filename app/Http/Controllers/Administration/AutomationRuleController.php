<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MarketingWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class AutomationRuleController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['enabled', 'disabled'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $rules = DB::table('automation_rules')->select('automation_rules.*')
            ->selectSub(fn ($query) => $query->from('automation_logs')
                ->whereColumn('automation_logs.automation_rule_id', 'automation_rules.id')->selectRaw('COUNT(*)'), 'runs_count')
            ->selectSub(fn ($query) => $query->from('automation_logs')
                ->whereColumn('automation_logs.automation_rule_id', 'automation_rules.id')
                ->orderByDesc('executed_at')->limit(1)->select('status'), 'last_status')
            ->when(! empty($filters['q']), fn ($query) => $query->where(fn ($search) => $search
                ->where('name', 'like', '%'.$filters['q'].'%')->orWhere('code', 'like', '%'.$filters['q'].'%')))
            ->when(isset($filters['status']), fn ($query) => $query->where('is_enabled', $filters['status'] === 'enabled'))
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('administration.automation.index', compact('rules', 'filters'));
    }

    public function create(): View
    {
        return view('administration.automation.form', [
            'rule' => null,
            'leads' => DB::table('leads')->whereNull('deleted_at')->orderBy('full_name')->limit(500)->get(['id', 'full_name']),
            'assignees' => app(MarketingWorkspace::class)->assignees()->where('account_status', 'active')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedRule($request);
        $id = DB::table('automation_rules')->insertGetId([
            'code' => $data['code'], 'name' => $data['name'], 'is_enabled' => false,
            'configuration' => json_encode($data['configuration'], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit($request->user(), 'automation_rule.created', $id, ['name' => $data['name']]);

        return to_route('administration.automation.edit', $id)->with('status', 'Aturan dibuat dalam keadaan nonaktif.');
    }

    public function edit(int $automationRule): View
    {
        $rule = $this->findRule($automationRule);
        $rule->configuration = json_decode($rule->configuration, true, flags: JSON_THROW_ON_ERROR);

        return view('administration.automation.form', [
            'rule' => $rule,
            'leads' => DB::table('leads')->whereNull('deleted_at')->orderBy('full_name')->limit(500)->get(['id', 'full_name']),
            'assignees' => app(MarketingWorkspace::class)->assignees()->where('account_status', 'active')->orderBy('name')->get(['id', 'name']),
            'logs' => DB::table('automation_logs')->where('automation_rule_id', $rule->id)->orderByDesc('executed_at')->limit(30)->get(),
        ]);
    }

    public function update(Request $request, int $automationRule): RedirectResponse
    {
        $rule = $this->findRule($automationRule);
        $data = $this->validatedRule($request, $automationRule);
        DB::table('automation_rules')->where('id', $automationRule)->update([
            'code' => $data['code'], 'name' => $data['name'],
            'configuration' => json_encode($data['configuration'], JSON_THROW_ON_ERROR),
            'version' => (int) $rule->version + 1, 'updated_at' => now(),
        ]);
        $this->audit($request->user(), 'automation_rule.updated', $automationRule, [
            'before' => ['name' => $rule->name, 'version' => $rule->version, 'configuration' => json_decode($rule->configuration, true)],
            'after' => ['name' => $data['name'], 'version' => (int) $rule->version + 1, 'configuration' => $data['configuration']],
        ]);

        return back()->with('status', 'Aturan diperbarui.');
    }

    public function duplicate(Request $request, int $automationRule): RedirectResponse
    {
        $rule = $this->findRule($automationRule);
        $copyId = DB::table('automation_rules')->insertGetId([
            'code' => Str::limit($rule->code, 50, '').'-copy-'.Str::lower(Str::random(6)),
            'name' => Str::limit($rule->name.' (salinan)', 150), 'is_enabled' => false,
            'configuration' => $rule->configuration, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit($request->user(), 'automation_rule.duplicated', $copyId, ['source_id' => $rule->id]);

        return to_route('administration.automation.edit', $copyId)->with('status', 'Salinan aturan dibuat dalam keadaan nonaktif.');
    }

    public function toggle(Request $request, int $automationRule): RedirectResponse
    {
        $rule = $this->findRule($automationRule);
        $enabled = ! (bool) $rule->is_enabled;
        DB::table('automation_rules')->where('id', $automationRule)->update(['is_enabled' => $enabled, 'updated_at' => now()]);
        $this->audit($request->user(), $enabled ? 'automation_rule.enabled' : 'automation_rule.disabled', $automationRule, [
            'before' => (bool) $rule->is_enabled, 'after' => $enabled,
        ]);

        return back()->with('status', $enabled ? 'Aturan diaktifkan.' : 'Aturan dinonaktifkan.');
    }

    public function dryRun(Request $request, int $automationRule)
    {
        $rule = $this->findRule($automationRule);
        $configuration = json_decode($rule->configuration, true, flags: JSON_THROW_ON_ERROR);
        abort_unless(($configuration['trigger'] ?? null) === 'manual', 422, 'Pratinjau manual hanya berlaku untuk trigger manual.');
        $input = $request->validate([
            'lead_id' => ['required', 'integer', Rule::exists('leads', 'id')->whereNull('deleted_at')],
            'assigned_user_id' => ['required', 'integer', $this->assigneeRule()],
            'due_at' => ['required', 'date', 'after:now'],
        ]);

        return view('administration.automation.preview', [
            'rule' => $rule, 'configuration' => $configuration, 'input' => $input,
            'lead' => DB::table('leads')->where('id', $input['lead_id'])->first(['id', 'full_name']),
            'assignee' => User::query()->findOrFail($input['assigned_user_id']),
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function execute(Request $request, int $automationRule): RedirectResponse
    {
        $data = $request->validate([
            'lead_id' => ['required', 'integer', Rule::exists('leads', 'id')->whereNull('deleted_at')],
            'assigned_user_id' => ['required', 'integer', $this->assigneeRule()],
            'due_at' => ['required', 'date', 'after:now'],
            'execution_key' => ['required', 'uuid'],
        ]);
        $rule = $this->findRule($automationRule);
        abort_unless($rule->is_enabled, 409, 'Aktifkan aturan sebelum menjalankannya.');
        $configuration = json_decode($rule->configuration, true, flags: JSON_THROW_ON_ERROR);
        abort_unless(($configuration['trigger'] ?? null) === 'manual'
            && ($configuration['action'] ?? null) === 'create_follow_up_task', 422);

        $executionKey = 'manual:'.$rule->id.':'.$data['execution_key'];
        $existing = DB::table('automation_logs')->where('execution_key', $executionKey)->first();
        if ($existing) {
            return back()->with('status', 'Permintaan eksekusi ini sudah diproses dengan status '.$existing->status.'.');
        }

        try {
            DB::transaction(function () use ($request, $rule, $data, $executionKey): void {
                DB::table('automation_logs')->insert([
                    'automation_rule_id' => $rule->id, 'execution_key' => $executionKey, 'status' => 'running',
                    'executed_at' => now(), 'context' => json_encode(['lead_id' => $data['lead_id']], JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $taskDedupeKey = 'automation:'.hash('sha256', $executionKey);
                DB::table('tasks')->insertOrIgnore([
                    'lead_id' => $data['lead_id'], 'assigned_user_id' => $data['assigned_user_id'],
                    'title' => $rule->name, 'category' => 'follow_up', 'priority' => 'normal', 'status' => 'open',
                    'dedupe_key' => $taskDedupeKey,
                    'due_at' => CarbonImmutable::parse($data['due_at'], 'Asia/Jakarta')->setTimezone(config('app.timezone')),
                    'notes' => 'Dibuat oleh aturan otomasi '.$rule->code,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('automation_logs')->where('execution_key', $executionKey)->update([
                    'status' => 'success', 'context' => json_encode([
                        'lead_id' => $data['lead_id'], 'assigned_user_id' => $data['assigned_user_id'],
                        'task_dedupe_key' => $taskDedupeKey,
                    ], JSON_THROW_ON_ERROR), 'updated_at' => now(),
                ]);
                $this->audit($request->user(), 'automation_rule.executed', $rule->id, ['execution_key' => $executionKey]);
            });
        } catch (Throwable $exception) {
            $existing = DB::table('automation_logs')->where('execution_key', $executionKey)->first();
            if ($existing) {
                return back()->with('status', 'Permintaan eksekusi ini sudah diproses dengan status '.$existing->status.'.');
            }

            DB::table('automation_logs')->insertOrIgnore([
                'automation_rule_id' => $rule->id, 'execution_key' => $executionKey, 'status' => 'failed',
                'executed_at' => now(), 'context' => json_encode(['lead_id' => $data['lead_id']], JSON_THROW_ON_ERROR),
                'error_message' => Str::limit($exception->getMessage(), 2000), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return back()->withErrors(['execution' => 'Eksekusi gagal. Periksa riwayat aturan untuk detailnya.']);
        }

        return to_route('administration.automation.index')->with('status', 'Tugas follow-up dibuat.');
    }

    private function validatedRule(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64', Rule::unique('automation_rules', 'code')->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:150'],
            'trigger' => ['required', Rule::in(['manual', 'overdue_follow_up', 'interview_reminder', 'registration_reminder', 'content_reminder', 'selection_follow_up', 'payment_reminder', 'overdue_payment_reminder'])],
            'action' => ['required', Rule::in(['create_follow_up_task', 'create_internal_reminder'])],
            'interval_days' => ['required_unless:trigger,manual', 'nullable', 'integer', 'min:1', 'max:90'],
        ]);
        $expectedAction = in_array($data['trigger'], ['manual', 'overdue_follow_up'], true)
            ? 'create_follow_up_task' : 'create_internal_reminder';
        if ($data['action'] !== $expectedAction) {
            throw ValidationException::withMessages(['action' => 'Pilih aksi yang didukung untuk trigger ini.']);
        }
        $data['configuration'] = ['trigger' => $data['trigger'], 'action' => $data['action']];
        if ($data['trigger'] !== 'manual') {
            $data['configuration']['interval_days'] = (int) $data['interval_days'];
        }
        unset($data['trigger'], $data['action'], $data['interval_days']);

        return $data;
    }

    private function assigneeRule(): Exists
    {
        return Rule::exists('users', 'id')->whereIn(
            'id', app(MarketingWorkspace::class)->assignees()->where('account_status', 'active')->pluck('id')->all(),
        );
    }

    private function findRule(int $id): object
    {
        $rule = DB::table('automation_rules')->where('id', $id)->first();
        abort_if($rule === null, 404);

        return $rule;
    }

    private function audit(User $actor, string $action, int $id, array $metadata): void
    {
        DB::table('audit_logs')->insert([
            'actor_id' => $actor->id, 'action' => $action, 'subject_type' => 'automation_rule',
            'subject_id' => (string) $id, 'request_id' => substr((string) request()->header('X-Request-ID'), 0, 64) ?: null,
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR), 'occurred_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
