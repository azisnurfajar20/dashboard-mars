<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarsDatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_database_seeder_does_not_create_a_demo_login(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 0);
    }
}
