<?php

namespace Tests\Feature\Dev;

use App\Models\PauseCreative;
use App\Models\TestCell;
use App\Support\PauseCreativeCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PauseCreativesTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_a_pause_creative_stores_the_image_and_the_csv(): void
    {
        $this->post(route('dev.pause-creatives.store'), [
            'key' => 'brand-a',
            'label' => 'Brand A pause',
            'image' => UploadedFile::fake()->image('anything.png', 1280, 720),
        ])->assertRedirect(route('dev.pause-creatives.index'));

        $this->assertDatabaseHas('pause_creatives', ['key' => 'brand-a', 'label' => 'Brand A pause', 'image_file' => 'brand-a.png']);
        $this->assertFileExists($this->pausePath('brand-a.png'));
        $this->assertSame(
            [['line' => 2, 'key' => 'brand-a', 'label' => 'Brand A pause', 'image_file' => 'brand-a.png']],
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
            'image' => UploadedFile::fake()->image('pause.jpg'),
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
            'missing image' => [['image' => null], 'image'],
            'not an image' => [['image' => UploadedFile::fake()->create('pause.pdf', 10, 'application/pdf')], 'image'],
            'GIF image' => [['image' => UploadedFile::fake()->image('pause.gif')], 'image'],
            'image too large' => [['image' => UploadedFile::fake()->image('pause.png')->size(2049)], 'image'],
        ];
    }

    public function test_replacing_the_image_with_another_type_removes_the_old_file(): void
    {
        $this->post(route('dev.pause-creatives.store'), [
            'key' => 'brand-a',
            'label' => 'Brand A pause',
            'image' => UploadedFile::fake()->image('pause.png'),
        ]);
        $pause = PauseCreative::query()->sole();

        $this->patch(route('dev.pause-creatives.update', $pause), [
            'key' => 'renamed',
            'label' => 'Brand A pause, revised',
            'image' => UploadedFile::fake()->image('pause.jpg'),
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
            'image' => UploadedFile::fake()->image('pause.webp'),
        ]);

        $this->delete(route('dev.pause-creatives.destroy', PauseCreative::query()->sole()))
            ->assertRedirect(route('dev.pause-creatives.index'));

        $this->assertDatabaseCount('pause_creatives', 0);
        $this->assertFileDoesNotExist($this->pausePath('brand-a.webp'));
        $this->assertSame([], app(PauseCreativeCsv::class)->read());
    }

    public function test_index_lists_pause_creatives_with_their_test_cell_use(): void
    {
        $pause = PauseCreative::factory()->create(['key' => 'brand-a', 'label' => 'Brand A pause']);
        TestCell::factory()->for($pause)->count(2)->create();

        $this->get(route('dev.pause-creatives.index'))
            ->assertOk()
            ->assertSee('Brand A pause')
            ->assertSee('Used by 2 test cells')
            ->assertSee(route('pause-creatives.image', $pause), false);
    }

    public function test_image_route_serves_the_committed_image(): void
    {
        $pause = PauseCreative::factory()->create(['key' => 'brand-a', 'image_file' => 'brand-a.png']);
        File::ensureDirectoryExists(dirname($this->pausePath('brand-a.png')));
        File::put($this->pausePath('brand-a.png'), 'png-bytes');

        $this->get(route('pause-creatives.image', $pause))->assertOk();
        $this->get(route('pause-creatives.image', PauseCreative::factory()->create()))->assertNotFound();
    }

    private function pausePath(string $file): string
    {
        return app(PauseCreativeCsv::class)->imagePath($file);
    }
}
