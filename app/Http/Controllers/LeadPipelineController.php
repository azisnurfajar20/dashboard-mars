<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangeLeadStageRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\LeadCsv;
use App\Services\LeadDirectory;
use App\Services\LeadWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadPipelineController extends Controller
{
    public function __construct(private LeadDirectory $directory, private LeadWorkflow $workflow) {}

    public function index(Request $request): View
    {
        $filters = $this->directory->filters($request);
        $options = $this->directory->options($request->user());
        $query = $this->directory->query($request->user(), $filters)->with('assignedUser:id,name')
            ->select(['id', 'full_name', 'status', 'priority', 'assigned_user_id', 'next_follow_up_at']);

        $columns = [];
        foreach ($options['stages'] as $stage => $label) {
            if (isset($filters['stage']) && $filters['stage'] !== $stage) {
                continue;
            }
            $columns[$stage] = [
                'label' => $label,
                'leads' => (clone $query)->whereIn('status', $this->directory->statusesFor($stage))
                    ->paginate(20, pageName: 'page_'.$stage)->appends($filters),
            ];
        }

        if (! isset($filters['stage'])) {
            $knownStatuses = [...array_keys($options['stages']), ...array_keys(config('lead-pipeline.legacy_stages'))];
            $unmapped = (clone $query)->whereNotIn('status', $knownStatuses)->paginate(20, pageName: 'page_unmapped')->appends($filters);
            if ($unmapped->total() > 0) {
                $columns['_unmapped'] = ['label' => 'Tahap belum dipetakan', 'leads' => $unmapped];
            }
        }

        return view('marketing.pipeline.index', compact('columns', 'filters') + $options);
    }

    public function changeStage(ChangeLeadStageRequest $request, string $lead): RedirectResponse|JsonResponse
    {
        $updated = $this->workflow->changeStage(
            $request->user(), $lead, $request->validated('stage'),
            $request->validated('reason'), $request->boolean('registration_confirmed'),
        );

        if ($request->expectsJson()) {
            return response()->json(['stage' => $updated->pipelineStage()]);
        }

        return back()->with('status', 'Tahap pipeline diperbarui.');
    }

    public function assign(Request $request, string $lead): RedirectResponse
    {
        abort_unless($request->user()->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER), 403);
        $data = $request->validate(['assigned_user_id' => ['required', 'integer', 'exists:users,id']]);
        $this->workflow->assign($request->user(), $lead, User::query()->findOrFail($data['assigned_user_id']));

        return back()->with('status', 'PIC lead diperbarui.');
    }

    public function destroy(Request $request, string $lead): RedirectResponse
    {
        $this->workflow->archive($request->user(), $lead);

        return to_route('marketing.pipeline.index')->with('status', 'Lead berhasil diarsipkan.');
    }

    public function showImport(): View
    {
        return view('marketing.pipeline.import');
    }

    public function import(Request $request, LeadCsv $csv): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'extensions:csv', 'mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel', 'max:2048']]);
        $count = $csv->import($request->user(), $request->file('file'));

        return to_route('leads.index')->with('status', $count.' lead berhasil diimpor.');
    }

    public function export(Request $request, LeadCsv $csv): StreamedResponse
    {
        return $csv->download($this->directory->query($request->user(), $this->directory->filters($request)));
    }

    public function downloadTemplate(LeadCsv $csv): StreamedResponse
    {
        return $csv->download();
    }
}
