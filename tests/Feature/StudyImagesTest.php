<?php

namespace Tests\Feature;

use App\ApprovedContent;
use App\Models\ContentThumbnail;
use App\Models\MediaAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class StudyImagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_pause_creative_displays_without_rebuilding_vite(): void
    {
        $this->useBuiltViteWithoutStudyImages();

        $this->post(route('dev.pause-creatives.store'), [
            'key' => '_new-creative',
            'label' => 'New pause creative',
            'fill_color' => '#091125',
            'image' => UploadedFile::fake()->image('creative.png', 600, 500),
        ])->assertRedirect(route('dev.pause-creatives.index'));

        $url = route('study-images.show', ['collection' => 'pause-creatives', 'file' => '_new-creative.png']);
        $this->get(route('dev.pause-creatives.index'))->assertOk()->assertSee($url);

        $response = $this->get($url)->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
        $this->assertSame(
            File::get($this->seedDataPath.'/pause-creatives/_new-creative.png'),
            File::get($response->baseResponse->getFile()->getPathname()),
        );
    }

    public function test_catalog_displays_new_candidate_and_standalone_thumbnails_without_rebuilding_vite(): void
    {
        $this->useBuiltViteWithoutStudyImages();
        $asset = MediaAsset::factory()->content()->create(['vimeo_video_id' => 200]);
        $this->post(route('dev.catalog.thumbnail.store', $asset), [
            'thumbnail' => UploadedFile::fake()->image('poster.jpg', 1000, 1500),
        ])->assertRedirect();
        $this->post(route('dev.catalog.content-thumbnails.store', ApprovedContent::Bridgerton), [
            'thumbnail' => UploadedFile::fake()->image('candidate.jpg', 1000, 1500),
        ])->assertRedirect();

        $standaloneUrl = route('study-images.show', ['collection' => 'content-thumbnails', 'file' => '200.jpg']);
        $candidateUrl = route('study-images.show', ['collection' => 'content-thumbnails', 'file' => ContentThumbnail::query()->sole()->file]);

        $this->get(route('dev.catalog.index'))->assertOk()->assertSee($standaloneUrl)->assertSee($candidateUrl);
        $this->get($standaloneUrl)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get($candidateUrl)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_image_fallback_only_serves_images_inside_the_requested_collection(): void
    {
        $directory = $this->seedDataPath.'/pause-creatives';
        File::ensureDirectoryExists($directory);
        File::put($directory.'/not-an-image.png', 'plain text');
        $image = UploadedFile::fake()->image('outside.png');
        File::copy((string) $image->getRealPath(), $this->seedDataPath.'/outside.png');
        symlink($this->seedDataPath.'/outside.png', $directory.'/linked.png');

        foreach (['missing.png', '../outside.png', 'linked.png', 'not-an-image.png', ['outside.png']] as $file) {
            $this->get(route('study-images.show', ['collection' => 'pause-creatives', 'file' => $file]))->assertNotFound();
        }

        $this->get('/study-images/unknown?file=outside.png')->assertNotFound();
    }

    private function useBuiltViteWithoutStudyImages(): void
    {
        $this->app->usePublicPath($this->seedDataPath.'/public');
        File::delete(Vite::hotFile());
        File::ensureDirectoryExists(public_path('build'));
        File::put(public_path('build/manifest.json'), json_encode([
            'resources/css/app.css' => ['file' => 'assets/app.css', 'src' => 'resources/css/app.css', 'isEntry' => true],
            'resources/js/app.js' => ['file' => 'assets/app.js', 'src' => 'resources/js/app.js', 'isEntry' => true],
        ], JSON_THROW_ON_ERROR));
    }
}
