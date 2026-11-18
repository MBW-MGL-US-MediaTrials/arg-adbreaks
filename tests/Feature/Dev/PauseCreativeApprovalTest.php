<?php

namespace Tests\Feature\Dev;

use App\Models\PauseCreative;
use App\Support\PauseCreativeCsv;
use App\Support\PauseCreativeOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class PauseCreativeApprovalTest extends TestCase
{
    use RefreshDatabase;

    private PauseCreative $pause;

    protected function setUp(): void
    {
        parent::setUp();

        $directory = config('dev.pause_creative_option_path');
        File::ensureDirectoryExists($directory);
        File::put("{$directory}/U00.png", UploadedFile::fake()->image('U00.png', 600, 500)->getContent());
        File::put("{$directory}/U01.jpg", UploadedFile::fake()->image('U01.jpg', 600, 500)->getContent());
        File::put("{$directory}/options.csv", implode("\n", [
            'id,pause_creative_key,palette,layout,image_file,fill_color,light_background',
            'U00,brand-a,Original standard,"Headline, bag and logo",U00.png,#091125,0',
            'U01,brand-a,Lipstick Studio,Hero bag,U01.jpg,#650c3a,1',
            '',
        ]));

        File::ensureDirectoryExists(config('dev.pause_creative_image_path'));
        File::copy("{$directory}/U00.png", app(PauseCreativeCsv::class)->imagePath('brand-a.png'));
        $this->pause = PauseCreative::factory()->create(['key' => 'brand-a', 'label' => 'Brand A pause', 'image_file' => 'brand-a.png', 'fill_color' => '#091125']);
        app(PauseCreativeCsv::class)->write();
    }

    public function test_making_an_option_live_replaces_the_image_and_fill_colour(): void
    {
        $this->patch(route('dev.pause-creative-approval.apply', 'U01'))
            ->assertRedirect(route('dev.pause-creative-approval.index').'#brand-a');

        $this->assertDatabaseHas('pause_creatives', ['id' => $this->pause->id, 'label' => 'Brand A pause', 'image_file' => 'brand-a.jpg', 'fill_color' => '#650c3a']);
        $this->assertSame(
            [['line' => 2, 'key' => 'brand-a', 'label' => 'Brand A pause', 'image_file' => 'brand-a.jpg', 'fill_color' => '#650c3a']],
            app(PauseCreativeCsv::class)->read(),
        );
        $this->assertFileEquals($this->optionPath('U01.jpg'), $this->pausePath('brand-a.jpg'));
        $this->assertFileDoesNotExist($this->pausePath('brand-a.png'));
    }

    public function test_the_page_marks_the_live_option(): void
    {
        $this->get(route('dev.pause-creative-approval.index'))
            ->assertOk()
            ->assertSee('Live: U00, Original standard')
            ->assertSee('Make live<span class="sr-only"> U01, Lipstick Studio, Hero bag</span>', false)
            ->assertDontSee('Make live<span class="sr-only"> U00', false)
            ->assertSee('Light background, review only');
    }

    public function test_the_page_says_when_the_live_image_is_not_an_option(): void
    {
        File::put($this->pausePath('brand-a.png'), UploadedFile::fake()->image('custom.png', 1200, 1000)->getContent());

        $this->get(route('dev.pause-creative-approval.index'))
            ->assertOk()
            ->assertSee('The live image is not one of these options.');
    }

    public function test_an_unknown_option_is_not_found(): void
    {
        $this->patch(route('dev.pause-creative-approval.apply', 'U99'))->assertNotFound();
    }

    public function test_a_failed_save_changes_nothing(): void
    {
        $csvBefore = File::get(app(PauseCreativeCsv::class)->path());
        $this->partialMock(PauseCreativeCsv::class, function (MockInterface $mock): void {
            $mock->shouldReceive('write')->once()->andThrow(new RuntimeException('Cannot write seed CSV.'));
        });

        $this->patch(route('dev.pause-creative-approval.apply', 'U01'))
            ->assertSessionHasErrors(['option' => 'Cannot write seed CSV.']);

        $this->assertDatabaseHas('pause_creatives', ['id' => $this->pause->id, 'image_file' => 'brand-a.png', 'fill_color' => '#091125']);
        $this->assertFileEquals($this->optionPath('U00.png'), $this->pausePath('brand-a.png'));
        $this->assertFileDoesNotExist($this->pausePath('brand-a.jpg'));
        $this->assertSame($csvBefore, File::get(app(PauseCreativeCsv::class)->path()));
    }

    public function test_the_committed_options_are_valid(): void
    {
        config(['dev.pause_creative_option_path' => resource_path('images/pause-creative-options')]);

        $options = app(PauseCreativeOptions::class)->all();

        $this->assertSame(['loreal-standard' => 21, 'ulta-standard' => 21], $options->countBy('pauseCreativeKey')->sortKeys()->all());
        $this->assertFileEquals(resource_path('images/pause-creatives/ulta-standard.png'), resource_path('images/pause-creative-options/U00.png'));
        $this->assertFileEquals(resource_path('images/pause-creatives/loreal-standard.png'), resource_path('images/pause-creative-options/L00.png'));
    }

    private function optionPath(string $file): string
    {
        return config('dev.pause_creative_option_path').'/'.$file;
    }

    private function pausePath(string $file): string
    {
        return app(PauseCreativeCsv::class)->imagePath($file);
    }
}
