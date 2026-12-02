<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarsMetricTest extends TestCase
{
    use RefreshDatabase;

    public function test_scope_respect_for_personal_data_and_metrics_are_number_and_labeled(): void
    {
    }
}

namespace Tests\Unit;

use Tests\TestCase;

class DashboardMetricsTest extends TestCase
{
    public function test_dashboard_request_schema_accepts_metrics_and_leaderboard_and_zero_state(): void
    {
    }
}
