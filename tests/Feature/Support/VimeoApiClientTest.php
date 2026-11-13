<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Support\VimeoApiClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class VimeoApiClientTest extends TestCase
{
    public function test_returns_json_from_an_authenticated_vimeo_request(): void
    {
        config(['services.vimeo.access_token' => 'test-token']);
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/videos/123*' => Http::response(['uri' => '/videos/123'], 200),
        ]);

        $video = app(VimeoApiClient::class)->get('/videos/123', ['page' => 2]);

        $this->assertSame(['uri' => '/videos/123'], $video);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://api.vimeo.com/videos/123?page=2'
            && $request->hasHeader('Authorization', 'bearer test-token')
            && $request->hasHeader('Accept', 'application/vnd.vimeo.*+json;version=3.4'));
        Http::assertSentCount(1);
    }

    public function test_accepts_absolute_vimeo_pagination_urls(): void
    {
        config(['services.vimeo.access_token' => 'test-token']);
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/videos/123*' => Http::response(['uri' => '/videos/123'], 200),
        ]);

        $video = app(VimeoApiClient::class)->get('https://api.vimeo.com/videos/123?page=3');

        $this->assertSame(['uri' => '/videos/123'], $video);
        Http::assertSentCount(1);
        $request = Http::recorded()->first()[0];
        $this->assertSame('https://api.vimeo.com/videos/123?page=3', $request->url());
    }

    public function test_missing_token_fails_without_sending_a_request(): void
    {
        config(['services.vimeo.access_token' => null]);
        Http::preventStrayRequests();

        try {
            app(VimeoApiClient::class)->get('/videos/123');
            $this->fail('A missing Vimeo token must stop the request.');
        } catch (RuntimeException $exception) {
            $this->assertSame('VIMEO_ACCESS_TOKEN is not set.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_a_client_error_fails_without_retrying(): void
    {
        config(['services.vimeo.access_token' => 'test-token']);
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/videos/123' => Http::response(['error' => 'Unauthorized'], 401),
        ]);

        try {
            app(VimeoApiClient::class)->get('/videos/123');
            $this->fail('A Vimeo client error must be reported.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Vimeo API request failed', $exception->getMessage());
            $this->assertStringNotContainsString('test-token', $exception->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_a_non_vimeo_absolute_url_is_rejected_before_sending_the_token(): void
    {
        config(['services.vimeo.access_token' => 'test-token']);
        Http::preventStrayRequests();

        try {
            app(VimeoApiClient::class)->get('https://example.test/collect');
            $this->fail('A request to another host must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Vimeo API paths must be relative or use HTTPS on api.vimeo.com.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_a_server_error_is_retried_before_returning_success(): void
    {
        config(['services.vimeo.access_token' => 'test-token']);
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/videos/123' => Http::sequence()
                ->push(['error' => 'Temporary failure'], 503)
                ->push(['uri' => '/videos/123'], 200),
        ]);

        $video = app(VimeoApiClient::class)->get('/videos/123');

        $this->assertSame(['uri' => '/videos/123'], $video);
        Http::assertSentCount(2);
    }

    public function test_a_connection_failure_is_retried_before_returning_success(): void
    {
        config(['services.vimeo.access_token' => 'test-token']);
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/videos/123' => Http::sequence()
                ->pushFailedConnection()
                ->push(['uri' => '/videos/123'], 200),
        ]);

        $video = app(VimeoApiClient::class)->get('/videos/123');

        $this->assertSame(['uri' => '/videos/123'], $video);
        Http::assertSentCount(2);
    }
}
