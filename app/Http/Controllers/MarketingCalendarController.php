<?php

namespace App\Http\Controllers;

use App\Models\ContentPlan;
use App\Models\MarketingEvent;
use App\Policies\MarsAccess;
use App\Services\MarketingWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MarketingCalendarController extends Controller
{
    public function __construct(private MarketingWorkspace $workspace) {}

    public function index(Request $request, MarsAccess $access)
    {
        $filters = $request->validate([
            'view' => 'nullable|in:month,week,day,agenda', 'date' => 'nullable|date_format:Y-m-d',
            'source' => 'nullable|in:event,followup,content,interview', 'q' => 'nullable|string|max:160',
            'kind' => ['nullable', Rule::in(array_keys(config('mars_marketing.event_kinds')))],
            'pic' => $this->workspace->assignedRule($request->user()),
        ]);
        $mode = $filters['view'] ?? 'month';
        $today = CarbonImmutable::today(MarketingWorkspace::TIMEZONE);
        $date = isset($filters['date']) ? CarbonImmutable::parse($filters['date'], MarketingWorkspace::TIMEZONE) : $today;
        [$start, $end, $previous, $next] = match ($mode) {
            'day' => [$date, $date->addDay(), $date->subDay(), $date->addDay()],
            'week' => [$date->startOfWeek(), $date->startOfWeek()->addWeek(), $date->subWeek(), $date->addWeek()],
            'agenda' => [$date, $date->addDays(30), $date->subDays(30), $date->addDays(30)],
            default => [$date->startOfMonth()->startOfWeek(), $date->endOfMonth()->startOfWeek()->addWeek(),
                $date->subMonthNoOverflow(), $date->addMonthNoOverflow()],
        };
        $stamp = fn ($time) => $time->setTimezone(config('app.timezone'))->toDateTimeString();
        $search = filled($filters['q'] ?? null) ? '%'.$filters['q'].'%' : null;
        $source = $filters['source'] ?? null;
        $kind = $filters['kind'] ?? null;
        $pic = $filters['pic'] ?? null;
        $actor = $request->user();
        $items = collect();

        if (! $source || $source === 'event') {
            $events = $this->workspace->scoped(MarketingEvent::query(), $actor)
                ->where('starts_at', '<', $stamp($end))
                ->where(fn ($q) => $q->where('starts_at', '>=', $stamp($start))
                    ->orWhere('ends_at', '>', $stamp($start))->orWhere('recurs_until', '>=', $start->toDateString()))
                ->where(fn ($q) => $q->whereNull('lead_id')->orWhereIn('lead_id', $access->leads($actor)->select('leads.id')))
                ->when($kind, fn ($q) => $q->where('kind', $kind))
                ->when($pic, fn ($q) => $q->where('assigned_user_id', $pic))
                ->when($search, fn ($q) => $q->whereLike('title', $search))->get();

            foreach ($events as $event) {
                foreach ($this->occurrences($event, $start, $end) as $occurrence) {
                    $items->push([
                        'title' => $event->title, 'at' => $occurrence, 'status' => $event->status,
                        'url' => route('marketing.calendar.show', $event), 'color' => 'primary',
                        'kind' => config('mars_marketing.event_kinds.'.$event->kind, $event->kind),
                        'reminder' => $event->status === 'scheduled' && $event->reminder_minutes !== null
                            && $occurrence->subMinutes($event->reminder_minutes)->isPast() && $occurrence->isFuture(),
                    ]);
                }
            }
        }

        if ((! $source || $source === 'followup') && (! $kind || $kind === 'follow_up')) {
            $followups = DB::table('follow_ups')->join('leads', 'leads.id', '=', 'follow_ups.lead_id')
                ->whereIn('follow_ups.lead_id', $access->leads($actor)->select('leads.id'))
                ->when($pic, fn ($q) => $q->where('follow_ups.assigned_user_id', $pic))
                ->when($search, fn ($q) => $q->whereLike('leads.full_name', $search))
                ->where('follow_ups.due_at', '>=', $stamp($start))->where('follow_ups.due_at', '<', $stamp($end))
                ->get(['follow_ups.id', 'follow_ups.status', 'follow_ups.due_at', 'leads.full_name']);
            foreach ($followups as $followup) {
                $items->push([
                    'title' => $followup->full_name, 'at' => CarbonImmutable::parse($followup->due_at, config('app.timezone'))->setTimezone(MarketingWorkspace::TIMEZONE),
                    'url' => route('marketing.followups.edit', $followup->id), 'color' => 'success',
                    'kind' => 'Follow-up', 'status' => $followup->status, 'reminder' => false,
                ]);
            }
        }

        if ((! $source || $source === 'content') && (! $kind || $kind === 'content_distribution')) {
            $plans = $this->workspace->scoped(ContentPlan::query(), $actor)
                ->whereIn('status', ['scheduled', 'published'])
                ->where('scheduled_at', '>=', $stamp($start))->where('scheduled_at', '<', $stamp($end))
                ->when($pic, fn ($q) => $q->where('assigned_user_id', $pic))
                ->when($search, fn ($q) => $q->whereLike('title', $search))->get();
            foreach ($plans as $plan) {
                $items->push([
                    'title' => $plan->title, 'at' => $plan->scheduled_at->setTimezone(MarketingWorkspace::TIMEZONE),
                    'url' => route('marketing.content.show', $plan), 'color' => 'info',
                    'kind' => 'Distribusi Konten', 'status' => $plan->status, 'reminder' => false,
                ]);
            }
        }

        if ((! $source || $source === 'interview') && ! $kind && $actor->can('mars.admission')
            && \Illuminate\Support\Facades\Route::has('admission.interviews.show')) {
            $interviews = DB::table('interviews')->join('applications', 'applications.id', '=', 'interviews.application_id')
                ->join('leads', 'leads.id', '=', 'applications.lead_id')->whereNull('applications.archived_at')
                ->where('interviews.starts_at', '>=', $stamp($start))->where('interviews.starts_at', '<', $stamp($end))
                ->when($search, fn ($q) => $q->whereLike('leads.full_name', $search))
                ->when($pic, fn ($q) => $q->where('interviews.interviewer_id', $pic))
                ->get(['interviews.id', 'interviews.starts_at', 'interviews.status', 'leads.full_name']);

            foreach ($interviews as $interview) {
                $items->push([
                    'title' => $interview->full_name,
                    'at' => CarbonImmutable::parse($interview->starts_at, config('app.timezone'))->setTimezone(MarketingWorkspace::TIMEZONE),
                    'url' => route('admission.interviews.show', $interview->id), 'color' => 'secondary',
                    'kind' => 'Interview', 'status' => $interview->status, 'reminder' => false,
                ]);
            }
        }

        $days = [];
        for ($cursor = $start; $cursor->lt($end); $cursor = $cursor->addDay()) {
            $days[] = $cursor;
        }

        return view('marketing.calendar.index', [
            'items' => $items->sortBy('at')->groupBy(fn ($item) => $item['at']->toDateString()),
            'days' => $days, 'mode' => $mode, 'date' => $date, 'today' => $today,
            'previous' => $previous, 'next' => $next, 'filters' => $filters,
            'users' => $this->workspace->team($actor) ? $this->workspace->assignees()->orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }

    private function occurrences(MarketingEvent $event, CarbonImmutable $start, CarbonImmutable $end): iterable
    {
        $base = $event->starts_at->setTimezone(MarketingWorkspace::TIMEZONE);
        $duration = $event->ends_at ? max(0, $base->diffInSeconds($event->ends_at)) : 0;
        if (! $event->recurrence || ! $event->recurs_until) {
            if ($base->lt($end) && ($base->gte($start) || $base->addSeconds($duration)->gt($start))) {
                yield $base->lt($start) ? $start : $base;
            }

            return;
        }

        $until = CarbonImmutable::parse($event->recurs_until, MarketingWorkspace::TIMEZONE)->endOfDay();
        $delta = max(0, (int) $base->startOfDay()->diffInDays($start));
        $index = match ($event->recurrence) {
            'weekly' => intdiv($delta, 7), 'monthly' => max(0, (int) $base->diffInMonths($start) - 1),
            default => $delta,
        };

        for (;; $index++) {
            $at = match ($event->recurrence) {
                'weekly' => $base->addWeeks($index), 'monthly' => $base->addMonthsNoOverflow($index),
                default => $base->addDays($index),
            };
            if ($at->gte($end) || $at->gt($until)) {
                break;
            }
            if ($at->gte($start)) {
                yield $at;
            }
        }
    }

    public function create(Request $request)
    {
        return $this->form($request, new MarketingEvent(['status' => 'scheduled']));
    }

    public function show(Request $request, int $event, MarsAccess $access)
    {
        $record = $this->record($request, $event);
        $lead = $record->lead_id ? $access->leads($request->user())->findOrFail($record->lead_id) : null;

        return view('marketing.calendar.show', ['event' => $record, 'lead' => $lead]);
    }

    public function edit(Request $request, int $event)
    {
        return $this->form($request, $this->record($request, $event));
    }

    public function store(Request $request)
    {
        return $this->save($request);
    }

    public function update(Request $request, int $event)
    {
        return $this->save($request, $event);
    }

    public function destroy(Request $request, int $event)
    {
        DB::transaction(function () use ($request, $event) {
            $record = $this->record($request, $event, true);
            $this->workspace->log($record, $request->user(), 'event.deleted', ['title' => $record->title]);
            $record->delete();
        });

        return to_route('marketing.calendar.index')->with('status', 'Kegiatan dihapus.');
    }

    private function save(Request $request, ?int $event = null)
    {
        if ($event !== null) {
            $this->record($request, $event);
        }
        $data = $request->validate([
            'title' => 'required|string|max:160', 'notes' => 'nullable|string|max:8000',
            'kind' => ['required', Rule::in(array_keys(config('mars_marketing.event_kinds')))],
            'starts_at' => 'required|date_format:Y-m-d\TH:i',
            'ends_at' => 'nullable|date_format:Y-m-d\TH:i|after:starts_at',
            'location' => 'nullable|string|max:255', 'meeting_url' => 'nullable|url:http,https|max:512',
            'target_audience' => 'nullable|string|max:160', 'reminder_minutes' => 'nullable|integer|min:0|max:10080',
            'status' => ['required', Rule::in(array_keys(config('mars_marketing.event_statuses')))],
            'assigned_user_id' => $this->workspace->assignedRule($request->user()),
            'recurrence' => ['nullable', Rule::in(array_keys(config('mars_marketing.recurrence')))],
            'recurs_until' => 'required_with:recurrence|nullable|date_format:Y-m-d',
        ]);
        if (isset($data['recurrence']) && $data['recurs_until'] < substr($data['starts_at'], 0, 10)) {
            throw ValidationException::withMessages(['recurs_until' => 'Tanggal akhir pengulangan harus pada atau setelah tanggal mulai.']);
        }

        $data['assigned_user_id'] = $data['assigned_user_id'] ?? $request->user()->id;
        $data['starts_at'] = $this->workspace->localToStored($data['starts_at']);
        $data['ends_at'] = $this->workspace->localToStored($data['ends_at'] ?? null);
        $data['recurs_until'] = empty($data['recurrence']) ? null : $data['recurs_until'];

        $record = DB::transaction(function () use ($request, $event, $data) {
            $record = $event === null ? new MarketingEvent : $this->record($request, $event, true);
            $record->fill($data)->save();
            $this->workspace->log($record, $request->user(), $event ? 'event.updated' : 'event.created', ['status' => $record->status]);

            return $record;
        });

        return to_route('marketing.calendar.show', $record)->with('status', 'Kegiatan tersimpan.');
    }

    private function record(Request $request, int $id, bool $lock = false): MarketingEvent
    {
        $actor = $request->user();

        return $this->workspace->scoped(MarketingEvent::query(), $actor)
            ->where(fn ($q) => $q->whereNull('lead_id')->orWhereIn('lead_id', app(MarsAccess::class)->leads($actor)->select('leads.id')))
            ->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
    }

    private function form(Request $request, MarketingEvent $event)
    {
        return view('marketing.calendar.form', [
            'event' => $event,
            'users' => $this->workspace->team($request->user())
                ? $this->workspace->assignees()->orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }
}
