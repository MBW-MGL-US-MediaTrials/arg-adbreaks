<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_creates_an_admin_sign_in_without_vimeo_access(): void
    {
        $this->configureAdmin();
        Http::preventStrayRequests();

        $this->seed();

        $user = User::query()->where('username', 'setup-admin')->sole();
        $this->assertSame('setup-admin@example.test', $user->email);
        $this->assertTrue(Hash::check('bootstrap-password', $user->password));
        $this->assertDatabaseCount('media_assets', 0);
        $this->withBasicAuth('setup-admin', 'bootstrap-password')
            ->get(route('dev.index'))
            ->assertOk();
    }

    public function test_reseeding_does_not_duplicate_the_admin_or_reset_its_password(): void
    {
        $this->configureAdmin();
        $this->seed();
        config(['dev.admin.password' => 'a-different-bootstrap-password']);

        $this->seed();

        $this->assertDatabaseCount('users', 1);
        $this->assertTrue(Hash::check('bootstrap-password', User::query()->sole()->password));
    }

    public function test_missing_bootstrap_password_fails_without_creating_a_user(): void
    {
        $this->configureAdmin();
        config(['dev.admin.password' => null]);

        try {
            $this->seed();
            $this->fail('Seeding must require an environment-supplied password.');
        } catch (ValidationException $exception) {
            $this->assertSame([
                'password' => ['Set DEV_ADMIN_PASSWORD before seeding the administrator.'],
            ], $exception->errors());
        }

        $this->assertDatabaseCount('users', 0);
    }

    private function configureAdmin(): void
    {
        config([
            'dev.admin.username' => 'setup-admin',
            'dev.admin.email' => 'setup-admin@example.test',
            'dev.admin.password' => 'bootstrap-password',
        ]);
    }
}
