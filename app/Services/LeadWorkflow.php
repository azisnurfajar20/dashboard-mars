<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Policies\MarsAccess;
use App\Support\WhatsApp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class LeadWorkflow
{
    public function __construct(private MarsAccess $access, private MarsSettings $settings) {}

    public function create(User $actor, array $fields): Lead
    {
        return DB::transaction(function () use ($actor, $fields): Lead {
            $now = now();
            $lead = new Lead($fields);
            $lead->priority = $fields['priority'] ?? $this->settings->get('marketing.default_lead_priority') ?? 'cold';
            if (empty($lead->lead_source_id)) {
                $defaultSourceId = $this->settings->get('marketing.default_lead_source_id');
                if ($defaultSourceId && DB::table('lead_sources')->where('id', $defaultSourceId)->where('is_active', true)->exists()) {
                    $lead->lead_source_id = $defaultSourceId;
                }
            }
            $lead->assigned_user_id = $actor->getKey();
            $lead->do_not_contact_at = ($fields['do_not_contact'] ?? false) ? $now : null;
            $this->ensureUniqueContact($lead);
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
                $interval = max(1, min(90, (int) $this->settings->get('marketing.default_follow_up_interval_days')));
                $task->due_at = $now->copy()->addDays($interval);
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
            if ($lead->isDirty(['admission_period_id', 'email', 'whatsapp'])) {
                $this->ensureUniqueContact($lead);
            }

            if (array_key_exists('do_not_contact', $fields)) {
                $lead->do_not_contact_at = $fields['do_not_contact'] ? ($lead->do_not_contact_at ?? now()) : null;
            }

            if ($lead->do_not_contact_at !== null) {
                $this->cancelContactWork($lead, $actor);
                $lead->next_follow_up_at = null;
                if (! $wasOptedOut) {
                    $this->recordLeadActivity($lead, $actor, 'contact_opted_out', 'Kontak dinonaktifkan.');
                }
            } elseif ($wasOptedOut) {
                $this->recordLeadActivity($lead, $actor, 'contact_opted_in', 'Kontak diaktifkan kembali.');
            }

            $changes = array_intersect(array_keys($lead->getDirty()), $lead->getFillable());
            $lead->save();
            if ($changes !== []) {
                $this->recordLeadActivity($lead, $actor, 'lead_updated', 'Informasi lead diperbarui.');
            }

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

    public function changeStage(User $actor, string $id, string $stage, ?string $reason, bool $confirmed): Lead
    {
        return DB::transaction(function () use ($actor, $id, $stage, $reason, $confirmed): Lead {
            $lead = $this->access->leads($actor)->lockForUpdate()->findOrFail($id);
            if ($lead->status === $stage) {
                return $lead;
            }

            $labels = config('lead-pipeline.stages');
            if (! isset($labels[$stage]) || ($stage === 'registered' && ! $confirmed)) {
                throw ValidationException::withMessages(['stage' => 'Pilih tahap yang valid dan konfirmasi pendaftaran sebelum memilih Registered.']);
            }

            if (in_array($stage, ['applied', 'registered'], true)) {
                $applications = DB::table('applications')->where('lead_id', $lead->id)->whereNull('archived_at');
                $hasApplication = $applications->exists();
                if ($stage === 'applied' && ! $hasApplication) {
                    throw ValidationException::withMessages(['stage' => 'Buat pendaftaran terlebih dahulu sebelum memilih Applied.']);
                }
                if ($stage === 'registered' && $hasApplication && ! $applications->where('status', 'registered')->exists()) {
                    throw ValidationException::withMessages(['stage' => 'Selesaikan registrasi ulang di modul Penerimaan sebelum memilih Registered.']);
                }
            }

            return $this->updateStage($lead, $actor, $stage, $reason);
        }, 3);
    }

    public function recordApplicationSubmission(User $actor, Lead $lead): Lead
    {
        if (in_array($lead->status, ['registered', 'applied'], true)) {
            return $lead;
        }

        return $this->updateStage($lead, $actor, 'applied', 'Pendaftaran dibuat di modul Penerimaan.');
    }

    public function confirmAdmissionRegistration(User $actor, Lead $lead): Lead
    {
        Gate::forUser($actor)->authorize('mars.admission');

        return $lead->status === 'registered'
            ? $lead
            : $this->updateStage($lead, $actor, 'registered', 'Registrasi ulang selesai di modul Penerimaan.');
    }

    private function updateStage(Lead $lead, User $actor, string $stage, ?string $reason): Lead
    {
        $labels = config('lead-pipeline.stages');
        $previous = $lead->status;
        $fromLabel = $labels[$lead->pipelineStage()] ?? $previous;
        $now = now();
        $lead->status = $stage;
        $lead->save();
        DB::table('lead_status_histories')->insert([
            'lead_id' => $lead->id,
            'changed_by' => $actor->id,
            'from_status' => $previous,
            'to_status' => $stage,
            'reason' => $reason,
            'changed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $notes = $fromLabel.' → '.$labels[$stage];
        if ($stage === 'registered') {
            $notes .= '. Pendaftaran dikonfirmasi.';
        }
        if ($reason !== null) {
            $notes .= ' '.$reason;
        }
        $this->recordLeadActivity($lead, $actor, 'lead_stage_changed', $notes);

        return $lead;
    }

    public function assign(User $actor, string $id, User $pic): Lead
    {
        abort_unless($actor->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER), 403);
        if (! $this->access->canAccess($pic)) {
            throw ValidationException::withMessages(['assigned_user_id' => 'Pilih PIC yang mempunyai akses Marketing.']);
        }

        return DB::transaction(function () use ($actor, $id, $pic): Lead {
            $lead = $this->access->leads($actor)->lockForUpdate()->findOrFail($id);
            if ($lead->assigned_user_id === $pic->id) {
                return $lead;
            }

            $previous = $lead->assigned_user_id;
            $lead->assigned_user_id = $pic->id;
            $lead->save();
            Task::query()->where('lead_id', $lead->id)->where('status', 'open')
                ->where('assigned_user_id', $previous)->update(['assigned_user_id' => $pic->id]);
            DB::table('follow_ups')->where('lead_id', $lead->id)->where('status', 'scheduled')
                ->where('assigned_user_id', $previous)->update(['assigned_user_id' => $pic->id, 'updated_at' => now()]);
            $this->recordLeadActivity($lead, $actor, 'lead_assigned', 'PIC ditetapkan ke '.$pic->name.'.');

            return $lead;
        }, 3);
    }

    public function archive(User $actor, string $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            $lead = $this->access->leads($actor)->lockForUpdate()->findOrFail($id);
            $this->cancelContactWork($lead, $actor);
            Task::query()->where('lead_id', $lead->id)->where('status', 'open')
                ->lockForUpdate()->eachById(function (Task $task) use ($actor): void {
                    $task->status = 'cancelled';
                    $task->save();
                    $this->recordTaskActivity($task, $actor, 'cancelled');
                });
            $this->recordLeadActivity($lead, $actor, 'lead_archived', 'Lead diarsipkan.');
            $lead->next_follow_up_at = null;
            $lead->save();
            $lead->delete();
        }, 3);
    }

    private function ensureUniqueContact(Lead $lead): void
    {
        $phone = WhatsApp::normalize($lead->whatsapp);
        $email = filled($lead->email) ? mb_strtolower(trim($lead->email)) : null;
        if ($phone === null && $email === null) {
            return;
        }

        // All form and import writers serialize checks within an admission period.
        DB::table('admission_periods')->where('id', $lead->admission_period_id)->lockForUpdate()->first();
        $contacts = Lead::withTrashed()->where('admission_period_id', $lead->admission_period_id)
            ->when($lead->exists, fn (Builder $query) => $query->whereKeyNot($lead->id))
            ->where(fn (Builder $query) => $query->whereNotNull('whatsapp')->orWhereNotNull('email'))
            ->select(['id', 'whatsapp', 'email']);

        foreach ($contacts->lockForUpdate()->cursor() as $other) {
            if ($phone !== null && $phone === WhatsApp::normalize($other->whatsapp)) {
                throw ValidationException::withMessages(['whatsapp' => 'Nomor WhatsApp sudah terdaftar di periode ini.']);
            }

            if ($email !== null && $email === mb_strtolower(trim($other->email ?? ''))) {
                throw ValidationException::withMessages(['email' => 'Email sudah terdaftar di periode ini.']);
            }
        }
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
