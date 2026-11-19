<?php

namespace Tests\Feature;

use App\Http\Controllers\Dev\ExperienceDefaultsController;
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

    public function test_the_overview_does_not_render_an_empty_issue_link_for_a_shipped_tool_without_an_issue(): void
    {
        config(['dev.tools' => [
            ['label' => 'API testing', 'description' => 'Test survey APIs.', 'route' => 'dev.api-testing.index', 'issue' => null],
        ]]);

        $this->get(route('dev.index'))
            ->assertOk()
            ->assertSee(route('dev.api-testing.index'))
            ->assertDontSee('href="'.config('dev.issues_url').'/"', false);
    }

    public function test_navigation_links_shipped_tools_and_marks_the_current_one(): void
    {
        Route::middleware('web')->get('/dev/catalog', [ExperienceDefaultsController::class, 'index'])->name('dev.catalog.index');
        Route::getRoutes()->refreshNameLookups();
        config(['dev.tools' => [
            ['label' => 'Catalog', 'description' => 'Browse media.', 'route' => 'dev.catalog.index', 'issue' => 18],
            ['label' => 'Test cells', 'description' => 'Assign Creatives.', 'route' => null, 'issue' => 30],
        ]]);

        $html = $this->get('/dev/catalog')
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('#href="'.preg_quote(url('/dev/catalog'), '#').'"\s+aria-current="page"#', $html);
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertStringNotContainsString('>Test cells</a>', $html);
    }
}
