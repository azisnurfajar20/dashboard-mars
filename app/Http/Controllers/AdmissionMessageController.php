<?php

namespace App\Http\Controllers;

use App\Models\AdmissionInterview;
use App\Models\MessageTemplate;
use App\Models\SelectionDecision;
use App\Services\AdmissionAssessment;
use App\Services\MarketingWorkspace;
use App\Services\MarsSettings;
use App\Support\MessageText;
use App\Support\WhatsApp;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdmissionMessageController extends Controller
{
    public function __construct(private AdmissionAssessment $assessment, private MarketingWorkspace $workspace) {}

    public function interview(Request $request, AdmissionInterview $interview)
    {
        abort_unless(in_array($interview->status, ['scheduled', 'rescheduled'], true) && $interview->starts_at, 404);

        return $this->handle($request, $interview->application_id, 'event_invitation', $interview->starts_at,
            route('admission.interviews.message', $interview), route('admission.interviews.show', $interview));
    }

    public function selection(Request $request, SelectionDecision $decision)
    {
        $current = SelectionDecision::query()->where('application_id', $decision->application_id)
            ->whereNotNull('approved_at')->latest('id')->first();
        abort_unless($current?->id === $decision->id && $decision->published_at, 404);

        return $this->handle($request, $decision->application_id, 'selection_announcement', $decision->published_at,
            route('admission.selection.message', $decision), route('admission.selection.show', $decision->application_id));
    }

    private function handle(Request $request, int $id, string $category, CarbonImmutable $time, string $actionUrl, string $backUrl)
    {
        $application = $this->assessment->applications($request->user())->where('applications.id', $id)->firstOrFail();
        abort_if($application->do_not_contact_at !== null, 409, 'Kontak pendaftar ini dinonaktifkan.');
        $filters = $request->validate([
            'template' => 'nullable|integer|min:1',
            'action' => $request->isMethod('post') ? 'required|in:copy,whatsapp' : 'prohibited',
        ]);
        $query = MessageTemplate::query()->where('category', $category)->where('is_active', true);
        $templates = (clone $query)->orderBy('title')->pluck('title', 'id');
        $template = isset($filters['template']) ? $query->findOrFail($filters['template']) : null;
        $rendered = null;

        if ($template) {
            $local = $time->setTimezone(MarketingWorkspace::TIMEZONE);
            $marketing = DB::table('leads')->leftJoin('users', 'users.id', '=', 'leads.assigned_user_id')
                ->where('leads.id', $application->lead_id)->value('users.name');
            $rendered = MessageText::render($template, [
                'nama' => $application->full_name, 'asal_sekolah' => $application->school_name,
                'nama_marketing' => $marketing ?? $request->user()->name, 'program' => $application->program_name,
                'tanggal' => $local->format('Y-m-d'), 'jam' => $local->format('H:i'),
                'link_pendaftaran' => app(MarsSettings::class)->get('marketing.registration_url') ?: config('mars-engagement.registration_url'),
                'link_grup' => app(MarsSettings::class)->get('marketing.group_url') ?: config('mars-engagement.group_url'),
                'nama_lembaga' => app(MarsSettings::class)->get('general.organization_name') ?: config('mars-engagement.institution_name'),
            ]);
        }

        if ($request->isMethod('post')) {
            abort_unless($template && $rendered['missing'] === [], 422, 'Lengkapi variabel pesan sebelum menggunakan template.');
            $whatsApp = $filters['action'] === 'whatsapp' ? WhatsApp::url($application->whatsapp, $rendered['message']) : null;
            abort_if($filters['action'] === 'whatsapp' && ! $whatsApp, 422, 'Nomor WhatsApp belum valid.');
            $this->workspace->log($template, $request->user(), $whatsApp ? 'message_template_whatsapp_opened' : 'message_template_copied', [
                'application_id' => $id, 'lead_id' => $application->lead_id, 'context' => $category,
            ]);

            return $whatsApp ? redirect()->away($whatsApp) : response()->noContent();
        }

        return view('admission.assessment.message', compact('application', 'templates', 'template', 'rendered', 'actionUrl', 'backUrl'));
    }
}
