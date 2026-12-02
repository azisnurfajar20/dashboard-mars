<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardOperationalTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_dashboard_counts_only_permitted_leads_and_tasks(): void
    {
        $this->withoutVite();
        $this->travelTo(now('Asia/Jakarta')->setDate(2030, 8, 12)->setTime(10, 0));
        $staff = User::factory()->create();
        $other = User::factory()->create();
        $role = DB::table('roles')->insertGetId(['code' => 'marketing_staff', 'name' => 'Marketing Staff']);
        $staff->roles()->attach($role);
        $period = DB::table('admission_periods')->insertGetId(['code' => 'QA', 'name' => 'Fixture', 'year' => 2030, 'starts_on' => '2030-01-01', 'ends_on' => '2030-12-31']);
        $base = ['admission_period_id' => $period, 'priority' => 'hot', 'created_at' => now()];
        $lead = DB::table('leads')->insertGetId($base + ['assigned_user_id' => $staff->id, 'full_name' => 'Lead Milik Sendiri', 'email' => 'private@example.test']);
        $otherLead = DB::table('leads')->insertGetId($base + ['assigned_user_id' => $other->id, 'full_name' => 'Lead Milik Orang Lain']);
        DB::table('tasks')->insert([
            ['title' => 'Tugas Hari Ini', 'category' => 'follow_up', 'due_at' => now(), 'lead_id' => $lead, 'assigned_user_id' => $staff->id],
            ['title' => 'Tugas Bukan Miliknya', 'category' => 'follow_up', 'due_at' => now()->subDay(), 'lead_id' => $otherLead, 'assigned_user_id' => $staff->id],
        ]);
        DB::table('lead_activities')->insert(['lead_id' => $lead, 'type' => 'lead_created', 'occurred_at' => now(), 'notes' => 'Catatan sangat pribadi']);

        $this->actingAs($staff)->get('/dashboard?range=7&pic='.$other->id)
            ->assertOk()->assertSee('Ringkasan')->assertSee('Tugas Hari Ini')->assertSee('Lead Milik Sendiri')
            ->assertDontSee('Tugas Bukan Miliknya')->assertDontSee('Lead Milik Orang Lain')
            ->assertDontSee('private@example.test')->assertDontSee('Catatan sangat pribadi')
            ->assertViewHas('dashboard', function (array $data): bool {
                $metrics = array_column($data['metrics'], 'value', 'label');

                return $metrics['Total lead'] === 1 && $metrics['Tugas hari ini'] === 1
                    && $metrics['Tugas terlambat'] === 0 && count($data['trend']) === 7
                    && array_sum(array_column($data['trend'], 'value')) === 1 && $data['options']['pic'] === [];
            });
        $this->actingAs($other)->get('/dashboard')->assertOk()->assertDontSee('Ringkasan');
    }
}
