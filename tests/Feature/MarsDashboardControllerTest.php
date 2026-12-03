<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarsDashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_endpoint_is_available_to_authenticated_users(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/dashboard')->assertOk();
    }
}
