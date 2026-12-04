<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class MarsCoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        foreach (['/leads', '/leads/create', '/leads/1', '/leads/1/edit', '/actions'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        $this->post('/leads')->assertRedirect('/login');
        $this->patch('/leads/1')->assertRedirect('/login');
        $this->patch('/actions/1/complete')->assertRedirect('/login');
    }

    #[DataProvider('deniedRoles')]
    public function test_other_roles_cannot_access_leads_or_actions(?string $role): void
    {
        $user = $this->user($role);
        $lead = $this->lead($user);
        $task = $this->task($lead, $user);
        $this->actingAs($user);

        $this->assertFalse(Gate::allows('mars.leads'));
        $this->assertFalse(Gate::allows('mars.actions'));
        foreach (['/leads', '/leads/create', "/leads/$lead", "/leads/$lead/edit", '/actions'] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->post('/leads')->assertForbidden();
        $this->patch("/leads/$lead")->assertForbidden();
        $this->patch("/actions/$task/complete")->assertForbidden();
        $this->assertDatabaseCount('leads', 1);
        $this->assertDatabaseHas('tasks', ['id' => $task, 'status' => 'open']);
    }

    public static function deniedRoles(): array
    {
        return [['viewer'], ['admission_staff'], [null]];
    }

    public function test_staff_creation_and_completion_record_history_only_once(): void
    {
        $staff = $this->user('marketing_staff');
        $other = $this->user('marketing_staff');
        $period = $this->period();
        $this->actingAs($staff);

        $this->assertTrue(Gate::allows('mars.leads'));
        $this->assertTrue(Gate::allows('mars.actions'));
        $this->post('/leads', [
            'full_name' => 'Example Lead', 'admission_period_id' => $period,
            'priority' => 'warm', 'email' => 'example-lead@example.test',
            'whatsapp' => '+6212345', 'assigned_user_id' => $other->id,
            'status' => 'enrolled', 'roles' => ['super_admin'],
        ])->assertRedirect()->assertSessionHas('status');

        $lead = DB::table('leads')->first();
        $this->assertSame($staff->id, $lead->assigned_user_id);
        $this->assertSame('new_lead', $lead->status);
        $this->assertSame('warm', $lead->priority);
        $this->assertDatabaseCount('role_user', 2);
        $this->assertDatabaseCount('lead_status_histories', 1);
        $this->assertDatabaseHas('lead_status_histories', [
            'lead_id' => $lead->id, 'changed_by' => $staff->id,
            'from_status' => null, 'to_status' => 'new_lead',
        ]);
        $this->assertDatabaseCount('tasks', 1);
        $task = DB::table('tasks')->first();
        $this->assertNotEmpty($task->dedupe_key);
        $this->assertSame($lead->id, $task->lead_id);
        $this->assertSame($staff->id, $task->assigned_user_id);
        $this->assertSame('open', $task->status);

        $this->patch("/actions/{$task->id}/complete", ['completed_by' => $other->id])->assertRedirect();
        $this->patch("/actions/{$task->id}/complete")->assertRedirect();
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'completed', 'completed_by' => $staff->id]);
        $this->assertDatabaseCount('task_activities', 1);
        $this->assertDatabaseHas('task_activities', ['task_id' => $task->id, 'actor_id' => $staff->id, 'action' => 'completed']);
        $this->assertDatabaseHas('lead_activities', ['lead_id' => $lead->id, 'actor_id' => $staff->id, 'type' => 'task_completed']);
    }

    public function test_opt_out_suppresses_initial_task_and_cancels_open_contact_work(): void
    {
        $staff = $this->user('marketing_staff');
        $fields = ['full_name' => 'Example Lead', 'admission_period_id' => $this->period()];
        $this->actingAs($staff)->post('/leads', $fields + ['do_not_contact' => '1'])->assertRedirect();
        $this->assertNotNull(DB::table('leads')->value('do_not_contact_at'));
        $this->assertDatabaseCount('tasks', 0);
        $this->assertDatabaseCount('lead_status_histories', 1);

        $this->post('/leads', $fields)->assertRedirect();
        $lead = DB::table('leads')->max('id');
        $task = DB::table('tasks')->where('lead_id', $lead)->first();
        $nonContact = $this->task($lead, $staff, 'internal_review');
        $followUp = DB::table('follow_ups')->insertGetId(['lead_id' => $lead, 'due_at' => now()]);
        $linked = $this->task($lead, $staff, 'future_category', $followUp);

        $this->patch("/leads/$lead", $fields + ['do_not_contact' => '1'])->assertRedirect();
        $this->patch("/actions/{$task->id}/complete")->assertStatus(409);
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('tasks', ['id' => $linked, 'status' => 'cancelled']);
        $this->assertDatabaseHas('tasks', ['id' => $nonContact, 'status' => 'open']);
        $this->assertDatabaseHas('follow_ups', ['id' => $followUp, 'status' => 'cancelled']);
        $this->assertDatabaseHas('task_activities', ['task_id' => $task->id, 'action' => 'cancelled']);
        $this->assertDatabaseHas('lead_activities', ['lead_id' => $lead, 'type' => 'contact_opted_out']);

        $this->patch("/leads/$lead", $fields + ['do_not_contact' => '0'])->assertRedirect();
        $this->assertDatabaseHas('leads', ['id' => $lead, 'do_not_contact_at' => null]);
        $this->assertDatabaseCount('tasks', 3);
    }

    public function test_failure_to_create_initial_task_rolls_back_the_lead_and_history(): void
    {
        $staff = $this->user('marketing_staff');
        $fields = ['full_name' => 'Example Lead', 'admission_period_id' => $this->period()];
        Task::creating(function (): never {
            throw new RuntimeException('Initial task could not be saved');
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($staff)->post('/leads', $fields);
            $this->fail('Expected the initial task insert to fail');
        } catch (RuntimeException $exception) {
            $this->assertSame('Initial task could not be saved', $exception->getMessage());
        }

        $this->assertDatabaseCount('leads', 0);
        $this->assertDatabaseCount('lead_status_histories', 0);
        $this->assertDatabaseCount('lead_activities', 0);
        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_staff_can_only_access_own_leads_and_own_tasks_for_visible_leads(): void
    {
        $staff = $this->user('marketing_staff');
        $other = $this->user('marketing_staff');
        $period = $this->period();
        $mine = $this->lead($staff, $period, 'Visible Example', 'hot');
        $theirs = $this->lead($other, $period, 'Hidden Example', 'hot');
        $this->lead($staff, $period, 'Visible Cold');
        $this->lead($staff, $this->period(), 'Visible Other Period', 'hot');
        $this->lead($staff, $period, 'Not A Match', 'hot');
        $ownTask = $this->task($mine, $staff);
        $otherTask = $this->task($mine, $other);
        $crossAssignedTask = $this->task($theirs, $staff);
        $this->actingAs($staff);

        $this->get('/leads?'.http_build_query(['q' => 'Visible', 'period' => $period, 'priority' => 'hot']))
            ->assertOk()->assertViewIs('leads.index')->assertViewHas('leads', function ($leads) use ($mine) {
                return $leads->pluck('id')->all() === [$mine] && ! array_key_exists('email', $leads->first()->getAttributes());
            })->assertDontSee('private-lead@example.test');
        $detail = $this->get("/leads/$mine")->assertOk()->assertViewIs('leads.show')
            ->assertViewHasAll(['lead', 'activities'])->assertSee('private-lead@example.test');
        $this->assertTrue($detail->headers->hasCacheControlDirective('no-store'));
        $this->get('/leads/create')->assertOk()->assertViewIs('leads.create')->assertViewHasAll(['periods', 'programs', 'schools', 'sources']);
        $this->get("/leads/$mine/edit")->assertOk()->assertViewIs('leads.edit')->assertViewHasAll(['lead', 'periods', 'programs', 'schools', 'sources']);
        $this->get("/leads/$theirs")->assertNotFound();
        $this->get("/leads/$theirs/edit")->assertNotFound();
        $this->patch("/leads/$theirs")->assertNotFound();
        $this->get('/actions')->assertOk()->assertViewIs('actions.index')->assertViewHas('tasks', function ($tasks) use ($ownTask, $mine) {
            return $tasks->pluck('id')->all() === [$ownTask] && $tasks->first()->lead->id === $mine;
        });
        $this->patch("/actions/$otherTask/complete")->assertNotFound();
        $this->patch("/actions/$crossAssignedTask/complete")->assertNotFound();
        $this->assertDatabaseHas('tasks', ['id' => $crossAssignedTask, 'status' => 'open']);
    }

    #[DataProvider('globalRoles')]
    public function test_global_roles_can_view_and_update_another_owners_lead(string $role): void
    {
        $manager = $this->user($role);
        $staff = $this->user('marketing_staff');
        $period = $this->period();
        $lead = $this->lead($staff, $period);
        $task = $this->task($lead, $staff);
        $this->actingAs($manager)->get("/leads/$lead")->assertOk();
        $this->get('/actions')->assertOk()->assertViewHas('tasks', fn ($tasks) => $tasks->pluck('id')->all() === [$task]);
        $this->patch("/leads/$lead", [
            'full_name' => 'Updated Example', 'admission_period_id' => $period,
            'assigned_user_id' => $manager->id, 'status' => 'enrolled',
        ])->assertRedirect();
        $this->assertDatabaseHas('leads', [
            'id' => $lead, 'full_name' => 'Updated Example', 'assigned_user_id' => $staff->id, 'status' => 'new_lead',
        ]);
        $this->patch("/actions/$task/complete")->assertRedirect();
        $this->assertDatabaseHas('tasks', ['id' => $task, 'completed_by' => $manager->id]);
    }

    public static function globalRoles(): array
    {
        return [['super_admin'], ['marketing_manager']];
    }

    public function test_store_and_update_require_valid_fields_without_side_effects(): void
    {
        $staff = $this->user('marketing_staff');
        $lead = $this->lead($staff);
        $this->actingAs($staff)->postJson('/leads', [])->assertUnprocessable()->assertJsonValidationErrors(['full_name', 'admission_period_id']);
        $invalid = [
            'full_name' => str_repeat('x', 161), 'admission_period_id' => 999,
            'program_id' => 999, 'school_id' => 999, 'lead_source_id' => 999,
            'whatsapp' => str_repeat('1', 25), 'domicile' => str_repeat('x', 121),
            'email' => 'invalid', 'priority' => 'urgent', 'do_not_contact' => 'perhaps',
        ];
        $this->patchJson("/leads/$lead", $invalid)->assertUnprocessable()->assertJsonValidationErrors(array_keys($invalid));
        $this->assertDatabaseCount('leads', 1);
        $this->assertDatabaseHas('leads', ['id' => $lead, 'full_name' => 'Example Lead']);
        $this->assertDatabaseCount('lead_status_histories', 0);
        $this->assertDatabaseCount('tasks', 0);
    }

    private function user(?string $code): User
    {
        $user = User::factory()->create();
        if ($code !== null) {
            $role = DB::table('roles')->where('code', $code)->value('id')
                ?? DB::table('roles')->insertGetId([
                    'code' => $code, 'name' => $code,
                    'data_scope' => in_array($code, ['super_admin', 'marketing_manager', 'admission_staff'], true) ? 'all' : 'own',
                ]);
            DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => $role]);
        }

        return $user;
    }

    private function period(): int
    {
        return DB::table('admission_periods')->insertGetId([
            'code' => fake()->unique()->bothify('period-####-????'),
            'name' => 'Example Period', 'year' => 2026, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31',
            'is_active' => true,
        ]);
    }

    private function lead(User $owner, ?int $period = null, string $name = 'Example Lead', string $priority = 'cold'): int
    {
        return DB::table('leads')->insertGetId([
            'assigned_user_id' => $owner->id, 'admission_period_id' => $period ?? $this->period(),
            'full_name' => $name, 'priority' => $priority, 'email' => 'private-lead@example.test',
        ]);
    }

    private function task(int $lead, User $owner, string $category = 'follow_up', ?int $followUp = null): int
    {
        return DB::table('tasks')->insertGetId([
            'lead_id' => $lead, 'assigned_user_id' => $owner->id, 'follow_up_id' => $followUp,
            'category' => $category, 'title' => 'Example task', 'due_at' => now(),
        ]);
    }
}
