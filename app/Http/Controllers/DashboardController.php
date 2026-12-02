<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Role;
use App\Policies\MarsAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request, MarsAccess $access): View
    {
        $user = $request->user();
        if (! $access->canAccess($user)) {
            return view('dashboard', ['dashboard' => null]);
        }

        $team = $user->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER);
        $leads = $access->leads($user);
        $options = ['range' => ['all' => 'Semua tanggal', 7 => '7 hari', 30 => '30 hari', 90 => '90 hari']];
        $columns = ['period' => 'admission_period_id', 'school' => 'school_id', 'source' => 'lead_source_id', 'pic' => 'assigned_user_id'];
        foreach (['period' => 'admission_periods', 'school' => 'schools', 'source' => 'lead_sources', 'pic' => 'users'] as $key => $table) {
            $options[$key] = $key === 'pic' && ! $team ? [] : DB::table($table)
                ->whereIn('id', (clone $leads)->select($columns[$key]))->orderBy('name')->pluck('name', 'id')->all();
        }
        $filters = [];
        foreach ($options as $key => $choices) {
            $value = $request->query($key);
            $filters[$key] = is_scalar($value) && array_key_exists((string) $value, $choices) ? (string) $value : ($key === 'range' ? 'all' : '');
        }
        foreach ($columns as $key => $column) {
            if ($filters[$key] !== '') {
                $leads->where($column, $filters[$key]);
            }
        }

        $today = now('Asia/Jakarta')->toImmutable()->startOfDay();
        $stamp = fn ($date) => $date->setTimezone(config('app.timezone'))->toDateTimeString();
        $tomorrow = $today->addDay();
        if ($filters['range'] !== 'all') {
            $leads->where('created_at', '>=', $stamp($tomorrow->subDays((int) $filters['range'])))
                ->where('created_at', '<', $stamp($tomorrow));
        }
        $ids = (clone $leads)->select('leads.id');
        $tasks = $access->tasks($user)->where('status', 'open');
        $filtered = $filters['range'] !== 'all' || collect($columns)->keys()->contains(fn ($key) => $filters[$key] !== '');
        $tasks->where(fn ($query) => $query->whereIn('lead_id', $ids)->when(! $filtered, fn ($q) => $q->orWhereNull('lead_id')));
        $dueTasks = (clone $tasks)->where('due_at', '<', $stamp($tomorrow))->with('lead:id,full_name')
            ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")
            ->orderBy('due_at')->orderBy('id')->limit(5)->get(['id', 'lead_id', 'title', 'due_at'])->map(fn ($task) => [
                'title' => $task->title, 'lead_id' => $task->lead_id, 'lead_name' => $task->lead?->full_name,
                'due_at' => $task->due_at->setTimezone('Asia/Jakarta'),
            ])->all();
        $activityLabels = ['lead_created' => 'Lead dibuat', 'task_completed' => 'Tugas selesai', 'contact_opted_out' => 'Kontak dinonaktifkan', 'contact_opted_in' => 'Kontak diaktifkan kembali'];
        $recentActivities = LeadActivity::query()->whereIn('lead_id', $ids)
            ->join('leads', 'leads.id', '=', 'lead_activities.lead_id')
            ->orderByDesc('occurred_at')->orderByDesc('lead_activities.id')->limit(5)
            ->get(['lead_activities.lead_id', 'leads.full_name', 'lead_activities.type', 'lead_activities.occurred_at'])
            ->map(fn ($activity) => [
                'lead_id' => $activity->lead_id, 'lead_name' => $activity->full_name,
                'label' => $activityLabels[$activity->type] ?? 'Aktivitas tercatat',
                'occurred_at' => $activity->occurred_at->setTimezone('Asia/Jakarta'),
            ])->all();

        $trend = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = $today->subDays($i);
            $trend[] = ['label' => $day->format('d/m'), 'value' => (clone $leads)->where('created_at', '>=', $stamp($day))->where('created_at', '<', $stamp($day->addDay()))->count()];
        }
        $counts = fn (string $column) => (clone $leads)->select($column)->selectRaw('count(*) as total')->groupBy($column)->pluck('total', $column);
        $priorityCounts = $counts('priority');
        $priorities = collect(Lead::PRIORITIES)->map(fn ($key) => ['label' => ucfirst($key), 'value' => (int) ($priorityCounts[$key] ?? 0)])->all();
        $statusLabels = ['new_lead' => 'Lead baru', 'contacted' => 'Dihubungi', 'joined_group' => 'Masuk grup', 'interested' => 'Tertarik', 'considering' => 'Mempertimbangkan', 'applied' => 'Mendaftar'];
        $statuses = $counts('status')->sortDesc()->map(fn ($value, $key) => ['label' => $statusLabels[$key] ?? str($key)->replace('_', ' ')->ucfirst()->toString(), 'value' => (int) $value])->values()->all();
        $metrics = [
            $this->metric('Total lead', (clone $leads)->count(), 'Lead yang sesuai filter'),
            $this->metric('Lead baru', (clone $leads)->where('status', 'new_lead')->count(), 'Status Lead baru'),
            $this->metric('Sudah dihubungi', (clone $leads)->whereNotNull('last_contact_at')->count(), 'Kontak yang sudah tercatat'),
            $this->metric('Hot Lead', (int) ($priorityCounts['hot'] ?? 0), 'Prioritas hot'),
            $this->metric('Tugas hari ini', (clone $tasks)->where('due_at', '>=', $stamp($today))->where('due_at', '<', $stamp($tomorrow))->count(), 'Tugas terbuka · WIB'),
            $this->metric('Tugas terlambat', (clone $tasks)->where('due_at', '<', $stamp($today))->count(), 'Tugas terbuka sebelum hari ini'),
        ];
        $scopeLabel = $team ? 'Seluruh tim' : 'Lead dan tugas saya';

        return view('dashboard', ['dashboard' => compact('metrics', 'trend', 'priorities', 'statuses', 'dueTasks', 'recentActivities', 'filters', 'options', 'scopeLabel')]);
    }

    private function metric(string $label, int $value, string $hint): array
    {
        return compact('label', 'value', 'hint');
    }
}
