<?php

namespace App\Http\Controllers;

use App\Models\AdmissionInterview;
use App\Models\SelectionDecision;
use App\Models\User;
use App\Services\AdmissionAssessment;
use App\Services\AdmissionSpreadsheetExport;
use App\Services\MarketingWorkspace;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SelectionDecisionController extends Controller
{
    public function __construct(private AdmissionAssessment $assessment, private MarketingWorkspace $workspace) {}

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $applications = $this->candidates($filters, $request->user())->paginate(25)->withQueryString();
        $programs = DB::table('programs')->orderBy('name')->pluck('name', 'id');

        return view('admission.selection.index', compact('applications', 'filters', 'programs'));
    }

    public function show(Request $request, int $application)
    {
        $entry = $this->assessment->applications($request->user())->where('applications.id', $application)->firstOrFail();
        $interviews = AdmissionInterview::query()->where('application_id', $application)->latest('id')->get();
        $decisions = SelectionDecision::query()->where('application_id', $application)->latest('id')->get();
        $documents = DB::table('application_documents')->where('application_id', $application)->orderBy('kind')->get();
        $registration = DB::table('registrations')->where('application_id', $application)->first();
        $approved = $decisions->first(fn ($row) => $row->approved_at !== null || $row->workflow_state === null);

        return view('admission.selection.show', compact('entry', 'interviews', 'decisions', 'documents', 'registration', 'approved'));
    }

    public function draft(Request $request)
    {
        $fields = $request->validate([
            'application_ids' => 'required|array|min:1|max:100',
            'application_ids.*' => 'required|integer|distinct|exists:applications,id',
            'outcome' => ['required', Rule::in(array_keys(SelectionDecision::OUTCOMES))],
            'conditions' => 'required_if:outcome,conditionally_accepted|nullable|string|max:10000',
            'notes' => 'nullable|string|max:10000',
        ]);

        DB::transaction(function () use ($request, $fields): void {
            $applications = DB::table('applications')->whereIn('id', $fields['application_ids'])
                ->whereIn('applications.id', $this->assessment->applications($request->user())->select('applications.id'))
                ->orderBy('id')->lockForUpdate()->get();
            abort_unless($applications->count() === count($fields['application_ids']), 404);
            foreach ($applications as $app) {
                $this->requireCandidate($app);
                $decision = SelectionDecision::query()->create([
                    'application_id' => $app->id, 'outcome' => $fields['outcome'], 'workflow_state' => 'draft',
                    'conditions' => $fields['outcome'] === 'conditionally_accepted' ? $fields['conditions'] : null,
                    'notes' => $fields['notes'] ?? null, 'decided_by' => $request->user()->id, 'decided_at' => now(),
                ]);
                $this->workspace->log($decision, $request->user(), 'selection.drafted', ['outcome' => $decision->outcome]);
            }
        }, 3);

        return back()->with('status', 'Draft keputusan tersimpan. Persetujuan diperlukan.');
    }

    public function approve(Request $request)
    {
        $ids = $request->validate([
            'decision_ids' => 'required|array|min:1|max:100', 'decision_ids.*' => 'required|integer|distinct|exists:selection_results,id',
        ])['decision_ids'];

        DB::transaction(function () use ($request, $ids): void {
            $applicationIds = SelectionDecision::query()->whereIn('id', $ids)->pluck('application_id');
            if ($applicationIds->unique()->count() !== count($ids)) {
                throw ValidationException::withMessages(['decision_ids' => 'Pilih satu keputusan per pendaftar.']);
            }
            $visibleIds = $this->assessment->applications($request->user())->whereIn('applications.id', $applicationIds)->pluck('applications.id');
            abort_unless($visibleIds->unique()->count() === count($ids), 404);
            $apps = DB::table('applications')->whereIn('id', $visibleIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $drafts = SelectionDecision::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            foreach ($drafts as $draft) {
                $this->requireCandidate($apps[$draft->application_id]);
                if ($draft->workflow_state !== 'draft' || $draft->outcome === 'pending'
                    || SelectionDecision::query()->where('application_id', $draft->application_id)->where('id', '>', $draft->id)->exists()) {
                    throw ValidationException::withMessages(['decision_ids' => 'Hanya draft terbaru yang memiliki hasil dapat disetujui.']);
                }
                $draft->update([
                    'workflow_state' => 'approved', 'approved_at' => now(), 'approved_by' => $request->user()->id,
                ]);
                $status = match ($draft->outcome) {
                    'accepted', 'conditionally_accepted' => 'accepted', 'rejected' => 'rejected', default => 'selection_process',
                };
                $this->assessment->transition($apps[$draft->application_id], $request->user(), $status);
                $this->workspace->log($draft, $request->user(), 'selection.approved', ['outcome' => $draft->outcome]);
            }
        }, 3);

        return back()->with('status', 'Keputusan disetujui. Pengumuman dapat dipublikasikan secara terpisah.');
    }

    public function verifyConditions(Request $request, SelectionDecision $decision)
    {
        $this->assertDecisionAccess($request, $decision);
        $note = $request->validate(['verification_note' => 'required|string|max:8000'])['verification_note'];
        $this->withApprovedDecision($decision, function (SelectionDecision $current) use ($request, $note): void {
            abort_unless($current->outcome === 'conditionally_accepted' && filled($current->conditions)
                && $current->conditions_verified_at === null, 409);
            $current->update(['conditions_verified_at' => now()]);
            $this->workspace->log($current, $request->user(), 'selection.conditions_verified', ['note' => $note]);
        });

        return back()->with('status', 'Persyaratan tambahan terverifikasi.');
    }

    public function publish(Request $request, SelectionDecision $decision)
    {
        $this->assertDecisionAccess($request, $decision);
        $fields = $request->validate(['confirm_publish' => 'accepted', 'announcement_number' => 'nullable|string|max:100']);
        $this->withApprovedDecision($decision, function (SelectionDecision $current) use ($request, $fields): void {
            abort_if($current->published_at !== null, 409);
            $current->update(['published_at' => now(), 'announcement_number' => $fields['announcement_number'] ?? null]);
            $this->workspace->log($current, $request->user(), 'selection.published', ['outcome' => $current->outcome]);
        });

        return back()->with('status', 'Pengumuman dipublikasikan.');
    }

    public function announcement(Request $request)
    {
        $filters = $request->validate([
            'application_id' => 'nullable|integer|exists:applications,id', 'format' => 'nullable|in:pdf,xlsx',
        ]);
        $id = $filters['application_id'] ?? null;
        $query = $this->candidates([], $request->user(), published: true)->when($id, fn ($rows) => $rows->where('applications.id', $id));
        if (! $id) {
            $query->whereIn('decision.outcome', ['accepted', 'conditionally_accepted']);
        }

        $data = ['applications' => $query->get(), 'individual' => $id !== null];
        if (($filters['format'] ?? null) === 'xlsx') {
            return app(AdmissionSpreadsheetExport::class)->download('pengumuman-seleksi.xlsx',
                ['Nomor pendaftaran', 'Program', 'Hasil', 'Tanggal pengumuman', 'Nomor surat'],
                $data['applications']->map(fn ($entry) => [$entry->registration_number, $entry->program_name,
                    SelectionDecision::OUTCOMES[$entry->outcome] ?? $entry->outcome, $entry->published_at, $entry->announcement_number]));
        }
        if (($filters['format'] ?? null) === 'pdf') {
            abort_if($data['applications']->isEmpty(), 404, 'Belum ada pengumuman yang dipublikasikan.');
            $options = new Options(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
            $pdf = new Dompdf($options);
            $pdf->loadHtml(view('admission.selection.announcement-pdf', $data)->render(), 'UTF-8');
            $pdf->setPaper('A4');
            $pdf->render();

            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="pengumuman-seleksi.pdf"',
            ]);
        }

        return view('admission.selection.announcement', $data);
    }

    public function export(Request $request)
    {
        $rows = $this->candidates($this->filters($request), $request->user())->cursor()->map(fn ($row) => [
            $row->registration_number, $row->full_name, $row->program_name, $row->score,
            $row->outcome ?? 'pending', $row->decision_state, $row->approved_at, $row->published_at,
        ]);

        $headers = ['Nomor pendaftaran', 'Nama', 'Program', 'Nilai interview', 'Hasil', 'Tahap keputusan', 'Disetujui', 'Dipublikasikan'];
        if ($request->input('format') === 'xlsx') {
            return app(AdmissionSpreadsheetExport::class)->download('hasil-seleksi.xlsx', $headers, $rows);
        }

        return $this->assessment->csv('hasil-seleksi.csv', $headers, $rows);
    }

    private function withApprovedDecision(SelectionDecision $decision, callable $action): void
    {
        DB::transaction(function () use ($decision, $action): void {
            DB::table('applications')->where('id', $decision->application_id)->lockForUpdate()->first();
            $latest = SelectionDecision::query()->where('application_id', $decision->application_id)
                ->whereNotNull('approved_at')->latest('id')->lockForUpdate()->first();
            abort_unless($latest && $latest->id === $decision->id, 409);
            $action($latest);
        }, 3);
    }

    private function requireCandidate(object $app): void
    {
        if ($app->archived_at || ! in_array($app->status, ['verified', 'interview_scheduled', 'selection_process', 'accepted', 'rejected'], true)
            || DB::table('registrations')->where('application_id', $app->id)->exists()
            || ! AdmissionInterview::query()->where('application_id', $app->id)->where('status', 'completed')->exists()) {
            throw ValidationException::withMessages(['application_ids' => 'Pendaftar harus memiliki interview selesai dan belum masuk registrasi.']);
        }
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'q' => 'nullable|string|max:160', 'program' => 'nullable|integer|exists:programs,id',
            'outcome' => ['nullable', Rule::in(array_keys(SelectionDecision::OUTCOMES))],
        ]);
    }

    private function assertDecisionAccess(Request $request, SelectionDecision $decision): void
    {
        abort_unless($this->assessment->applications($request->user())
            ->where('applications.id', $decision->application_id)->exists(), 404);
    }

    private function candidates(array $filters, User $actor, bool $published = false): Builder
    {
        $latest = DB::table('selection_results')->select('application_id')->selectRaw('MAX(id) as result_id')->groupBy('application_id');
        if ($published) {
            $latest->whereNotNull('approved_at');
        }
        $score = DB::table('interviews')->select('score')->whereColumn('application_id', 'applications.id')
            ->where('status', 'completed')->latest('id')->limit(1);

        $rows = $this->assessment->applications($actor)
            ->leftJoinSub($latest, 'latest_decision', 'latest_decision.application_id', '=', 'applications.id')
            ->leftJoin('selection_results as decision', 'decision.id', '=', 'latest_decision.result_id')
            ->addSelect('decision.id as decision_id', 'decision.outcome', 'decision.workflow_state as decision_state',
                'decision.approved_at', 'decision.published_at', 'decision.announcement_number')
            ->selectSub($score, 'score')
            ->where(fn ($query) => $query->whereIn('applications.status', ['selection_process', 'accepted', 'rejected', 'registered'])
                ->orWhere(fn ($legacy) => $legacy->whereIn('applications.status', ['verified', 'interview_scheduled'])
                    ->whereExists(fn ($interviews) => $interviews->selectRaw('1')->from('interviews')
                        ->whereColumn('application_id', 'applications.id')->where('status', 'completed')))
                ->orWhereNotNull('decision.id'))
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->where(fn ($match) => $match
                ->whereLike('leads.full_name', '%'.$search.'%')->orWhereLike('applications.registration_number', '%'.$search.'%')))
            ->when($filters['program'] ?? null, fn ($query, $program) => $query->where('applications.program_id', $program));
        if (isset($filters['outcome'])) {
            $rows->where(fn ($query) => $query->where('decision.outcome', $filters['outcome'])
                ->when($filters['outcome'] === 'pending', fn ($query) => $query->orWhereNull('decision.outcome')));
        }
        if ($published) {
            $rows->whereNotNull('decision.published_at');
        }

        return $rows->orderBy('leads.full_name')->orderBy('applications.id');
    }
}
