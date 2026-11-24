<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

use App\Models\MediaAsset;
use App\Models\MediaSource;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class RefreshVimeoPlaybackCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_renews_missing_and_due_sources_but_leaves_fresh_and_removed_assets_alone(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 18)->setTime(16, 0));
        config(['services.vimeo.access_token' => 'test-token']);
        $nearExpiry = $this->source(100, now()->addMinutes(90));
        $unknown = $this->source(200, null);
        $unknown->updated_at = now()->subHours(7);
        $unknown->save();
        $fresh = $this->source(300, now()->addHours(3));
        $recentUnknown = $this->source(350, null);
        $missingSource = MediaAsset::factory()->create(['vimeo_video_id' => 400, 'title' => 'First Look']);
        MediaAsset::factory()->create(['vimeo_video_id' => 450, 'title' => 'Still Encoding']);
        MediaAsset::factory()->create(['vimeo_video_id' => 500, 'is_missing_from_vimeo' => true]);
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/videos?*' => Http::response(['data' => [
                ['uri' => '/videos/100', 'play' => [
                    'hls' => ['link' => 'https://player.vimeo.com/new.m3u8', 'link_expiration_time' => '2026-11-19T13:00:00-03:00'],
                    'progressive' => [['height' => 720, 'link' => 'https://player.vimeo.com/new.mp4', 'link_expiration_time' => '2026-11-19T17:00:00Z']],
                ]],
                ['uri' => '/videos/200', 'play' => ['hls' => ['link' => $unknown->url]]],
                ['uri' => '/videos/400', 'play' => ['hls' => ['link' => 'https://player.vimeo.com/first.m3u8']]],
                ['uri' => '/videos/450', 'status' => 'transcoding'],
            ]]),
        ]);

        $this->artisan('media:refresh-playback')
            ->expectsOutputToContain('": HLS expires 2026-11-19 16:00:00 UTC, MP4 expires 2026-11-19 17:00:00 UTC.')
            ->expectsOutput('[2026-11-18 16:00:00 UTC] Refreshed 400 "First Look": HLS expiry not reported.')
            ->expectsOutput('[2026-11-18 16:00:00 UTC] Skipped 450 "Still Encoding": no playable links yet (Vimeo status: transcoding).')
            ->expectsOutput('[2026-11-18 16:00:00 UTC] Refreshed playback links for 3 Vimeo videos (1 skipped).')
            ->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'uris=%2Fvideos%2F100%2C%2Fvideos%2F200%2C%2Fvideos%2F400%2C%2Fvideos%2F450&'));
        $this->assertSame('https://player.vimeo.com/new.m3u8', $nearExpiry->fresh()->url);
        $this->assertSame('2026-11-19 16:00:00', $nearExpiry->fresh()->expires_at->toDateTimeString());
        $this->assertDatabaseHas('media_sources', ['source_key' => 'mp4', 'expires_at' => '2026-11-19 17:00:00']);
        $this->assertSame('https://player.vimeo.com/first.m3u8', $missingSource->sources()->sole()->url);
        $this->assertNull($unknown->fresh()->expires_at);
        $this->assertTrue($unknown->fresh()->updated_at->equalTo(now()));
        $this->assertSame($fresh->url, $fresh->fresh()->url);
        $this->assertSame($recentUnknown->url, $recentUnknown->fresh()->url);
    }

    public function test_reports_unavailable_playback_without_overwriting_existing_links(): void
    {
        config(['services.vimeo.access_token' => 'test-token']);
        $source = $this->source(100, now()->addHour());
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/videos?*' => Http::response(['data' => [['uri' => '/videos/100', 'status' => 'available']]]),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Vimeo did not return playable sources for video(s): 100.');

        try {
            $this->artisan('media:refresh-playback')->run();
        } finally {
            $this->assertSame($source->url, $source->fresh()->url);
        }
    }

    public function test_scheduled_renewal_skips_intervening_hours_and_runs_at_the_twelfth_hour(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 18)->setTime(16, 0, 20));
        config(['services.vimeo.access_token' => 'test-token', 'cache.default' => 'database']);
        $source = $this->source(100, now()->addHours(13));
        Http::preventStrayRequests();
        Http::fakeSequence('api.vimeo.com/videos?*')
            ->push(['data' => [['uri' => '/videos/100', 'play' => ['hls' => [
                'link' => 'https://player.vimeo.com/first-renewal.m3u8',
                'link_expiration_time' => '2026-11-19T16:00:20Z',
            ]]]]])
            ->push(['data' => [['uri' => '/videos/100', 'play' => ['hls' => [
                'link' => 'https://player.vimeo.com/second-renewal.m3u8',
                'link_expiration_time' => '2026-11-20T04:00:00Z',
            ]]]]]);

        $this->artisan('media:refresh-playback', ['--scheduled' => true])
            ->expectsOutput('[2026-11-18 16:00:20 UTC] Refreshed playback links for 1 Vimeo videos (0 skipped).')->assertSuccessful();

        $this->travelTo(now()->setDate(2026, 11, 19)->setTime(3, 0));
        $this->artisan('media:refresh-playback', ['--scheduled' => true])
            ->expectsOutput('[2026-11-19 03:00:00 UTC] Playback renewal is not due until 2026-11-19 04:00:00 UTC.')->assertSuccessful();

        Http::assertSentCount(1);
        $this->assertSame('https://player.vimeo.com/first-renewal.m3u8', $source->fresh()->url);

        $this->travel(1)->hour();
        $this->artisan('media:refresh-playback', ['--scheduled' => true])
            ->expectsOutput('[2026-11-19 04:00:00 UTC] Refreshed playback links for 1 Vimeo videos (0 skipped).')->assertSuccessful();

        Http::assertSentCount(2);
        $this->assertSame('https://player.vimeo.com/second-renewal.m3u8', $source->fresh()->url);
    }

    public function test_scheduled_renewal_retries_each_hour_until_vimeo_recovers(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 18)->setTime(16, 0));
        config(['services.vimeo.access_token' => 'test-token']);
        $source = $this->source(100, now()->addHours(6));
        Http::preventStrayRequests();
        Http::fakeSequence('api.vimeo.com/videos?*')
            ->pushStatus(429)
            ->push(['data' => []])
            ->push(['data' => [['uri' => '/videos/100', 'play' => ['hls' => [
                'link' => 'https://player.vimeo.com/recovered.m3u8',
                'link_expiration_time' => '2026-11-19T18:00:00Z',
            ]]]]]);
        $kernel = $this->app->make(Kernel::class);
        $output = new BufferedOutput;
        $run = fn (): int => $kernel->handle(
            new ArrayInput(['command' => 'media:refresh-playback', '--scheduled' => true]),
            $output,
        );

        $this->assertSame(1, $run());
        $this->assertStringContainsString('[2026-11-18 16:00:00 UTC] Playback renewal failed after 0 refreshed, 0 skipped, 0 failed:', $output->fetch());
        $this->travel(1)->hour();
        $this->assertSame(1, $run());
        $this->assertStringContainsString('[2026-11-18 17:00:00 UTC] Failed 100 "', $output->fetch());
        $this->assertSame($source->url, $source->fresh()->url);

        $this->travel(1)->hour();
        $this->assertSame(0, $run());
        $this->assertSame('https://player.vimeo.com/recovered.m3u8', $source->fresh()->url);

        $this->travel(1)->hour();
        $this->assertSame(0, $run());
        Http::assertSentCount(3);
    }

    private function source(int $vimeoId, ?\DateTimeInterface $expiresAt): MediaSource
    {
        return MediaAsset::factory()->create(['vimeo_video_id' => $vimeoId])->sources()->create([
            'source_key' => 'hls',
            'url' => 'https://player.vimeo.com/old.m3u8',
            'mime_type' => 'application/x-mpegURL',
            'resolution' => 'adaptive',
            'is_default' => true,
            'sort_order' => 10,
            'expires_at' => $expiresAt,
        ]);
    }
}
