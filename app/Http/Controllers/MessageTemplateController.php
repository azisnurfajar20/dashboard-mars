<?php

namespace App\Http\Controllers;

use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\MessageTemplate;
use App\Models\Role;
use App\Policies\MarsAccess;
use App\Services\MarsSettings;
use App\Support\MessageText;
use App\Support\WhatsApp;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MessageTemplateController extends Controller
{
    public function __construct(private readonly MarsAccess $access) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:160'],
            'category' => ['nullable', Rule::in(array_keys(MessageTemplate::CATEGORIES))],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'favorite' => ['nullable', 'boolean'],
        ]);
        $context = $this->context($request);
        $canManage = $this->canManage($request);
        $favorite = fn (Builder $users) => $users->whereKey($request->user()->id);
        $query = MessageTemplate::query()->withExists(['favoritedBy as is_favorite' => $favorite]);
        if (! $canManage || $context['lead'] !== null) {
            $query->where('is_active', true);
        } elseif (isset($filters['status'])) {
            $query->where('is_active', $filters['status'] === 'active');
        }
        if (filled($filters['q'] ?? null)) {
            $term = '%'.$filters['q'].'%';
            $query->where(fn (Builder $search) => $search->whereLike('title', $term)->orWhereLike('body', $term));
        }
        if (isset($filters['category'])) {
            $query->where('category', $filters['category']);
        }
        if ($filters['favorite'] ?? false) {
            $query->whereHas('favoritedBy', $favorite);
        }

        return view('marketing.templates.index', [
            'templates' => $query->orderByDesc('is_favorite')->orderBy('title')->orderBy('id')->paginate(20)->withQueryString(),
            'filters' => $filters, 'canManage' => $canManage,
        ] + $context);
    }

    public function create(Request $request): View
    {
        abort_unless($this->canManage($request), 403);

        return view('marketing.templates.form', ['template' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canManage($request), 403);
        $template = MessageTemplate::create($this->templateData($request));

        return to_route('marketing.templates.preview', $template)->with('status', 'Template dibuat.');
    }

    public function edit(Request $request, MessageTemplate $template): View
    {
        abort_unless($this->canManage($request), 403);

        return view('marketing.templates.form', ['template' => $template]);
    }

    public function update(Request $request, MessageTemplate $template): RedirectResponse
    {
        abort_unless($this->canManage($request), 403);
        $template->update($this->templateData($request, $template));

        return to_route('marketing.templates.preview', $template)->with('status', 'Template diperbarui.');
    }

    public function destroy(Request $request, MessageTemplate $template): RedirectResponse
    {
        abort_unless($this->canManage($request), 403);
        $template->update(['is_active' => false]);

        return to_route('marketing.templates.index')->with('status', 'Template dinonaktifkan dan riwayatnya disimpan.');
    }

    public function duplicate(Request $request, MessageTemplate $template): RedirectResponse
    {
        abort_unless($this->canManage($request), 403);
        $copy = $template->replicate();
        $copy->fill([
            'title' => Str::limit($template->title, 147, '').' (salinan)',
            'code' => 'COPY-'.Str::ulid(), 'is_active' => false,
        ]);
        $copy->save();

        return to_route('marketing.templates.edit', $copy)->with('status', 'Salinan dibuat sebagai template nonaktif.');
    }

    public function favorite(Request $request, MessageTemplate $template): RedirectResponse
    {
        $this->requireVisible($request, $template);
        $data = $request->validate(['favorite' => ['required', 'boolean']]);
        $keys = ['message_template_id' => $template->id, 'user_id' => $request->user()->id];
        if ($data['favorite']) {
            DB::table('message_template_favorites')->insertOrIgnore($keys);
        } else {
            DB::table('message_template_favorites')->where($keys)->delete();
        }

        return back()->with('status', $data['favorite'] ? 'Template disimpan sebagai favorit.' : 'Template dihapus dari favorit.');
    }

    public function preview(Request $request, MessageTemplate $template): View
    {
        $this->requireVisible($request, $template);
        $context = $this->context($request);
        $canManage = $this->canManage($request);
        $usage = DB::table('audit_logs')->where('subject_type', MessageTemplate::class)->where('subject_id', (string) $template->id)
            ->whereIn('action', ['message_template_copied', 'message_template_whatsapp_opened'])
            ->when(! $canManage, fn ($query) => $query->where('actor_id', $request->user()->id))
            ->latest('occurred_at')->orderByDesc('id')->limit(20)->get(['action', 'occurred_at']);
        $rendered = $this->render($request, $template, $context);

        return view('marketing.templates.preview', [
            'template' => $template, 'usage' => $usage, 'canManage' => $canManage,
            'leads' => $this->access->leads($request->user())->orderBy('full_name')->pluck('full_name', 'id'),
        ] + $context + $rendered);
    }

    public function useMessage(Request $request, MessageTemplate $template): RedirectResponse|Response
    {
        abort_unless($template->is_active, 404);
        $data = $request->validate(['action' => ['required', Rule::in(['copy', 'whatsapp'])]]);
        $context = $this->context($request);
        $rendered = $this->render($request, $template, $context);
        abort_if($rendered['missing'] !== [], 422, 'Lengkapi variabel sebelum menggunakan pesan.');
        abort_if($context['lead']?->do_not_contact_at !== null, 409, 'Kontak untuk lead ini telah dinonaktifkan.');
        $isWhatsApp = $data['action'] === 'whatsapp';
        abort_if($isWhatsApp && ! $rendered['whatsAppUrl'], 422, 'Nomor WhatsApp yang valid diperlukan.');
        $time = now();
        DB::table('audit_logs')->insert([
            'actor_id' => $request->user()->id,
            'action' => $isWhatsApp ? 'message_template_whatsapp_opened' : 'message_template_copied',
            'subject_type' => MessageTemplate::class, 'subject_id' => (string) $template->id,
            'metadata' => json_encode(['lead_id' => $context['lead']?->id, 'follow_up_id' => $context['followup']?->id]),
            'occurred_at' => $time, 'created_at' => $time, 'updated_at' => $time,
        ]);

        return $isWhatsApp ? redirect()->away($rendered['whatsAppUrl']) : response()->noContent();
    }

    private function canManage(Request $request): bool
    {
        return $request->user()->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER);
    }

    private function requireVisible(Request $request, MessageTemplate $template): void
    {
        abort_unless($template->is_active || $this->canManage($request), 404);
    }

    private function templateData(Request $request, ?MessageTemplate $template = null): array
    {
        $code = Rule::unique('message_templates', 'code');
        if ($template) {
            $code->ignore($template);
        }
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'code' => ['required', 'alpha_dash:ascii', 'max:60', $code],
            'category' => ['required', Rule::in(array_keys(MessageTemplate::CATEGORIES))],
            'body' => ['required', 'string', 'max:8000'],
            'is_active' => ['required', 'boolean'],
        ]);
        preg_match_all(MessageText::TOKEN, $data['body'], $matches);
        $used = array_values(array_unique(array_map(trim(...), $matches[1])));
        $unsupported = array_diff($used, array_keys(MessageTemplate::VARIABLES));
        if ($unsupported !== []) {
            throw ValidationException::withMessages(['body' => 'Variabel tidak dikenal: '.implode(', ', $unsupported).'.']);
        }

        return $data + ['allowed_variables' => $used];
    }

    private function context(Request $request): array
    {
        $data = $request->validate([
            'lead_id' => ['nullable', 'integer', 'min:1'],
            'follow_up_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $scope = $this->access->leads($request->user());
        $followup = isset($data['follow_up_id'])
            ? FollowUp::query()->whereIn('lead_id', (clone $scope)->select('leads.id'))->findOrFail($data['follow_up_id'])
            : null;
        $leadId = $data['lead_id'] ?? $followup?->lead_id;
        abort_if($followup && (int) $leadId !== (int) $followup->lead_id, 404);
        $lead = $leadId ? $scope->with(['school', 'program', 'assignedUser:id,name'])->findOrFail($leadId) : null;

        return [
            'lead' => $lead, 'followup' => $followup,
            'contextQuery' => array_filter(['lead_id' => $lead?->id, 'follow_up_id' => $followup?->id]),
        ];
    }

    private function render(Request $request, MessageTemplate $template, array $context): array
    {
        $data = $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d'], 'jam' => ['nullable', 'date_format:H:i'],
            'link_pendaftaran' => ['nullable', 'url:http,https', 'max:512'],
            'link_grup' => ['nullable', 'url:http,https', 'max:512'],
            'nama_lembaga' => ['nullable', 'string', 'max:160'],
        ]);
        /** @var ?Lead $lead */
        $lead = $context['lead'];
        $date = $context['followup']?->due_at?->setTimezone('Asia/Jakarta');
        $values = [
            'nama' => $lead?->full_name, 'asal_sekolah' => $lead?->school?->name,
            'nama_marketing' => $lead?->assignedUser?->name ?? $request->user()->name,
            'program' => $lead?->program?->name,
            'tanggal' => $data['tanggal'] ?? $date?->format('Y-m-d'),
            'jam' => $data['jam'] ?? $date?->format('H:i'),
            'link_pendaftaran' => $data['link_pendaftaran'] ?? (app(MarsSettings::class)->get('marketing.registration_url') ?: config('mars-engagement.registration_url')),
            'link_grup' => $data['link_grup'] ?? (app(MarsSettings::class)->get('marketing.group_url') ?: config('mars-engagement.group_url')),
            'nama_lembaga' => $data['nama_lembaga'] ?? (app(MarsSettings::class)->get('general.organization_name') ?: config('mars-engagement.institution_name')),
        ];
        $rendered = MessageText::render($template, $values);
        $message = $rendered['message'];
        $whatsAppUrl = $lead?->do_not_contact_at === null ? WhatsApp::url($lead?->whatsapp, $message) : null;

        return $rendered + [
            'values' => $values, 'overrides' => array_filter($data), 'whatsAppUrl' => $whatsAppUrl,
        ];
    }
}
