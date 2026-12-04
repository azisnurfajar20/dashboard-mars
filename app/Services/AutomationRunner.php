<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class AutomationRunner
{
    private const MAX_ATTEMPTS = 3;

    public function processScheduledReminders(): int
    {
        $processed = 0;
        $rules = DB::table('automation_rules')->where('is_enabled', true)->get();

        foreach ($rules as $rule) {
            $configuration = json_decode($rule->configuration, true);
            $trigger = $configuration['trigger'] ?? null;
            if (! is_array($configuration) || ! in_array($trigger, [
                'interview_reminder', 'registration_reminder', 'content_reminder', 'selection_follow_up',
                'payment_reminder', 'overdue_payment_reminder',
            ], true) || ($configuration['action'] ?? null) !== 'create_internal_reminder') {
                continue;
            }
            foreach ($this->reminderCandidates($trigger, max(1, min(90, (int) ($configuration['interval_days'] ?? 1))), (int) $rule->id) as $candidate) {
                $processed += (int) $this->processReminder($rule, $candidate, $configuration);
            }
        }

        return $processed;
    }

    public function processOverdueFollowUps(): int
    {
        $rules = DB::table('automation_rules')->where('is_enabled', true)->get();
        $processed = 0;

        foreach ($rules as $rule) {
            $configuration = json_decode($rule->configuration, true);
            if (! is_array($configuration) || ($configuration['trigger'] ?? null) !== 'overdue_follow_up'
                || ($configuration['action'] ?? null) !== 'create_follow_up_task') {
                continue;
            }

            DB::table('follow_ups')->join('leads', 'leads.id', '=', 'follow_ups.lead_id')
                ->where('follow_ups.status', 'scheduled')->where('follow_ups.due_at', '<', now())
                ->whereNull('leads.deleted_at')->whereNull('leads.do_not_contact_at')
                ->select('follow_ups.id')->orderBy('follow_ups.id')->chunkById(100, function ($rows) use ($rule, $configuration, &$processed): void {
                    foreach ($rows as $row) {
                        $processed += (int) $this->processOne($rule, (int) $row->id, $configuration);
                    }
                }, 'follow_ups.id', 'id');
        }

        return $processed;
    }

    private function processOne(object $rule, int $followUpId, array $configuration): bool
    {
        $executionKey = 'scheduled:'.$rule->id.':follow-up:'.$followUpId;
        $attempt = 0;
        try {
            DB::transaction(function () use ($rule, $followUpId, $configuration, $executionKey, &$attempt): void {
                $activeRule = DB::table('automation_rules')->where('id', $rule->id)->where('is_enabled', true)->lockForUpdate()->first();
                if ($activeRule === null) {
                    return;
                }
                $rule = $activeRule;
                $followUp = DB::table('follow_ups')->where('id', $followUpId)->lockForUpdate()->first();
                if ($followUp === null || $followUp->status !== 'scheduled' || $followUp->due_at >= now()) {
                    return;
                }
                $existing = DB::table('automation_logs')->where('execution_key', $executionKey)->lockForUpdate()->first();
                if ($existing && in_array($existing->status, ['success', 'skipped'], true)) {
                    return;
                }
                $attempt = (int) ($existing->retry_count ?? 0) + 1;
                if ($attempt > self::MAX_ATTEMPTS) {
                    return;
                }

                $lead = DB::table('leads')->where('id', $followUp->lead_id)->whereNull('deleted_at')->first();
                $assigneeId = $followUp->assigned_user_id ?: $lead?->assigned_user_id;
                $assigneeActive = $assigneeId && DB::table('users')->where('id', $assigneeId)->where('account_status', 'active')->exists();
                $context = ['trigger' => 'overdue_follow_up', 'follow_up_id' => $followUpId, 'lead_id' => $followUp->lead_id];
                if (! $lead || ! $assigneeActive) {
                    $this->saveLog($rule, $executionKey, 'skipped', $attempt, $context, null);

                    return;
                }

                $now = now();
                $this->saveLog($rule, $executionKey, 'running', $attempt, $context, null);
                $taskDedupeKey = 'automation:'.hash('sha256', $executionKey);
                DB::table('tasks')->insertOrIgnore([
                    'lead_id' => $lead->id, 'follow_up_id' => $followUpId, 'assigned_user_id' => $assigneeId,
                    'title' => $rule->name, 'category' => 'follow_up', 'priority' => 'normal', 'status' => 'open',
                    'dedupe_key' => $taskDedupeKey,
                    'due_at' => CarbonImmutable::now(config('app.timezone'))->addDays(max(1, min(90, (int) ($configuration['interval_days'] ?? 1)))),
                    'notes' => 'Pengingat dibuat oleh aturan otomasi '.$rule->code,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $context += ['assigned_user_id' => $assigneeId, 'task_dedupe_key' => $taskDedupeKey];
                $this->saveLog($rule, $executionKey, 'success', $attempt, $context, null);
                DB::table('audit_logs')->insert([
                    'actor_id' => null, 'action' => 'automation_rule.executed', 'subject_type' => 'automation_rule',
                    'subject_id' => (string) $rule->id,
                    'metadata' => json_encode($context + ['execution_key' => $executionKey], JSON_THROW_ON_ERROR),
                    'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }, 3);
        } catch (Throwable $exception) {
            $this->saveLog($rule, $executionKey, 'failed', max(1, $attempt), [
                'trigger' => 'overdue_follow_up', 'follow_up_id' => $followUpId,
            ], Str::limit($exception->getMessage(), 2000));
        }

        return $attempt > 0;
    }

    private function reminderCandidates(string $trigger, int $days, int $ruleId): iterable
    {
        $until = now()->addDays($days);
        $query = match ($trigger) {
            'interview_reminder' => DB::table('interviews as i')->join('applications as a', 'a.id', '=', 'i.application_id')
                ->join('leads as l', 'l.id', '=', 'a.lead_id')->join('users as u', 'u.id', '=', 'i.interviewer_id')
                ->whereIn('i.status', ['scheduled', 'confirmed'])->whereBetween('i.starts_at', [now(), $until])
                ->where('u.account_status', 'active')->selectRaw("'interviews' as source_table, i.id as source_id, 'interview' as task_category")
                ->addSelect('a.lead_id', 'i.interviewer_id as assigned_user_id', 'i.starts_at as event_at'),
            'registration_reminder' => DB::table('registrations as r')->join('applications as a', 'a.id', '=', 'r.application_id')
                ->join('leads as l', 'l.id', '=', 'a.lead_id')->join('users as u', 'u.id', '=', DB::raw('COALESCE(a.assigned_user_id, l.assigned_user_id)'))
                ->whereIn('r.status', ['pending', 'confirmed', 'incomplete', 'in_progress'])
                ->whereNotNull('r.deadline')->whereBetween('r.deadline', [today()->toDateString(), $until->toDateString()])
                ->where('u.account_status', 'active')->selectRaw("'registrations' as source_table, r.id as source_id, 'registration' as task_category")
                ->addSelect('a.lead_id', DB::raw('u.id as assigned_user_id'), DB::raw('r.deadline as event_at')),
            'content_reminder' => DB::table('content_plans as c')->join('users as u', 'u.id', '=', 'c.assigned_user_id')
                ->whereNotIn('c.status', ['published', 'cancelled'])->whereBetween('c.scheduled_at', [now(), $until])
                ->where('u.account_status', 'active')->selectRaw("'content_plans' as source_table, c.id as source_id, 'content' as task_category")
                ->addSelect(DB::raw('NULL as lead_id'), 'c.assigned_user_id', 'c.scheduled_at as event_at'),
            'payment_reminder', 'overdue_payment_reminder' => $this->paymentReminderCandidates($trigger, $days, $until),
            'selection_follow_up' => DB::table('selection_results as s')->join('applications as a', 'a.id', '=', 's.application_id')
                ->join('leads as l', 'l.id', '=', 'a.lead_id')->join('users as u', 'u.id', '=', DB::raw('COALESCE(a.assigned_user_id, l.assigned_user_id)'))
                ->whereNotNull('s.approved_at')->whereIn('s.outcome', ['accepted', 'conditionally_accepted'])
                ->whereNull('s.published_at')->where('u.account_status', 'active')
                ->selectRaw("'selection_results' as source_table, s.id as source_id, 'selection' as task_category")
                ->addSelect('a.lead_id', DB::raw('u.id as assigned_user_id'), 's.approved_at as event_at'),
        };

        $sourceId = match ($trigger) {
            'interview_reminder' => 'i.id', 'registration_reminder' => 'r.id', 'content_reminder' => 'c.id',
            'payment_reminder', 'overdue_payment_reminder' => 'pi.id', 'selection_follow_up' => 's.id',
        };

        return $this->pendingReminderCandidates($query, $sourceId, $trigger, $ruleId);
    }

    private function paymentReminderCandidates(string $trigger, int $days, CarbonInterface $until)
    {
        $query = DB::table('payment_installments as pi')->join('payment_plans as pp', 'pp.id', '=', 'pi.payment_plan_id')
            ->join('registrations as r', 'r.id', '=', 'pp.registration_id')->join('applications as a', 'a.id', '=', 'r.application_id')
            ->join('leads as l', 'l.id', '=', 'a.lead_id')
            ->join('users as u', 'u.id', '=', DB::raw('COALESCE(a.assigned_user_id, l.assigned_user_id)'))
            ->whereNull('pp.cancelled_at')->where('u.account_status', 'active')
            ->whereRaw('pi.amount > COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.payment_installment_id = pi.id AND p.status = ?), 0)', ['verified']);
        if ($trigger === 'payment_reminder') {
            $query->whereBetween('pi.due_on', [today()->toDateString(), $until->toDateString()]);
        } else {
            $query->where('pi.due_on', '<', today()->toDateString());
        }

        return $query->selectRaw("'payment_installments' as source_table, pi.id as source_id, ? as task_category", [
            $trigger === 'payment_reminder' ? 'payment_reminder' : 'overdue_payment',
        ])->addSelect('a.lead_id', DB::raw('u.id as assigned_user_id'), 'pi.due_on as event_at')
            ->orderBy('source_id');
    }

    private function pendingReminderCandidates($query, string $sourceId, string $trigger, int $ruleId): iterable
    {
        $prefix = 'scheduled:'.$ruleId.':'.$trigger.':';
        $wrappedSourceId = DB::connection()->getQueryGrammar()->wrap($sourceId);
        $expression = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)
            ? 'CONCAT(?, CAST('.$wrappedSourceId.' AS CHAR))'
            : '? || CAST('.$wrappedSourceId.' AS TEXT)';

        return $query->whereNotExists(fn ($logs) => $logs->selectRaw('1')->from('automation_logs as terminal_logs')
            ->whereIn('terminal_logs.status', ['success', 'skipped'])
            ->whereRaw('terminal_logs.execution_key = '.$expression, [$prefix]))
            ->orderBy('source_id')->lazy(500);
    }

    private function processReminder(object $rule, object $candidate, array $configuration): bool
    {
        $executionKey = 'scheduled:'.$rule->id.':'.($configuration['trigger'] ?? 'reminder').':'.$candidate->source_id;
        $attempt = 0;
        try {
            DB::transaction(function () use ($rule, $candidate, $configuration, $executionKey, &$attempt): void {
                $activeRule = DB::table('automation_rules')->where('id', $rule->id)->where('is_enabled', true)->lockForUpdate()->first();
                if ($activeRule === null) {
                    return;
                }
                $rule = $activeRule;
                $existing = DB::table('automation_logs')->where('execution_key', $executionKey)->lockForUpdate()->first();
                if ($existing && in_array($existing->status, ['success', 'skipped'], true)) {
                    return;
                }
                $attempt = (int) ($existing->retry_count ?? 0) + 1;
                if ($attempt > self::MAX_ATTEMPTS) {
                    return;
                }
                $source = DB::table($candidate->source_table)->where('id', $candidate->source_id)->lockForUpdate()->first();
                $assignee = DB::table('users')->where('id', $candidate->assigned_user_id)->where('account_status', 'active')->exists();
                if (! $source || ! $assignee || ! $this->candidateStillApplies($candidate, $source)) {
                    $this->saveLog($rule, $executionKey, 'skipped', $attempt, (array) $candidate, null);

                    return;
                }
                $context = [
                    'trigger' => $configuration['trigger'], 'source_table' => $candidate->source_table,
                    'source_id' => $candidate->source_id, 'lead_id' => $candidate->lead_id,
                    'assigned_user_id' => $candidate->assigned_user_id, 'event_at' => $candidate->event_at,
                ];
                $now = now();
                $this->saveLog($rule, $executionKey, 'running', $attempt, $context, null);
                $taskDedupeKey = 'automation:'.hash('sha256', $executionKey);
                DB::table('tasks')->insertOrIgnore([
                    'lead_id' => $candidate->lead_id, 'interview_id' => $candidate->source_table === 'interviews' ? $candidate->source_id : null,
                    'content_plan_id' => $candidate->source_table === 'content_plans' ? $candidate->source_id : null,
                    'payment_installment_id' => $candidate->source_table === 'payment_installments' ? $candidate->source_id : null,
                    'assigned_user_id' => $candidate->assigned_user_id, 'title' => $rule->name,
                    'category' => $candidate->task_category, 'priority' => 'normal', 'status' => 'open',
                    'dedupe_key' => $taskDedupeKey, 'due_at' => $now,
                    'notes' => 'Pengingat dibuat oleh aturan otomasi '.$rule->code.'; jadwal terkait: '.$candidate->event_at,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $context['task_dedupe_key'] = $taskDedupeKey;
                $this->saveLog($rule, $executionKey, 'success', $attempt, $context, null);
                DB::table('audit_logs')->insert([
                    'actor_id' => null, 'action' => 'automation_rule.executed', 'subject_type' => 'automation_rule',
                    'subject_id' => (string) $rule->id, 'metadata' => json_encode($context + ['execution_key' => $executionKey], JSON_THROW_ON_ERROR),
                    'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }, 3);
        } catch (Throwable $exception) {
            $this->saveLog($rule, $executionKey, 'failed', max(1, $attempt), ['source_id' => $candidate->source_id], Str::limit($exception->getMessage(), 2000));
        }

        return $attempt > 0;
    }

    private function candidateStillApplies(object $candidate, object $source): bool
    {
        return match ($candidate->source_table) {
            'interviews' => in_array($source->status, ['scheduled', 'confirmed'], true)
                && $source->interviewer_id == $candidate->assigned_user_id
                && CarbonImmutable::parse($source->starts_at, config('app.timezone'))->greaterThanOrEqualTo(now()),
            'registrations' => in_array($source->status, ['pending', 'confirmed', 'incomplete', 'in_progress'], true)
                && $source->deadline >= today()->toDateString()
                && (int) DB::table('applications')->join('leads', 'leads.id', '=', 'applications.lead_id')
                    ->where('applications.id', $source->application_id)->selectRaw('COALESCE(applications.assigned_user_id, leads.assigned_user_id) as assigned_user_id')->value('assigned_user_id') === (int) $candidate->assigned_user_id,
            'content_plans' => ! in_array($source->status, ['published', 'cancelled'], true)
                && $source->assigned_user_id == $candidate->assigned_user_id
                && CarbonImmutable::parse($source->scheduled_at, config('app.timezone'))->greaterThanOrEqualTo(now()),
            'selection_results' => $source->approved_at !== null && $source->published_at === null
                && in_array($source->outcome, ['accepted', 'conditionally_accepted'], true)
                && (int) DB::table('applications')->join('leads', 'leads.id', '=', 'applications.lead_id')
                    ->where('applications.id', $source->application_id)->selectRaw('COALESCE(applications.assigned_user_id, leads.assigned_user_id) as assigned_user_id')->value('assigned_user_id') === (int) $candidate->assigned_user_id,
            'payment_installments' => $this->paymentStillOutstanding($candidate, $source),
            default => false,
        };
    }

    private function paymentStillOutstanding(object $candidate, object $source): bool
    {
        $dueOn = CarbonImmutable::parse($source->due_on)->toDateString();
        $isDueReminder = $candidate->task_category === 'payment_reminder';
        $dateMatches = $isDueReminder ? $dueOn >= today()->toDateString() : $dueOn < today()->toDateString();

        return $dateMatches
            && DB::table('payment_plans')->where('id', $source->payment_plan_id)->whereNull('cancelled_at')->exists()
            && (float) $source->amount > (float) DB::table('payments')->where('payment_installment_id', $source->id)
                ->where('status', 'verified')->sum('amount');
    }

    private function saveLog(object $rule, string $executionKey, string $status, int $attempt, array $context, ?string $error): void
    {
        $now = now();
        DB::table('automation_logs')->upsert([[
            'automation_rule_id' => $rule->id, 'execution_key' => $executionKey, 'status' => $status,
            'executed_at' => $now, 'context' => json_encode($context, JSON_THROW_ON_ERROR), 'error_message' => $error,
            'rule_version' => $rule->version, 'retry_count' => $attempt, 'created_at' => $now, 'updated_at' => $now,
        ]], ['execution_key'], ['status', 'executed_at', 'context', 'error_message', 'rule_version', 'retry_count', 'updated_at']);
    }
}
