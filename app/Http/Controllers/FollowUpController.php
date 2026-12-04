<?php

namespace App\Http\Controllers;

use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Policies\MarsAccess;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FollowUpController extends Controller
{
    private const CATEGORIES = [
        'overdue' => 'Terlambat', 'today' => 'Hari ini', 'upcoming' => 'Mendatang',
        'completed' => 'Selesai', 'cancelled' => 'Dibatalkan',
    ];

    public function __construct(private readonly MarsAccess $access) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'category' => ['nullable', Rule::in(array_keys(self::CATEGORIES))],
            'channel' => ['nullable', Rule::in(array_keys(FollowUp::CHANNELS))],
            'priority' => ['nullable', Rule::in(array_keys(FollowUp::PRIORITIES))],
            'q' => ['nullable', 'string', 'max:160'],
        ]);
        $query = $this->visible($request)->with(['lead:id,full_name,whatsapp,do_not_contact_at']);
        if (filled($filters['q'] ?? null)) {
            $query->whereHas('lead', fn (Builder $lead) => $lead->whereLike('full_name', '%'.$filters['q'].'%'));
        }
        foreach (['channel', 'priority'] as $field) {
            if (filled($filters[$field] ?? null)) {
                $query->where($field, $filters[$field]);
            }
        }

        $counts = [];
        foreach (self::CATEGORIES as $category => $label) {
            $counts[$category] = $this->category(clone $query, $category)->count();
        }
        if (filled($filters['category'] ?? null)) {
            $this->category($query, $filters['category']);
        }

        $followups = $query
            ->orderByRaw("case when status = 'scheduled' then 0 else 1 end")
            ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")
            ->orderBy('due_at')->orderBy('id')->paginate(20)->withQueryString();

        return view('marketing.followups.index', [
            'followups' => $followups, 'filters' => $filters, 'counts' => $counts, 'categories' => self::CATEGORIES,
        ]);
    }

    public function create(Request $request): View
    {
        $input = $request->validate(['lead_id' => ['nullable', 'integer', 'min:1']]);
        $leads = $this->access->leads($request->user());
        $lead = isset($input['lead_id']) ? (clone $leads)->findOrFail($input['lead_id']) : null;

        return view('marketing.followups.form', [
            'followup' => null, 'lead' => $lead,
            'leads' => $leads->whereNull('do_not_contact_at')->orderBy('full_name')->pluck('full_name', 'id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->scheduleData($request, create: true);

        $followup = DB::transaction(function () use ($request, $data): FollowUp {
            $lead = $this->access->leads($request->user())->lockForUpdate()->findOrFail($data['lead_id']);
            $this->requireContact($lead);
            $followup = FollowUp::create($data + ['assigned_user_id' => $lead->assigned_user_id ?? $request->user()->id]);
            $this->record($request, $followup, 'follow_up_scheduled', 'Tindak lanjut dijadwalkan.');
            $this->refreshNextFollowup($lead);

            return $followup;
        }, 3);

        return to_route('marketing.followups.edit', $followup)->with('status', 'Tindak lanjut dijadwalkan.');
    }

    public function edit(Request $request, string $followup): View
    {
        $item = $this->visible($request)->with('lead')->findOrFail($followup);
        $history = LeadActivity::query()->where('lead_id', $item->lead_id)
            ->whereIn('type', ['follow_up_completed', 'follow_up_cancelled', 'follow_up_scheduled', 'follow_up_rescheduled'])
            ->latest('occurred_at')->orderByDesc('id')->limit(15)->get();

        return view('marketing.followups.form', ['followup' => $item, 'lead' => $item->lead, 'history' => $history]);
    }

    public function update(Request $request, string $followup): RedirectResponse
    {
        $data = $this->scheduleData($request);
        $this->withLockedSchedule($request, $followup, function (FollowUp $item, Lead $lead) use ($request, $data): void {
            $this->requireContact($lead);
            $item->fill($data);
            if ($item->isDirty()) {
                $rescheduled = $item->isDirty('due_at');
                $item->save();
                if ($rescheduled) {
                    $this->record($request, $item, 'follow_up_rescheduled', 'Jadwal tindak lanjut diubah.');
                }
                $this->refreshNextFollowup($lead);
            }
        });

        return back()->with('status', 'Tindak lanjut diperbarui.');
    }

    public function complete(Request $request, string $followup): RedirectResponse
    {
        $data = $request->validate([
            'result' => ['required', Rule::in(array_keys(FollowUp::RESULTS))],
            'communication_notes' => ['nullable', 'string', 'max:5000'],
            'next_due_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);

        $next = $this->withLockedSchedule($request, $followup, function (FollowUp $item, Lead $lead) use ($request, $data): ?FollowUp {
            $this->requireContact($lead);
            $item->update([
                'status' => 'completed', 'completed_at' => now(), 'result' => $data['result'],
            ]);
            $lead->last_contact_at = now();
            $notes = FollowUp::RESULTS[$data['result']];
            if (filled($data['communication_notes'] ?? null)) {
                $notes .= "\n".$data['communication_notes'];
            }
            $this->record($request, $item, 'follow_up_completed', $notes);

            $next = null;
            if (filled($data['next_due_at'] ?? null)) {
                $next = FollowUp::create([
                    'lead_id' => $lead->id, 'assigned_user_id' => $lead->assigned_user_id ?? $request->user()->id,
                    'channel' => $item->channel, 'priority' => $item->priority,
                    'due_at' => $this->fromJakarta($data['next_due_at']),
                ]);
                $this->record($request, $next, 'follow_up_scheduled', 'Tindak lanjut berikutnya dijadwalkan.');
            }
            $this->refreshNextFollowup($lead);

            return $next;
        }, confirmedStatus: 'completed');

        return $next
            ? to_route('marketing.followups.edit', $next)->with('status', 'Tindak lanjut selesai dan jadwal berikutnya dibuat.')
            : back()->with('status', 'Tindak lanjut selesai.');
    }

    public function cancel(Request $request, string $followup): RedirectResponse
    {
        $this->withLockedSchedule($request, $followup, function (FollowUp $item, Lead $lead) use ($request): void {
            $item->update(['status' => 'cancelled']);
            $this->record($request, $item, 'follow_up_cancelled', 'Tindak lanjut dibatalkan.');
            $this->refreshNextFollowup($lead);
        }, confirmedStatus: 'cancelled');

        return back()->with('status', 'Tindak lanjut dibatalkan.');
    }

    private function visible(Request $request): Builder
    {
        return FollowUp::query()->whereIn('lead_id', $this->access->leads($request->user())->select('leads.id'));
    }

    private function category(Builder $query, string $category): Builder
    {
        $now = now();
        $tomorrow = $now->copy()->setTimezone('Asia/Jakarta')->addDay()->startOfDay()->setTimezone(config('app.timezone'));

        return match ($category) {
            'overdue' => $query->where('status', 'scheduled')->where('due_at', '<', $now),
            'today' => $query->where('status', 'scheduled')->where('due_at', '>=', $now)->where('due_at', '<', $tomorrow),
            'upcoming' => $query->where('status', 'scheduled')->where('due_at', '>=', $tomorrow),
            default => $query->where('status', $category),
        };
    }

    private function scheduleData(Request $request, bool $create = false): array
    {
        $rules = [
            'channel' => ['required', Rule::in(array_keys(FollowUp::CHANNELS))],
            'priority' => ['required', Rule::in(array_keys(FollowUp::PRIORITIES))],
            'due_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
        if ($create) {
            $rules['lead_id'] = ['required', 'integer', 'min:1'];
        }
        $data = $request->validate($rules);
        $data['due_at'] = $this->fromJakarta($data['due_at']);

        return $data;
    }

    private function fromJakarta(string $timestamp): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $timestamp, 'Asia/Jakarta')
            ->setTimezone(config('app.timezone'));
    }

    private function withLockedSchedule(Request $request, string $id, callable $change, ?string $confirmedStatus = null): mixed
    {
        return DB::transaction(function () use ($request, $id, $change, $confirmedStatus): mixed {
            $visible = $this->visible($request)->findOrFail($id);
            $lead = $this->access->leads($request->user())->lockForUpdate()->findOrFail($visible->lead_id);
            $item = FollowUp::query()->where('lead_id', $lead->id)->lockForUpdate()->findOrFail($id);
            if ($item->status === $confirmedStatus) {
                return null;
            }
            abort_unless($item->status === 'scheduled', 409, 'Tindak lanjut ini sudah ditutup.');

            return $change($item, $lead);
        }, 3);
    }

    private function requireContact(Lead $lead): void
    {
        abort_if($lead->do_not_contact_at !== null, 409, 'Kontak untuk lead ini telah dinonaktifkan.');
    }

    private function refreshNextFollowup(Lead $lead): void
    {
        $lead->next_follow_up_at = FollowUp::query()->where('lead_id', $lead->id)
            ->where('status', 'scheduled')->min('due_at');
        $lead->save();
    }

    private function record(Request $request, FollowUp $item, string $type, string $notes): void
    {
        $activity = new LeadActivity;
        $activity->lead_id = $item->lead_id;
        $activity->actor_id = $request->user()->id;
        $activity->type = $type;
        $activity->channel = $item->channel;
        $activity->notes = $notes;
        $activity->occurred_at = now();
        $activity->save();
    }
}
