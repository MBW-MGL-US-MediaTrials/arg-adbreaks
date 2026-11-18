<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

class VimeoApiClient
{
    private const string ApiUrl = 'https://api.vimeo.com';

    public const int PlaybackBatchSize = 50;

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    public function playbackBatch(array $ids): array
    {
        $uris = array_combine(array_map(fn (int $id): string => "/videos/{$id}", $ids), $ids);
        $response = $this->get('/videos', [
            'uris' => implode(',', array_keys($uris)),
            'per_page' => self::PlaybackBatchSize,
            'fields' => 'uri,status,play',
        ]);

        $data = $response['data'] ?? $response;
        if (! is_array($data) || ! array_is_list($data)) {
            throw new RuntimeException('Vimeo did not return a valid playback batch.');
        }

        $videos = [];
        foreach ($data as $video) {
            $uri = is_array($video) ? ($video['uri'] ?? null) : null;
            if (! is_string($uri) || ! isset($uris[$uri]) || isset($videos[$uris[$uri]])) {
                throw new RuntimeException('Vimeo returned an unexpected video in the playback batch.');
            }

            $videos[$uris[$uri]] = $video;
        }

        return $videos;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function get(string $path, array $query = []): array
    {
        [$path, $query] = $this->endpoint($path, $query);

        return $this->send(fn (): Response => $this->request()
            ->retry(
                2,
                500,
                fn (\Throwable $exception): bool => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException && $exception->response->serverError()),
                throw: false,
            )
            ->get($path, $query));
    }

    /**
     * @param  \Closure(): Response  $request
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    private function send(\Closure $request): array
    {
        try {
            return $request()->throw()->json() ?? [];
        } catch (ConnectionException|RequestException $exception) {
            $reason = $exception instanceof RequestException
                ? 'HTTP '.$exception->response->status()
                : 'connection failed';

            throw new RuntimeException("The Vimeo API request failed: {$reason}.");
        }
    }

    private function request(): PendingRequest
    {
        $accessToken = config('services.vimeo.access_token');

        if (! is_string($accessToken) || $accessToken === '') {
            throw new RuntimeException('VIMEO_ACCESS_TOKEN is not set.');
        }

        return Http::baseUrl(self::ApiUrl)
            ->withToken($accessToken, 'bearer')
            ->accept('application/vnd.vimeo.*+json;version=3.4')
            ->connectTimeout(5)
            ->timeout(20);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{string, array<string, mixed>}
     *
     * @throws InvalidArgumentException
     */
    private function endpoint(string $uri, array $query): array
    {
        $parts = parse_url($uri);

        if ($parts === false) {
            throw new InvalidArgumentException('Vimeo API paths must be relative or use HTTPS on api.vimeo.com.');
        }

        if (isset($parts['scheme']) || isset($parts['host'])) {
            if (strtolower($parts['scheme'] ?? '') !== 'https'
                || strtolower($parts['host'] ?? '') !== 'api.vimeo.com'
                || isset($parts['user'])
                || isset($parts['pass'])
                || isset($parts['port'])
                || isset($parts['fragment'])
                || str_starts_with($parts['path'] ?? '', '//')) {
                throw new InvalidArgumentException('Vimeo API paths must be relative or use HTTPS on api.vimeo.com.');
            }
        } elseif (! str_starts_with($parts['path'] ?? '', '/') || str_starts_with($uri, '//') || isset($parts['fragment'])) {
            throw new InvalidArgumentException('Vimeo API paths must be relative or use HTTPS on api.vimeo.com.');
        }

        parse_str($parts['query'] ?? '', $uriQuery);

        return [$parts['path'] ?? '/', array_merge($uriQuery, $query)];
    }
}
