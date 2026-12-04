<?php

namespace App\Services;

use App\Models\Application;
use App\Models\User;
use App\Policies\MarsAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdmissionAssessment
{
    public function applications(?User $actor = null): Builder
    {
        $query = DB::table('applications')
            ->join('leads', 'leads.id', '=', 'applications.lead_id')
            ->join('programs', 'programs.id', '=', 'applications.program_id')
            ->whereNull('applications.archived_at')
            ->leftJoin('schools', 'schools.id', '=', 'leads.school_id')
            ->select('applications.*', 'leads.full_name', 'leads.whatsapp', 'leads.do_not_contact_at',
                'programs.name as program_name', 'programs.code as program_code', 'schools.name as school_name');

        if ($actor !== null) {
            $query->whereIn('applications.id', app(MarsAccess::class)->applications($actor)->select('applications.id'));
        }

        return $query;
    }

    public function interviewers()
    {
        return User::query()->whereHas('roles', fn ($roles) => $roles->whereIn('code', ['admission_staff', 'super_admin']));
    }

    public function transition(object $application, User $actor, string $status): void
    {
        if ($application->status === $status) {
            return;
        }

        $record = Application::query()->findOrFail($application->id);
        $record->forceFill(['status' => $status])->save();
        app(MarketingWorkspace::class)->log($record, $actor, 'application.status_changed', [
            'from' => $application->status, 'to' => $status,
        ]);
    }

    public function csv(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $headers, escape: '');
            foreach ($rows as $row) {
                $safe = array_map(function ($value): string {
                    $cell = (string) $value;

                    return preg_match('/^[\t\r\n]|^\s*[=+\-@]/u', $cell) === 1 ? "'".$cell : $cell;
                }, $row);
                fputcsv($stream, $safe, escape: '');
            }
            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
