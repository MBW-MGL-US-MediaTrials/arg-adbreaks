<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_local_portal_links_to_the_three_areas_and_reads_the_dev_registry(): void
    {
        $this->app->instance('env', 'local');
        Process::fake();
        config(['dev.tools' => [
            ['label' => 'Configuration preview', 'description' => 'Review an assignment.', 'route' => 'dev.schedule-preview.index', 'issue' => null],
            ['label' => 'Unshipped tool', 'description' => 'Not yet available.', 'route' => null, 'issue' => 51],
        ]]);

        $this->get('/')
            ->assertOk()
            ->assertSee('href="'.route('dev.index').'"', false)
            ->assertSee('href="'.route('admin.index').'"', false)
            ->assertSee('href="'.route('respondent.index').'"', false)
            ->assertSee('href="'.route('dev.schedule-preview.index').'"', false)
            ->assertSee('Configuration preview')
            ->assertDontSee('Unshipped tool')
            ->assertDontSee('/api/');
    }

    public function test_local_portal_shows_the_configured_name_and_prioritizes_the_branch_in_the_title(): void
    {
        $this->app->instance('env', 'local');
        config(['app.name' => 'Study sandbox', 'app.release' => null]);
        Process::fake([
            '*rev-parse*' => "abc1234\n",
            '*symbolic-ref*' => "feature/study-setup\n",
        ])->preventStrayProcesses();

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>feature/study-setup · Study sandbox</title>', false)
            ->assertSee('>Study sandbox</h1>', false)
            ->assertSee('<dd>local</dd>', false)
            ->assertSeeText('abc1234');
    }

    public function test_a_detached_tag_is_shown_when_no_branch_is_checked_out(): void
    {
        $this->app->instance('env', 'local');
        config(['app.name' => 'Study sandbox', 'app.release' => null]);
        Process::fake([
            '*rev-parse*' => "abc1234\n",
            '*symbolic-ref*' => Process::result(exitCode: 1),
            '*describe*' => "v1.1\n",
        ])->preventStrayProcesses();

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>v1.1 · Study sandbox</title>', false)
            ->assertSeeText('abc1234');
    }

    public function test_the_configured_release_works_without_a_git_revision(): void
    {
        $this->app->instance('env', 'local');
        config(['app.name' => 'Study sandbox', 'app.release' => 'v1.2']);
        Process::fake([
            '*rev-parse*' => Process::result(errorOutput: 'git unavailable', exitCode: 127),
        ])->preventStrayProcesses();

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>v1.2 · Study sandbox</title>', false)
            ->assertDontSee('git unavailable');
    }

    public function test_local_section_pages_link_back_to_the_portal(): void
    {
        $this->app->instance('env', 'local');

        $this->get('/dev')
            ->assertOk()
            ->assertSee('href="'.route('home').'" class=', false)
            ->assertSee('href="'.route('dev.index').'"', false)
            ->assertSee('aria-label="Dev tools"', false);

        $this->get('/admin')
            ->assertOk()
            ->assertSee('href="'.route('home').'"', false)
            ->assertSee('Planned')
            ->assertDontSeeText('Live production');
    }

    public function test_the_respondent_journey_shows_the_survey_round_trip_and_links_to_api_testing(): void
    {
        $this->app->instance('env', 'local');
        $apiTesting = route('dev.api-testing.index');

        $this->get('/respondent')
            ->assertOk()
            ->assertSee('href="'.route('home').'"', false)
            ->assertSeeInOrder(['Survey handoff', 'Assigned experience', 'Survey return', 'Experience results'])
            ->assertSee('POST '.route('api.store-media-experience-parameters', [], false))
            ->assertSee('GET '.route('respondent.experience', [], false))
            ->assertSee('POST '.route('respondent.events', [], false))
            ->assertSee('POST '.route('respondent.return', [], false))
            ->assertSee('GET '.route('api.get-media-experience-results', [], false))
            ->assertSee('href="'.$apiTesting.'#pre-media-api"', false)
            ->assertSee('href="'.$apiTesting.'#entry-redirect"', false)
            ->assertSee('href="'.$apiTesting.'#post-media-api"', false);

        $this->get($apiTesting)
            ->assertOk()
            ->assertSee('id="pre-media-api"', false)
            ->assertSee('id="entry-redirect"', false)
            ->assertSee('id="post-media-api"', false);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_production_shows_a_public_landing_page_and_hides_the_local_portal(bool $compiled): void
    {
        if ($compiled) {
            Route::setCompiledRoutes(Route::getRoutes()->compile());
        }

        $this->app->instance('env', 'production');

        $this->get('/')
            ->assertOk()
            ->assertSee('Staff sign-in')
            ->assertDontSee('Respondent');
        $this->get('/respondent')->assertNotFound();
    }

    public function test_staging_still_does_not_expose_admin(): void
    {
        $this->app->instance('env', 'staging');

        $this->get('/admin')->assertNotFound();
    }

    public function test_production_reports_the_checked_out_release_tag(): void
    {
        $this->app->instance('env', 'production');
        config(['app.release' => null]);
        Process::fake([
            '*rev-parse*' => "abc1234\n",
            '*symbolic-ref*' => Process::result(exitCode: 1),
            '*describe*' => "v1.1\n",
        ])->preventStrayProcesses();

        $this->getJson('/version')
            ->assertOk()
            ->assertExactJson(['release' => 'v1.1', 'commit' => 'abc1234']);
    }

    public function test_production_reports_the_configured_release_without_git(): void
    {
        $this->app->instance('env', 'production');
        config(['app.release' => 'v1.2']);
        Process::fake([
            '*rev-parse*' => Process::result(exitCode: 127),
        ])->preventStrayProcesses();

        $this->getJson('/version')
            ->assertOk()
            ->assertExactJson(['release' => 'v1.2', 'commit' => null]);
    }
}
