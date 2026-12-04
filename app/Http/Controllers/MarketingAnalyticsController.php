<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Services\MarketingAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarketingAnalyticsController extends Controller
{
    public function index(Request $request, MarketingAnalytics $analytics): View
    {
        $filters = $this->filters($request);

        return view('monitoring.analytics.index', $analytics->build($request->user(), $filters));
    }

    public function export(Request $request, MarketingAnalytics $analytics): StreamedResponse
    {
        Gate::authorize('mars.monitoring.export');
        $filters = $this->filters($request);
        $rows = $analytics->exportRows($request->user(), $filters);
        $file = 'analitik-marketing-'.$filters['from'].'-'.$filters['to'].'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($output, array_map($this->csvCell(...), $row), ',', '"', '\\');
            }
            fclose($output);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'pic' => ['nullable', 'integer', 'exists:users,id'],
            'school' => ['nullable', 'integer', 'exists:schools,id'],
            'province' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'program' => ['nullable', 'integer', 'exists:programs,id'],
            'period' => ['nullable', 'integer', 'exists:admission_periods,id'],
            'source' => ['nullable', 'integer', 'exists:lead_sources,id'],
            'stage' => ['nullable', Rule::in(array_keys(config('lead-pipeline.stages')))],
            'applicant_status' => ['nullable', Rule::in(array_keys(Application::STATUSES))],
        ]);
        if (isset($data['from'], $data['to'])) {
            $from = CarbonImmutable::parse($data['from']);
            $to = CarbonImmutable::parse($data['to']);
            if ($from->diffInDays($to) > 365) {
                throw ValidationException::withMessages(['to' => 'Rentang analitik maksimal 366 hari.']);
            }
        }

        return array_filter($data, fn ($value) => $value !== null && $value !== '');
    }

    private function csvCell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') return $value;
        return preg_match('/^[=+@\-\t\r]/u', $value) === 1 ? "'".$value : $value;
    }
}
