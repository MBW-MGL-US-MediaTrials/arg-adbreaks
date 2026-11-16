<?php

namespace Tests\Feature\Dev;

use App\Models\PauseCreative;
use App\Models\TestCell;
use App\Support\PauseCreativeCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PauseCreativesTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_a_pause_creative_stores_the_image_and_the_csv(): void
    {
        $this->post(route('dev.pause-creatives.store'), [
            'key' => 'brand-a',
            'label' => 'Brand A pause',
            'fill_color' => '#1F214B',
            'image' => UploadedFile::fake()->image('anything.png', 600, 500),
        ])->assertRedirect(route('dev.pause-creatives.index'));

        $this->assertDatabaseHas('pause_creatives', ['key' => 'brand-a', 'label' => 'Brand A pause', 'image_file' => 'brand-a.png', 'fill_color' => '#1f214b']);
        $this->assertFileExists($this->pausePath('brand-a.png'));
        $this->assertSame(
            [['line' => 2, 'key' => 'brand-a', 'label' => 'Brand A pause', 'image_file' => 'brand-a.png', 'fill_color' => '#1f214b']],
            app(PauseCreativeCsv::class)->read(),
        );
        $this->assertSame([], glob($this->pausePath('*.tmp')));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidNewPauseCreatives')]
    public function test_adding_rejects_invalid_input(array $input, string $field): void
    {
        PauseCreative::factory()->create(['key' => 'brand-a']);

        $this->post(route('dev.pause-creatives.store'), [
            'key' => 'brand-b',
            'label' => 'Brand B pause',
            'fill_color' => '#091125',
            'image' => UploadedFile::fake()->image('pause.jpg', 600, 500),
            ...$input,
        ])->assertSessionHasErrors($field, null, 'add');

        $this->assertDatabaseCount('pause_creatives', 1);
        $this->assertFileDoesNotExist(app(PauseCreativeCsv::class)->imagePath('brand-b.jpg'));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidNewPauseCreatives(): array
    {
        return [
            'key with a space' => [['key' => 'brand b'], 'key'],
            'key too long' => [['key' => str_repeat('a', 33)], 'key'],
            'key with a blocked word' => [['key' => 'brand-ad'], 'key'],
            'key differing only in case' => [['key' => 'BRAND-A'], 'key'],
            'missing label' => [['label' => ''], 'label'],
            'missing fill colour' => [['fill_color' => ''], 'fill_color'],
            'fill colour not a hex colour' => [['fill_color' => 'navy'], 'fill_color'],
            'missing image' => [['image' => null], 'image'],
            'not an image' => [['image' => UploadedFile::fake()->create('pause.pdf', 10, 'application/pdf')], 'image'],
            'GIF image' => [['image' => UploadedFile::fake()->image('pause.gif', 600, 500)], 'image'],
            'image not 6:5' => [['image' => UploadedFile::fake()->image('pause.png', 1280, 720)], 'image'],
            'image too large' => [['image' => UploadedFile::fake()->image('pause.png', 600, 500)->size(2049)], 'image'],
        ];
    }

    public function test_replacing_the_image_with_another_type_removes_the_old_file(): void
    {
        $this->post(route('dev.pause-creatives.store'), [
            'key' => 'brand-a',
            'label' => 'Brand A pause',
            'fill_color' => '#091125',
            'image' => UploadedFile::fake()->image('pause.png', 600, 500),
        ]);
        $pause = PauseCreative::query()->sole();

        $this->patch(route('dev.pause-creatives.update', $pause), [
            'key' => 'renamed',
            'label' => 'Brand A pause, revised',
            'fill_color' => '#091125',
            'image' => UploadedFile::fake()->image('pause.jpg', 600, 500),
        ])->assertRedirect(route('dev.pause-creatives.index'));

        $this->assertDatabaseHas('pause_creatives', ['id' => $pause->id, 'key' => 'brand-a', 'label' => 'Brand A pause, revised', 'image_file' => 'brand-a.jpg']);
        $this->assertFileExists($this->pausePath('brand-a.jpg'));
        $this->assertFileDoesNotExist($this->pausePath('brand-a.png'));
        $this->assertSame('brand-a.jpg', app(PauseCreativeCsv::class)->read()[0]['image_file']);
    }

    public function test_updating_reports_errors_in_the_row_error_bag(): void
    {
        $pause = PauseCreative::factory()->create();

        $this->patch(route('dev.pause-creatives.update', $pause), ['label' => ''])
            ->assertSessionHasErrors('label', null, "pause{$pause->id}");
    }

    public function test_a_failed_csv_save_keeps_the_previous_source_image_and_database_row(): void
    {
        $this->post(route('dev.pause-creatives.store'), [
            'key' => 'brand-a',
            'label' => 'Original',
            'fill_color' => '#091125',
            'image' => UploadedFile::fake()->image('pause.png', 600, 500),
        ])->assertRedirect();
        $pause = PauseCreative::query()->sole();
        $before = File::get($this->pausePath('brand-a.png'));
        $csvBefore = File::get(app(PauseCreativeCsv::class)->path());
        $this->partialMock(PauseCreativeCsv::class, function (MockInterface $mock): void {
            $mock->shouldReceive('write')->once()->andThrow(new RuntimeException('Cannot write seed CSV.'));
        });

        $this->patch(route('dev.pause-creatives.update', $pause), [
            'label' => 'Replacement',
            'fill_color' => '#091125',
            'image' => UploadedFile::fake()->image('replacement.jpg', 600, 500),
        ])->assertInternalServerError();

        $this->assertDatabaseHas('pause_creatives', ['id' => $pause->id, 'label' => 'Original', 'image_file' => 'brand-a.png']);
        $this->assertSame($before, File::get($this->pausePath('brand-a.png')));
        $this->assertSame($csvBefore, File::get(app(PauseCreativeCsv::class)->path()));
        $this->assertFileDoesNotExist($this->pausePath('brand-a.jpg'));
        $this->assertSame([], glob($this->pausePath('*.tmp')));
    }

    public function test_a_pause_creative_used_by_a_test_cell_cannot_be_deleted(): void
    {
        $pause = PauseCreative::factory()->create();
        TestCell::factory()->for($pause)->create();

        $this->delete(route('dev.pause-creatives.destroy', $pause))
            ->assertSessionHasErrors('pause', null, "pause{$pause->id}");

        $this->assertModelExists($pause);
    }

    public function test_deleting_an_unused_pause_creative_removes_its_image_and_row(): void
    {
        $this->post(route('dev.pause-creatives.store'), [
            'key' => 'brand-a',
            'label' => 'Brand A pause',
            'fill_color' => '#091125',
            'image' => UploadedFile::fake()->image('pause.webp', 600, 500),
        ]);

        $this->delete(route('dev.pause-creatives.destroy', PauseCreative::query()->sole()))
            ->assertRedirect(route('dev.pause-creatives.index'));

        $this->assertDatabaseCount('pause_creatives', 0);
        $this->assertFileDoesNotExist($this->pausePath('brand-a.webp'));
        $this->assertSame([], app(PauseCreativeCsv::class)->read());
    }

    public function test_index_lists_pause_creatives_with_their_test_cell_use(): void
    {
        $pause = PauseCreative::factory()->create(['key' => 'brand-a', 'label' => 'Brand A pause', 'image_file' => 'brand-a.png']);
        TestCell::factory()->for($pause)->count(2)->create();

        $this->get(route('dev.pause-creatives.index'))
            ->assertOk()
            ->assertSee('Brand A pause')
            ->assertSee('Used by 2 test cells')
            ->assertSee('http://vite.test:5173/resources/images/pause-creatives/brand-a.png', false);
    }

    public function test_index_resolves_images_through_the_production_vite_manifest(): void
    {
        PauseCreative::factory()->create(['key' => 'brand-a', 'image_file' => 'brand-a.png']);
        $this->app->usePublicPath($this->seedDataPath.'/public');
        File::delete(Vite::hotFile());
        File::ensureDirectoryExists(public_path('build'));
        File::put(public_path('build/manifest.json'), json_encode([
            'resources/css/app.css' => ['file' => 'assets/app.css', 'src' => 'resources/css/app.css', 'isEntry' => true],
            'resources/js/app.js' => ['file' => 'assets/app.js', 'src' => 'resources/js/app.js', 'isEntry' => true],
            'resources/images/pause-creatives/brand-a.png' => ['file' => 'assets/brand-a-fingerprint.png'],
        ], JSON_THROW_ON_ERROR));

        $this->get(route('dev.pause-creatives.index'))
            ->assertOk()
            ->assertSee(asset('build/assets/brand-a-fingerprint.png'), false)
            ->assertDontSee('/pause-creatives/brand-a/image', false);
    }

    private function pausePath(string $file): string
    {
        return app(PauseCreativeCsv::class)->imagePath($file);
    }
}
