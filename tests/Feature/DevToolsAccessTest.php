<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DevToolsAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_401_without_credentials(): void
    {
        $this->get(route('dev.index'))
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Basic');
    }

    public function test_returns_401_with_a_wrong_password(): void
    {
        $user = User::factory()->create();

        $this->withBasicAuth($user->email, 'not-the-password')
            ->get(route('dev.index'))
            ->assertUnauthorized();
    }

    public function test_renders_the_overview_for_a_signed_in_team_member(): void
    {
        $user = User::factory()->create();

        $this->withBasicAuth($user->email, 'password')
            ->get(route('dev.index'))
            ->assertOk()
            ->assertSee('Dev tools')
            ->assertSee($user->email)
            ->assertSee('Creative pods');
    }

    public function test_accepts_a_username_without_changing_email_sign_ins(): void
    {
        $user = User::factory()->create(['username' => 'operator']);

        $this->withBasicAuth('operator', 'password')
            ->get(route('dev.index'))
            ->assertOk()
            ->assertSee($user->email);
    }

    public function test_returns_401_for_an_incorrect_username_password(): void
    {
        User::factory()->create(['username' => 'operator']);

        $this->withBasicAuth('operator', 'not-the-password')
            ->get(route('dev.index'))
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Basic');
    }
}
