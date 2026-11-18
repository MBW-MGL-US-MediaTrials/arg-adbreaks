<?php

namespace Tests\Feature;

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
            ->assertSee('Creative breaks');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function productionRequests(): array
    {
        return [
            'overview' => ['GET', '/dev'],
            'page' => ['GET', '/dev/catalog'],
            'upload' => ['POST', '/dev/pause-creatives'],
            'update' => ['PATCH', '/dev/catalog/assets/1'],
            'delete' => ['DELETE', '/dev/pause-creatives/1'],
            'nested JSON endpoint' => ['GET', '/dev/catalog/sync-runs/1'],
        ];
    }

    #[DataProvider('productionRequests')]
    public function test_production_hides_dev_pages_and_writes(string $method, string $path): void
    {
        $this->app->instance('env', 'production');

        $this->call($method, $path)->assertNotFound();
    }

    public function test_production_hides_routes_compiled_in_a_non_production_environment(): void
    {
        Route::setCompiledRoutes(Route::getRoutes()->compile());
        $this->app->instance('env', 'production');

        $this->get('/dev')->assertNotFound();
        $this->post('/dev/pause-creatives')->assertNotFound();
        $this->get('/')->assertOk();
    }
}
