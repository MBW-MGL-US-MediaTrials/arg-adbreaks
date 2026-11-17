<?php

declare(strict_types=1);

namespace Tests\Feature\Dev;

use App\ApprovedContent;
use App\Models\ContentThumbnail;
use App\Models\MediaAsset;
use App\Support\ContentThumbnailCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class ContentThumbnailCandidateTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_upload_adds_a_candidate_and_assigns_it_in_place_of_the_previous_one(): void
    {
        $previous = $this->candidate(ApprovedContent::Bridgerton, 'bridgerton/tmdb-one.jpg', assigned: true);

        $this->post(route('dev.catalog.content-thumbnails.store', ApprovedContent::Bridgerton), [
            'thumbnail' => UploadedFile::fake()->image('poster.png', 1000, 1500),
        ])->assertRedirect();

        $uploaded = ContentThumbnail::query()->whereKeyNot($previous->getKey())->sole();
        $this->assertMatchesRegularExpression('#^bridgerton/upload-\d{8}T\d{6}Z-[0-9a-f]{6}\.png$#', $uploaded->file);
        $this->assertTrue($uploaded->is_assigned);
        $this->assertFalse($previous->fresh()->is_assigned);
        $this->assertFileExists($this->imagePath($uploaded->file));
        $this->assertSame([
            'bridgerton/tmdb-one.jpg' => false,
            $uploaded->file => true,
        ], $this->csvAssignments());
    }

    public function test_assigning_a_candidate_unassigns_the_other_only_for_that_content(): void
    {
        $assigned = $this->candidate(ApprovedContent::Bridgerton, 'bridgerton/tmdb-one.jpg', assigned: true);
        $other = $this->candidate(ApprovedContent::Bridgerton, 'bridgerton/tmdb-two.jpg');
        $this->candidate(ApprovedContent::VirginRiver, 'virgin_river/tmdb-three.jpg', assigned: true);

        $this->from(route('dev.catalog.index', ['kind' => 'content']))
            ->patch(route('dev.catalog.content-thumbnails.assign', $other))
            ->assertRedirect(route('dev.catalog.index', ['kind' => 'content']).'#thumbnails-bridgerton')
            ->assertSessionHas('contentThumbnailStatus', ['content_id' => 'bridgerton', 'message' => 'Assigned the selected thumbnail to Bridgerton.']);

        $this->assertFalse($assigned->fresh()->is_assigned);
        $this->assertTrue($other->fresh()->is_assigned);
        $this->assertSame([
            'bridgerton/tmdb-one.jpg' => false,
            'bridgerton/tmdb-two.jpg' => true,
            'virgin_river/tmdb-three.jpg' => true,
        ], $this->csvAssignments());
    }

    public function test_the_assigned_thumbnail_cannot_be_removed(): void
    {
        $assigned = $this->candidate(ApprovedContent::Bridgerton, 'bridgerton/tmdb-one.jpg', assigned: true);

        $this->delete(route('dev.catalog.content-thumbnails.destroy', $assigned))
            ->assertRedirect()
            ->assertSessionHasErrors(['thumbnail' => 'The assigned thumbnail cannot be removed. Assign another one first.'], null, 'contentThumbnail-bridgerton');

        $this->assertModelExists($assigned);
        $this->assertFileExists($this->imagePath('bridgerton/tmdb-one.jpg'));
    }

    public function test_removing_a_candidate_deletes_its_row_csv_entry_and_image(): void
    {
        $this->candidate(ApprovedContent::Bridgerton, 'bridgerton/tmdb-one.jpg', assigned: true);
        $other = $this->candidate(ApprovedContent::Bridgerton, 'bridgerton/tmdb-two.jpg');

        $this->delete(route('dev.catalog.content-thumbnails.destroy', $other))->assertRedirect();

        $this->assertModelMissing($other);
        $this->assertFileDoesNotExist($this->imagePath('bridgerton/tmdb-two.jpg'));
        $this->assertSame(['bridgerton/tmdb-one.jpg' => true], $this->csvAssignments());
    }

    public function test_a_failed_csv_save_keeps_the_previous_assignment_and_leaves_no_image(): void
    {
        $previous = $this->candidate(ApprovedContent::Bridgerton, 'bridgerton/tmdb-one.jpg', assigned: true);
        $csvBefore = File::get(app(ContentThumbnailCsv::class)->path());
        $this->partialMock(ContentThumbnailCsv::class, function (MockInterface $mock): void {
            $mock->shouldReceive('write')->once()->andThrow(new RuntimeException('Cannot write seed CSV.'));
        });

        $this->post(route('dev.catalog.content-thumbnails.store', ApprovedContent::Bridgerton), [
            'thumbnail' => UploadedFile::fake()->image('poster.jpg'),
        ])->assertInternalServerError();

        $this->assertSame(1, ContentThumbnail::query()->count());
        $this->assertTrue($previous->fresh()->is_assigned);
        $this->assertSame($csvBefore, File::get(app(ContentThumbnailCsv::class)->path()));
        $this->assertSame(['tmdb-one.jpg'], array_map('basename', glob($this->imagePath('bridgerton/*'))));
    }

    public function test_a_non_image_is_rejected_into_the_content_error_bag(): void
    {
        $this->post(route('dev.catalog.content-thumbnails.store', ApprovedContent::Bridgerton), [
            'thumbnail' => UploadedFile::fake()->create('poster.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('thumbnail', null, 'contentThumbnail-bridgerton');

        $this->assertDatabaseCount('content_thumbnails', 0);
    }

    public function test_an_unknown_content_id_is_not_found(): void
    {
        $this->post('/dev/catalog/content/not_approved/thumbnails', [
            'thumbnail' => UploadedFile::fake()->image('poster.jpg'),
        ])->assertNotFound();
    }

    public function test_approved_content_uses_its_assigned_candidate_and_rejects_the_per_row_upload(): void
    {
        $content = MediaAsset::factory()->content()->create(['content_id' => ApprovedContent::Bridgerton, 'thumbnail_file' => null]);
        $this->candidate(ApprovedContent::Bridgerton, 'bridgerton/tmdb-one.jpg');
        $this->candidate(ApprovedContent::Bridgerton, 'bridgerton/tmdb-two.jpg', assigned: true);

        $this->assertSame('http://vite.test:5173/resources/images/content-thumbnails/bridgerton/tmdb-two.jpg', $content->thumbnailUrl());

        $this->post(route('dev.catalog.thumbnail.store', $content), ['thumbnail' => UploadedFile::fake()->image('poster.jpg')])
            ->assertSessionHasErrors(['thumbnail' => 'Approved Content uses its thumbnail candidates.'], null, "thumbnail{$content->id}");
        $this->assertNull($content->fresh()->thumbnail_file);
    }

    public function test_catalog_lists_every_approved_content_with_its_candidates(): void
    {
        MediaAsset::factory()->content()->create(['content_id' => ApprovedContent::Bridgerton, 'title' => 'Bridgerton S1E1']);
        $this->candidate(ApprovedContent::Bridgerton, 'bridgerton/tmdb-one.jpg', assigned: true);
        $other = $this->candidate(ApprovedContent::Bridgerton, 'bridgerton/tmdb-two.jpg');

        $this->get(route('dev.catalog.index'))
            ->assertOk()
            ->assertSeeInOrder(['Bridgerton S1E1', 'content-thumbnails/bridgerton/tmdb-one.jpg', 'Assigned', route('dev.catalog.content-thumbnails.assign', $other)], false)
            ->assertSee('alt="Bridgerton candidate 1 of 2 (tmdb-one.jpg)"', false)
            ->assertSeeInOrder(['Assign', 'Bridgerton candidate 2 of 2 (tmdb-two.jpg)', 'Remove', 'Bridgerton candidate 2 of 2 (tmdb-two.jpg)'])
            ->assertSee('Upload and assign a thumbnail for Fool Me Once')
            ->assertSee('Not on Vimeo yet');
    }

    private function candidate(ApprovedContent $content, string $file, bool $assigned = false): ContentThumbnail
    {
        File::ensureDirectoryExists(dirname($this->imagePath($file)));
        File::put($this->imagePath($file), 'image');
        $thumbnail = ContentThumbnail::factory()->forContent($content)->create(['file' => $file, 'is_assigned' => $assigned]);
        app(ContentThumbnailCsv::class)->write();

        return $thumbnail;
    }

    private function imagePath(string $file): string
    {
        return app(ContentThumbnailCsv::class)->imagePath($file);
    }

    /**
     * @return array<string, bool>
     */
    private function csvAssignments(): array
    {
        return collect(app(ContentThumbnailCsv::class)->read())->mapWithKeys(fn (array $row): array => [$row['file'] => $row['is_assigned']])->all();
    }
}
