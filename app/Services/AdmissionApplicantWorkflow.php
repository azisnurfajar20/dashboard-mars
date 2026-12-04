<?php

namespace App\Services;

use App\Models\AdmissionPeriod;
use App\Models\Application;
use App\Models\Lead;
use App\Models\Program;
use App\Models\User;
use App\Policies\MarsAccess;
use App\Support\WhatsApp;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AdmissionApplicantWorkflow
{
    public const LEAD_FIELDS = [
        'full_name', 'gender', 'email', 'whatsapp', 'school_id', 'school_major', 'graduation_year', 'domicile', 'province', 'lead_source_id',
    ];

    public const VERIFICATION_STATES = ['submitted', 'under_verification', 'incomplete_documents', 'verified'];

    public function __construct(private MarketingWorkspace $audit, private LeadWorkflow $leadWorkflow) {}

    public function create(User $actor, array $fields, ?Lead $source = null): Application
    {
        return DB::transaction(function () use ($actor, $fields, $source): Application {
            // Serialize applicant imports and conversions for the same intake.
            AdmissionPeriod::query()->lockForUpdate()->findOrFail($fields['admission_period_id']);
            if (! AdmissionPeriod::query()->whereKey($fields['admission_period_id'])->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['admission_period_id' => 'Periode penerimaan sudah tidak aktif.']);
            }
            if (! Program::query()->whereKey($fields['program_id'])->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['program_id' => 'Program sudah tidak aktif.']);
            }
            if ($source) {
                $query = Gate::forUser($actor)->allows('mars.admission') ? Lead::query() : app(MarsAccess::class)->leads($actor);
                $lead = $query->lockForUpdate()->findOrFail($source->id);
                if ((int) $lead->admission_period_id !== (int) $fields['admission_period_id']) {
                    throw ValidationException::withMessages(['admission_period_id' => 'Periode harus sesuai dengan lead asal.']);
                }
            } else {
                $lead = $this->identity($fields);
            }

            if (Application::query()->where([
                'lead_id' => $lead->id, 'program_id' => $fields['program_id'], 'admission_period_id' => $fields['admission_period_id'],
            ])->exists()) {
                throw ValidationException::withMessages(['program_id' => 'Lead ini sudah mendaftar untuk program dan periode yang sama.']);
            }

            $applicant = new Application(Arr::except($fields, self::LEAD_FIELDS));
            $applicant->lead_id = $lead->id;
            $applicant->assigned_user_id ??= $lead->assigned_user_id;
            $applicant->submitted_at = now();
            $applicant->status = 'submitted';
            $applicant->save();
            $applicant->registration_number = sprintf('APP-%08d', $applicant->id);
            $applicant->save();

            $this->leadWorkflow->recordApplicationSubmission($actor, $lead);
            DB::table('lead_activities')->insert([
                'lead_id' => $lead->id, 'actor_id' => $actor->id, 'type' => 'application_submitted',
                'notes' => 'Pendaftaran dibuat. Nomor '.$applicant->registration_number,
                'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->log($applicant, $actor, 'application.submitted', ['status' => 'submitted']);

            return $applicant;
        }, 3);
    }

    public function review(Application $applicant, User $actor, string $action): void
    {
        abort_if($applicant->archived_at, 409);
        abort_unless(in_array($applicant->status, self::VERIFICATION_STATES, true), 409);

        $status = match ($action) {
            'review' => 'under_verification',
            'withdraw' => 'withdrawn',
            'verify' => array_diff(
                $applicant->documentRequirements(),
                $applicant->documents()->where('status', 'verified')->pluck('kind')->all()
            ) ? 'incomplete_documents' : 'verified',
        };

        if ($applicant->status === $status) {
            return;
        }
        $previous = $applicant->status;
        $applicant->forceFill([
            'status' => $status, 'verified_at' => $status === 'verified' ? now() : null,
            'verified_by' => $status === 'verified' ? $actor->id : null,
        ])->save();
        $this->audit->log($applicant, $actor, 'application.status_changed', ['from' => $previous, 'to' => $status]);
    }

    public function update(Application $applicant, User $actor, array $fields): void
    {
        DB::transaction(function () use ($applicant, $actor, $fields): void {
            AdmissionPeriod::query()->lockForUpdate()->findOrFail($applicant->admission_period_id);
            $lead = Lead::withTrashed()->lockForUpdate()->findOrFail($applicant->lead_id);
            $record = Application::query()->lockForUpdate()->findOrFail($applicant->id);
            abort_if($record->archived_at, 409);
            $lead->fill(Arr::only($fields, self::LEAD_FIELDS));
            if (array_key_exists('gender', $fields)) {
                $lead->gender = $fields['gender'];
            }
            if ($lead->isDirty(['email', 'whatsapp'])) {
                $this->ensureUniqueContact($lead, $lead->id);
            }
            $record->fill(Arr::except($fields, self::LEAD_FIELDS));
            $changes = array_merge(array_keys($record->getDirty()), array_keys($lead->getDirty()));
            $lead->save();
            $record->save();
            if ($changes !== []) {
                $this->audit->log($record, $actor, 'application.updated', ['fields' => array_values(array_unique($changes))]);
            }
        }, 3);
    }

    private function identity(array $fields): Lead
    {
        $lead = new Lead(Arr::only($fields, self::LEAD_FIELDS) + Arr::only($fields, ['program_id', 'admission_period_id']));
        $lead->gender = $fields['gender'] ?? null;
        $lead->assigned_user_id = $fields['assigned_user_id'] ?? null;
        $this->ensureUniqueContact($lead);
        $lead->save();

        return $lead;
    }

    private function ensureUniqueContact(Lead $identity, ?int $except = null): void
    {
        $whatsapp = WhatsApp::normalize($identity->whatsapp);
        $email = strtolower($identity->email ?? '');
        if ($whatsapp === null && $email === '') {
            return;
        }

        $candidates = Lead::withTrashed()->where('admission_period_id', $identity->admission_period_id)
            ->when($except, fn ($query) => $query->whereKeyNot($except))
            ->where(fn ($query) => $query->whereNotNull('email')->orWhereNotNull('whatsapp'))->cursor();
        foreach ($candidates as $lead) {
            if (($whatsapp && WhatsApp::normalize($lead->whatsapp) === $whatsapp)
                || ($email !== '' && strtolower($lead->email ?? '') === $email)) {
                throw ValidationException::withMessages(['lead_id' => 'Identitas sudah ada pada periode ini. Gunakan lead dari Pipeline.']);
            }
        }
    }
}
