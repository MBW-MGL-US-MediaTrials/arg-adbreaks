<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class DevNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_dev_page_is_listed_in_the_tools_registry(): void
    {
        $registeredRoutes = collect(config('dev.tools'))->pluck('route')->filter();

        $unlistedPages = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteDefinition $route): bool => in_array('GET', $route->methods())
                && Str::startsWith((string) $route->getName(), 'dev.')
                && $route->getName() !== 'dev.index'
                && $route->parameterNames() === [])
            ->map(fn (RouteDefinition $route): string => $route->getName())
            ->diff($registeredRoutes)
            ->values()
            ->all();

        $this->assertSame([], $unlistedPages, 'Add these /dev pages to config/dev.php so the navigation bar lists them.');
    }

    public function test_every_registry_route_exists(): void
    {
        $missingRoutes = collect(config('dev.tools'))
            ->pluck('route')
            ->filter()
            ->reject(fn (string $name): bool => Route::has($name))
            ->values()
            ->all();

        $this->assertSame([], $missingRoutes);
    }

    public function test_navigation_links_shipped_tools_and_marks_the_current_one(): void
    {
        Route::middleware('auth.basic')->get('/dev/catalog', fn () => view('dev.index'))->name('dev.catalog.index');
        Route::getRoutes()->refreshNameLookups();
        config(['dev.tools' => [
            ['label' => 'Catalog', 'description' => 'Browse media.', 'route' => 'dev.catalog.index', 'issue' => 18],
            ['label' => 'Test cells', 'description' => 'Assign Creatives.', 'route' => null, 'issue' => 30],
        ]]);

        $html = $this->withBasicAuth(User::factory()->create()->email, 'password')
            ->get('/dev/catalog')
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('#href="'.preg_quote(url('/dev/catalog'), '#').'"\s+aria-current="page"#', $html);
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertStringNotContainsString('>Test cells</a>', $html);
    }
}
