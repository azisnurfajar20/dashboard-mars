<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Task;
use App\Models\User;
use App\Policies\MarsAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class LeadWorkflow
{
    public function __construct(private MarsAccess $access) {}

    public function create(User $actor, array $fields): Lead
    {
        return DB::transaction(function () use ($actor, $fields): Lead {
            $now = now();
            $lead = new Lead($fields);
            $lead->assigned_user_id = $actor->getKey();
            $lead->do_not_contact_at = ($fields['do_not_contact'] ?? false) ? $now : null;
            $lead->save();

            DB::table('lead_status_histories')->insert([
                'lead_id' => $lead->id, 'changed_by' => $actor->getKey(),
                'from_status' => null, 'to_status' => $lead->status, 'changed_at' => $now,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->recordLeadActivity($lead, $actor, 'lead_created', 'Lead dibuat.');

            if ($lead->do_not_contact_at === null) {
                $task = new Task;
                $task->lead_id = $lead->id;
                $task->assigned_user_id = $actor->getKey();
                $task->title = 'Tindak lanjut awal';
                $task->category = 'follow_up';
                $task->status = 'open';
                $task->dedupe_key = "lead:{$lead->id}:initial_follow_up";
                $task->due_at = $now->copy()->addDay();
                $task->save();
            }

            return $lead;
        }, 3);
    }

    public function update(User $actor, string $id, array $fields): Lead
    {
        return DB::transaction(function () use ($actor, $id, $fields): Lead {
            $lead = $this->access->leads($actor)->lockForUpdate()->findOrFail($id);
            $wasOptedOut = $lead->do_not_contact_at !== null;
            $lead->fill($fields);

            if (array_key_exists('do_not_contact', $fields)) {
                $lead->do_not_contact_at = $fields['do_not_contact'] ? ($lead->do_not_contact_at ?? now()) : null;
            }

            if ($lead->do_not_contact_at !== null) {
                $this->cancelContactWork($lead, $actor);
                if (! $wasOptedOut) {
                    $this->recordLeadActivity($lead, $actor, 'contact_opted_out', 'Kontak dinonaktifkan.');
                }
            } elseif ($wasOptedOut) {
                $this->recordLeadActivity($lead, $actor, 'contact_opted_in', 'Kontak diaktifkan kembali.');
            }

            $lead->save();

            return $lead;
        }, 3);
    }

    public function complete(User $actor, string $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            // Use the same lead-before-task lock order as opt-out.
            $visibleTask = $this->access->tasks($actor)->findOrFail($id);
            $lead = $visibleTask->lead_id === null ? null
                : $this->access->leads($actor)->lockForUpdate()->findOrFail($visibleTask->lead_id);
            $task = $this->access->tasks($actor)->lockForUpdate()->findOrFail($id);

            abort_unless($task->lead_id === $visibleTask->lead_id, 409);
            if ($task->status === 'completed') {
                return;
            }

            abort_unless($task->status === 'open', 409, 'Tugas ini tidak lagi terbuka.');
            abort_if($lead?->do_not_contact_at !== null && $task->isContactWork(), 409, 'Kontak telah dinonaktifkan.');

            $task->status = 'completed';
            $task->completed_by = $actor->getKey();
            $task->completed_at = now();
            $task->save();
            $this->recordTaskActivity($task, $actor, 'completed');

            if ($lead !== null) {
                $this->recordLeadActivity($lead, $actor, 'task_completed', 'Tugas diselesaikan.');
            }
        }, 3);
    }

    private function cancelContactWork(Lead $lead, User $actor): void
    {
        $followUps = DB::table('follow_ups')->where('lead_id', $lead->id);
        Task::query()->where('status', 'open')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $direct) => $direct->where('lead_id', $lead->id)
                    ->where(fn (Builder $contact) => $contact->whereNotNull('follow_up_id')
                        ->orWhereIn('category', Task::CONTACT_CATEGORIES)))
                ->orWhereIn('follow_up_id', (clone $followUps)->select('id')))
            ->lockForUpdate()->eachById(function (Task $task) use ($actor): void {
                $task->status = 'cancelled';
                $task->save();
                $this->recordTaskActivity($task, $actor, 'cancelled');
            });

        $followUps->where('status', 'scheduled')->update(['status' => 'cancelled', 'updated_at' => now()]);
    }

    private function recordLeadActivity(Lead $lead, User $actor, string $type, string $notes): void
    {
        $activity = new LeadActivity;
        $activity->lead_id = $lead->id;
        $activity->actor_id = $actor->getKey();
        $activity->type = $type;
        $activity->notes = $notes;
        $activity->occurred_at = now();
        $activity->save();
    }

    private function recordTaskActivity(Task $task, User $actor, string $action): void
    {
        $now = now();
        DB::table('task_activities')->insert([
            'task_id' => $task->id, 'actor_id' => $actor->getKey(), 'action' => $action,
            'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }
}
