<?php

namespace Tests\Feature\Dev;

use App\Actions\SaveContentThumbnail;
use App\ApprovedContent;
use App\Models\MediaAsset;
use App\Support\MediaAssetCatalogCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class ContentThumbnailTest extends TestCase
{
    use RefreshDatabase;

    public function test_uploading_stores_the_thumbnail_and_the_csv_and_a_replacement_removes_the_old_file(): void
    {
        $content = MediaAsset::factory()->content()->create(['vimeo_video_id' => 200]);

        $this->post(route('dev.catalog.thumbnail.store', $content), ['thumbnail' => UploadedFile::fake()->image('poster.png', 1000, 1500)])
            ->assertRedirect();

        $this->assertSame('200.png', $content->fresh()->thumbnail_file);
        $this->assertFileExists($this->thumbnailPath('200.png'));
        $this->assertSame('200.png', $this->csvThumbnail(200));

        $this->post(route('dev.catalog.thumbnail.store', $content), ['thumbnail' => UploadedFile::fake()->image('poster.jpg', 1000, 1500)])
            ->assertRedirect();

        $this->assertSame('200.jpg', $content->fresh()->thumbnail_file);
        $this->assertFileExists($this->thumbnailPath('200.jpg'));
        $this->assertFileDoesNotExist($this->thumbnailPath('200.png'));
        $this->assertSame('200.jpg', $this->csvThumbnail(200));
        $this->assertSame([], glob($this->thumbnailPath('*.tmp')));
    }

    public function test_creative_cannot_have_a_thumbnail(): void
    {
        $creative = MediaAsset::factory()->creative()->create();

        $this->post(route('dev.catalog.thumbnail.store', $creative), ['thumbnail' => UploadedFile::fake()->image('poster.jpg')])
            ->assertSessionHasErrors('thumbnail', null, "thumbnail{$creative->id}");

        $this->assertNull($creative->fresh()->thumbnail_file);
    }

    public function test_a_non_image_is_rejected(): void
    {
        $content = MediaAsset::factory()->content()->create();

        $this->post(route('dev.catalog.thumbnail.store', $content), ['thumbnail' => UploadedFile::fake()->create('poster.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('thumbnail', null, "thumbnail{$content->id}");

        $this->assertNull($content->fresh()->thumbnail_file);
    }

    public function test_a_failed_csv_save_keeps_the_previous_thumbnail_and_database_row(): void
    {
        $content = MediaAsset::factory()->content()->create(['vimeo_video_id' => 200]);
        $this->post(route('dev.catalog.thumbnail.store', $content), ['thumbnail' => UploadedFile::fake()->image('poster.png')]);
        $before = File::get($this->thumbnailPath('200.png'));
        $csvBefore = File::get(app(MediaAssetCatalogCsv::class)->path());
        $this->partialMock(MediaAssetCatalogCsv::class, function (MockInterface $mock): void {
            $mock->shouldReceive('write')->once()->andThrow(new RuntimeException('Cannot write seed CSV.'));
        });

        $this->post(route('dev.catalog.thumbnail.store', $content), ['thumbnail' => UploadedFile::fake()->image('poster.jpg')])
            ->assertInternalServerError();

        $this->assertSame('200.png', $content->fresh()->thumbnail_file);
        $this->assertSame($before, File::get($this->thumbnailPath('200.png')));
        $this->assertSame($csvBefore, File::get(app(MediaAssetCatalogCsv::class)->path()));
        $this->assertFileDoesNotExist($this->thumbnailPath('200.jpg'));
        $this->assertSame([], glob($this->thumbnailPath('*.tmp')));
    }

    public function test_removing_clears_the_thumbnail_from_the_database_csv_and_folder(): void
    {
        $content = MediaAsset::factory()->content()->create(['vimeo_video_id' => 200]);
        $this->post(route('dev.catalog.thumbnail.store', $content), ['thumbnail' => UploadedFile::fake()->image('poster.webp')]);

        $this->delete(route('dev.catalog.thumbnail.destroy', $content))->assertRedirect();

        $this->assertNull($content->fresh()->thumbnail_file);
        $this->assertNull($this->csvThumbnail(200));
        $this->assertFileDoesNotExist($this->thumbnailPath('200.webp'));
    }

    public function test_a_save_from_a_stale_model_replaces_the_thumbnail_committed_since_it_was_loaded(): void
    {
        $content = MediaAsset::factory()->content()->create(['vimeo_video_id' => 200]);
        $saveThumbnail = app(SaveContentThumbnail::class);
        $saveThumbnail->handle($content->fresh(), UploadedFile::fake()->image('poster.png'));
        $stale = $content->fresh();
        $saveThumbnail->handle($content->fresh(), UploadedFile::fake()->image('poster.jpg'));

        $saveThumbnail->handle($stale, UploadedFile::fake()->image('poster.png'));

        $this->assertSame('200.png', $content->fresh()->thumbnail_file);
        $this->assertSame('200.png', $this->csvThumbnail(200));
        $this->assertFileExists($this->thumbnailPath('200.png'));
        $this->assertFileDoesNotExist($this->thumbnailPath('200.jpg'));
    }

    public function test_removing_from_a_stale_model_removes_the_thumbnail_committed_since_it_was_loaded(): void
    {
        $content = MediaAsset::factory()->content()->create(['vimeo_video_id' => 200]);
        $saveThumbnail = app(SaveContentThumbnail::class);
        $saveThumbnail->handle($content->fresh(), UploadedFile::fake()->image('poster.png'));
        $stale = $content->fresh();
        $saveThumbnail->handle($content->fresh(), UploadedFile::fake()->image('poster.jpg'));

        $saveThumbnail->remove($stale);

        $this->assertNull($content->fresh()->thumbnail_file);
        $this->assertNull($this->csvThumbnail(200));
        $this->assertFileDoesNotExist($this->thumbnailPath('200.jpg'));
        $this->assertFileDoesNotExist($this->thumbnailPath('200.png'));
    }

    public function test_a_save_from_a_model_loaded_before_its_content_id_was_mapped_writes_nothing(): void
    {
        $content = MediaAsset::factory()->content()->create(['vimeo_video_id' => 200]);
        $stale = $content->fresh();
        $content->update(['content_id' => ApprovedContent::Bridgerton]);

        try {
            app(SaveContentThumbnail::class)->handle($stale, UploadedFile::fake()->image('poster.jpg'));
            $this->fail('The save should have been rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('uses its thumbnail candidates', $exception->getMessage());
        }

        $this->assertNull($content->fresh()->thumbnail_file);
        $this->assertFileDoesNotExist($this->thumbnailPath('200.jpg'));
        $this->assertFileDoesNotExist(app(MediaAssetCatalogCsv::class)->path());
    }

    public function test_catalog_shows_the_thumbnail_and_flags_content_without_one(): void
    {
        MediaAsset::factory()->content()->create(['vimeo_video_id' => 200, 'title' => 'With poster', 'thumbnail_file' => '200.jpg']);
        MediaAsset::factory()->content()->create(['vimeo_video_id' => 300, 'title' => 'Without poster']);

        $this->get(route('dev.catalog.index'))
            ->assertOk()
            ->assertSee('http://vite.test:5173/resources/images/content-thumbnails/200.jpg', false)
            ->assertSee('Upload the thumbnail for Without poster');
    }

    private function thumbnailPath(string $file): string
    {
        return app(MediaAssetCatalogCsv::class)->thumbnailPath($file);
    }

    private function csvThumbnail(int $vimeoVideoId): ?string
    {
        return collect(app(MediaAssetCatalogCsv::class)->read())->firstWhere('vimeo_video_id', $vimeoVideoId)['thumbnail_file'];
    }
}
