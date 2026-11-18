<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\User;
use App\Support\ExperienceDefaultsCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_creates_the_admin_account_without_vimeo_access(): void
    {
        $this->configureAdmin();
        Http::preventStrayRequests();

        $this->seed();

        $user = User::query()->where('username', 'setup-admin')->sole();
        $this->assertSame('setup-admin@example.test', $user->email);
        $this->assertTrue(Hash::check('bootstrap-password', $user->password));
        $this->assertDatabaseCount('media_assets', 0);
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

    public function test_reseeding_restores_saved_experience_defaults_without_duplicating_them(): void
    {
        $this->configureAdmin();
        Http::preventStrayRequests();
        $defaults = app(ExperienceDefaultsCsv::class);
        $values = [
            'pause_creative_window_seconds' => 90,
            'skip' => 0,
            'skip_after' => 7,
            'pause_delay' => 2.5,
            'prompt' => 0,
            'prompt_at' => 12.5,
        ];
        $defaults->save($values);
        DB::table('experience_defaults')->delete();

        $this->seed();
        $this->assertDatabaseHas('experience_defaults', ['id' => 1, ...$values]);

        $this->seed();
        $this->assertDatabaseCount('experience_defaults', 1);
        $this->assertDatabaseHas('experience_defaults', ['id' => 1, ...$values]);
    }

    #[TestWith(["0,0,7,2.5,0,12.5\n", 'line 2: The pause creative window seconds field must be at least 1.'])]
    #[TestWith(["90,0,7,2.5,0,12.5\n91,0,7,2.5,0,12.5\n", 'line 3: expected exactly one defaults row.'])]
    public function test_seeding_rejects_invalid_experience_defaults_without_restoring_them(string $rows, string $error): void
    {
        $this->configureAdmin();
        File::ensureDirectoryExists($this->seedDataPath);
        File::put(app(ExperienceDefaultsCsv::class)->path(), "pause_creative_window_seconds,skip,skip_after,pause_delay,prompt,prompt_at\n".$rows);

        try {
            $this->seed();
            $this->fail('Seeding must reject invalid experience defaults.');
        } catch (RuntimeException $exception) {
            $this->assertSame('110_experience_defaults.csv '.$error, $exception->getMessage());
        }

        $this->assertDatabaseEmpty('experience_defaults');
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
