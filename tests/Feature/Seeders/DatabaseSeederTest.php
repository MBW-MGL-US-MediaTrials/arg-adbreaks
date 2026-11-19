<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\MediaAsset;
use App\Models\User;
use App\Support\ExperienceDefaultsCsv;
use App\Support\MediaAssetCatalogCsv;
use App\Support\SurveyReturnSettingsCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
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
        config(['services.vimeo.access_token' => null]);
        Http::preventStrayRequests();

        $this->artisan('db:seed')->expectsOutput('Skipped Vimeo playback refresh: VIMEO_ACCESS_TOKEN is not set.')->assertSuccessful();

        $user = User::query()->where('username', 'setup-admin')->sole();
        $this->assertSame('setup-admin@example.test', $user->email);
        $this->assertTrue(Hash::check('bootstrap-password', $user->password));
        $this->assertDatabaseCount('media_assets', 0);
    }

    public function test_database_seeder_refreshes_only_seeded_assets_and_keeps_links_out_of_the_csv(): void
    {
        $this->configureAdmin();
        config(['services.vimeo.access_token' => 'test-token']);
        $catalog = app(MediaAssetCatalogCsv::class);
        $asset = MediaAsset::factory()->content()->create(['vimeo_video_id' => 200]);
        $catalog->write();
        $seedCsv = File::get($catalog->path());
        $asset->delete();
        MediaAsset::factory()->creative()->create(['vimeo_video_id' => 300]);
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/videos?*' => Http::response(['data' => [[
                'uri' => '/videos/200',
                'play' => ['hls' => ['link' => 'https://player.vimeo.com/seeded.m3u8', 'link_expiration_time' => '2026-11-19T16:00:00Z']],
            ]]]),
        ]);

        $this->artisan('db:seed')->expectsOutput('Refreshed playback links for 1 seeded Vimeo videos.')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'uris=%2Fvideos%2F200&'));
        $source = MediaAsset::query()->where('vimeo_video_id', 200)->sole()->sources()->sole();
        $this->assertSame('https://player.vimeo.com/seeded.m3u8', $source->url);
        $this->assertSame('2026-11-19 16:00:00', $source->expires_at->toDateTimeString());
        $this->assertSame($seedCsv, File::get($catalog->path()));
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

    public function test_vimeo_failure_is_reported_after_the_catalog_is_restored(): void
    {
        $this->configureAdmin();
        config(['services.vimeo.access_token' => 'test-token']);
        $asset = MediaAsset::factory()->content()->create(['vimeo_video_id' => 200]);
        app(MediaAssetCatalogCsv::class)->write();
        $asset->delete();
        Http::preventStrayRequests();
        Http::fake(['api.vimeo.com/videos?*' => Http::response(['error' => 'Unauthorized'], 401)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The Vimeo API request failed: HTTP 401.');

        try {
            $this->seed();
        } finally {
            $this->assertDatabaseHas('media_assets', ['vimeo_video_id' => 200]);
            $this->assertDatabaseEmpty('media_sources');
        }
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
            'pause_creative_limit' => 4,
            'continue_after' => 12,
        ];
        $defaults->save($values);
        DB::table('experience_defaults')->delete();

        $this->seed();
        $this->assertDatabaseHas('experience_defaults', ['id' => 1, ...$values]);

        $this->seed();
        $this->assertDatabaseCount('experience_defaults', 1);
        $this->assertDatabaseHas('experience_defaults', ['id' => 1, ...$values]);
    }

    public function test_reseeding_restores_saved_survey_return_settings(): void
    {
        $this->configureAdmin();
        Http::preventStrayRequests();
        $settings = app(SurveyReturnSettingsCsv::class);
        $settings->save(1, 'https://survey.test/resume?source=study');
        DB::table('survey_return_settings')->delete();

        $this->seed();

        $this->assertSame(['enabled' => 1, 'url' => 'https://survey.test/resume?source=study'], $settings->saved());
    }

    #[TestWith(["0,0,7,2.5,0,12.5,1,5\n", 'line 2: The pause creative window seconds field must be at least 1.'])]
    #[TestWith(["90,0,7,2.5,0,12.5,1,5\n91,0,7,2.5,0,12.5,1,5\n", 'line 3: expected exactly one defaults row.'])]
    public function test_seeding_rejects_invalid_experience_defaults_without_restoring_them(string $rows, string $error): void
    {
        $this->configureAdmin();
        File::ensureDirectoryExists($this->seedDataPath);
        File::put(app(ExperienceDefaultsCsv::class)->path(), "pause_creative_window_seconds,skip,skip_after,pause_delay,prompt,prompt_at,pause_creative_limit,continue_after\n".$rows);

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
