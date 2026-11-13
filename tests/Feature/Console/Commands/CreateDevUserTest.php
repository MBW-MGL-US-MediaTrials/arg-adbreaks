<?php

namespace Tests\Feature\Console\Commands;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateDevUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_a_team_member_account(): void
    {
        $this->artisan('dev:user', ['email' => 'Jordan@Example.com'])
            ->expectsQuestion('Password', 'correct-horse-battery')
            ->expectsOutput('Created a /dev sign-in for jordan@example.com.')
            ->assertSuccessful();

        $user = User::query()->sole();
        $this->assertSame('jordan@example.com', $user->email);
        $this->assertTrue(Hash::check('correct-horse-battery', $user->password));
        $this->assertSame('jordan', $user->name);
    }

    public function test_resets_the_password_of_an_existing_team_member_and_keeps_their_name(): void
    {
        $user = User::factory()->create(['email' => 'sam@example.com', 'name' => 'Sam Rivera']);

        $this->artisan('dev:user', ['email' => 'sam@example.com'])
            ->expectsQuestion('Password', 'a-brand-new-password')
            ->expectsOutput('Updated the /dev sign-in for sam@example.com.')
            ->assertSuccessful();

        $user->refresh();
        $this->assertTrue(Hash::check('a-brand-new-password', $user->password));
        $this->assertSame('Sam Rivera', $user->name);
        $this->assertSame(1, User::query()->count());
    }

    public function test_rejects_an_invalid_email_without_creating_a_user(): void
    {
        $this->artisan('dev:user', ['email' => 'not-an-email'])
            ->expectsOutput('"not-an-email" is not a valid email address.')
            ->assertFailed();

        $this->assertSame(0, User::query()->count());
    }

    public function test_rejects_a_password_shorter_than_12_characters(): void
    {
        $this->artisan('dev:user', ['email' => 'kai@example.com'])
            ->expectsQuestion('Password', 'too-short')
            ->expectsOutputToContain('Use at least 12 characters.')
            ->assertFailed();

        $this->assertSame(0, User::query()->count());
    }
}
