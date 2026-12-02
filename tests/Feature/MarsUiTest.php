<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class MarsUiTest extends TestCase
{
    public function test_login_renders_an_accessible_post_form_with_feedback(): void
    {
        $this->withoutVite();

        $this->followingRedirects()
            ->from(route('login'))
            ->post(route('login.store'), ['email' => 'not-an-email'])
            ->assertOk()
            ->assertSee('action="'.route('login.store').'" method="POST"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('autocomplete="username"', false)
            ->assertSee('autocomplete="current-password"', false)
            ->assertSee('aria-describedby="email-error"', false)
            ->assertSee('aria-describedby="password-error"', false)
            ->assertSee('value="not-an-email"', false)
            ->assertSee('id="email-error"', false)
            ->assertSee('id="password-error"', false);
    }

    public function test_dashboard_renders_the_navigation_and_post_logout_contract(): void
    {
        $this->withoutVite();
        $this->actingAs(new User(['name' => 'UI Test']));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('aria-controls="mars-navigation"', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('action="'.route('logout').'" method="POST"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('UI Test');
    }
}
