<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DevToolsAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_the_overview_without_signing_in(): void
    {
        $this->get(route('dev.index'))
            ->assertOk()
            ->assertSee('Dev tools')
            ->assertSee('Creative breaks')
            ->assertDontSeeText('Live production');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function productionRequests(): array
    {
        return [
            'overview' => ['GET', '/dev'],
            'admin' => ['GET', '/admin'],
            'page' => ['GET', '/dev/catalog'],
            'upload' => ['POST', '/dev/pause-creatives'],
            'update' => ['PATCH', '/dev/catalog/assets/1'],
            'delete' => ['DELETE', '/dev/pause-creatives/1'],
            'nested JSON endpoint' => ['GET', '/dev/catalog/sync-runs/1'],
        ];
    }

    #[DataProvider('productionRequests')]
    public function test_production_challenges_unauthenticated_staff_requests(string $method, string $path): void
    {
        $this->app->instance('env', 'production');

        $this->call($method, $path)
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Basic realm="Live production"');
    }

    public function test_production_protects_staff_routes_compiled_in_a_non_production_environment(): void
    {
        $this->seedAdministrator();
        Route::setCompiledRoutes(Route::getRoutes()->compile());
        $this->app->instance('env', 'production');

        $this->get('/admin')->assertUnauthorized();
        $this->post('/dev/pause-creatives')->assertUnauthorized();

        $this->withBasicAuth('study-operator', 'bootstrap-password')->get('/dev')->assertOk();
    }

    public function test_seeded_administrator_can_open_both_production_areas(): void
    {
        $this->seedAdministrator();
        $this->app->instance('env', 'production');
        config(['dev.admin.password' => null]);

        $this->withBasicAuth('study-operator', 'bootstrap-password')->get('/dev')
            ->assertOk()
            ->assertSeeText('Live production')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->get('/admin')
            ->assertOk()
            ->assertSeeText('Admin mission control')
            ->assertSeeText('Live production')
            ->assertDontSee('href="'.route('home').'"', false);

        $this->flushHeaders()->get('/admin')->assertUnauthorized();
    }

    public function test_authenticated_production_writes_still_require_csrf_protection(): void
    {
        $this->seedAdministrator();
        $this->app->instance('env', 'production');

        $this->withBasicAuth('study-operator', 'bootstrap-password')
            ->patch('/dev/experience-defaults')
            ->assertStatus(419);
    }

    public function test_production_rejects_another_user_with_valid_credentials(): void
    {
        $this->seedAdministrator();
        $other = User::factory()->create(['username' => 'another-user']);
        $this->app->instance('env', 'production');

        $this->withBasicAuth($other->username, 'password')->get('/admin')->assertUnauthorized();
    }

    public function test_repeated_wrong_passwords_temporarily_throttle_both_staff_areas(): void
    {
        $this->seedAdministrator();
        $this->app->instance('env', 'production');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withBasicAuth('study-operator', 'wrong-password')->get('/dev')->assertUnauthorized();
        }

        $this->withBasicAuth('study-operator', 'bootstrap-password')->get('/admin')
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');

        $this->travel(61)->seconds();

        $this->get('/admin')->assertOk();
    }

    private function seedAdministrator(): void
    {
        config([
            'dev.admin.username' => 'study-operator',
            'dev.admin.email' => 'study-operator@example.test',
            'dev.admin.password' => 'bootstrap-password',
        ]);
        $this->seed(AdminUserSeeder::class);
    }
}
