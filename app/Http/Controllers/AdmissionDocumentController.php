<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Services\AdmissionApplicantWorkflow;
use App\Services\MarketingWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class AdmissionDocumentController extends Controller
{
    public function store(Request $request, Application $applicant, MarketingWorkspace $audit)
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(config('admission-applicants.document_kinds')))],
            'document' => 'required|file|mimes:pdf,png,jpg,jpeg|max:5120',
        ]);
        $path = $request->file('document')->store('admission-documents', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['document' => 'Dokumen tidak dapat disimpan.']);
        }

        try {
            DB::transaction(function () use ($request, $applicant, $audit, $data, $path): void {
                $record = Application::query()->lockForUpdate()->findOrFail($applicant->id);
                $this->ensureReviewable($record);
                $document = $record->documents()->create(['kind' => $data['kind'], 'private_path' => $path, 'status' => 'pending']);
                $audit->log($record, $request->user(), 'application.document_uploaded', ['document_id' => $document->id, 'kind' => $document->kind]);
            }, 3);
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }

        return back()->with('status', 'Dokumen privat diunggah.');
    }

    public function download(Application $applicant, int $document)
    {
        $record = $applicant->documents()->findOrFail($document);
        abort_unless(str_starts_with($record->private_path, 'admission-documents/')
            && Storage::disk('local')->exists($record->private_path), 404);

        return Storage::disk('local')->download($record->private_path, basename($record->private_path), [
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function verify(Request $request, Application $applicant, int $document, MarketingWorkspace $audit)
    {
        $data = $request->validate([
            'status' => 'required|in:verified,rejected', 'notes' => 'nullable|required_if:status,rejected|string|max:2000',
        ]);
        DB::transaction(function () use ($request, $applicant, $document, $data, $audit): void {
            $record = Application::query()->lockForUpdate()->findOrFail($applicant->id);
            $this->ensureReviewable($record);
            $file = $record->documents()->lockForUpdate()->findOrFail($document);
            if ($file->status !== $data['status'] || $file->notes !== ($data['notes'] ?? null)) {
                $previous = $file->status;
                $file->update($data + ['notes' => null, 'verified_by' => $request->user()->id, 'verified_at' => now()]);
                $audit->log($record, $request->user(), 'application.document_reviewed', [
                    'document_id' => $file->id, 'from' => $previous, 'to' => $file->status,
                ]);
            }
        }, 3);

        return back()->with('status', 'Verifikasi dokumen disimpan.');
    }

    private function ensureReviewable(Application $applicant): void
    {
        abort_if($applicant->archived_at
            || ! in_array($applicant->status, array_diff(AdmissionApplicantWorkflow::VERIFICATION_STATES, ['verified']), true), 409);
    }
}
