<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Foundation\ViteException;
use Illuminate\Support\Facades\Vite;

final class StudyImage
{
    public const string PauseCreatives = 'pause-creatives';

    public const string ContentThumbnails = 'content-thumbnails';

    public static function url(string $collection, string $file): string
    {
        try {
            return Vite::asset("resources/images/{$collection}/{$file}");
        } catch (ViteException) {
            return route('study-images.show', ['collection' => $collection, 'file' => $file]);
        }
    }

    public static function sourcePath(string $collection, string $file): ?string
    {
        $directory = match ($collection) {
            self::PauseCreatives => config('dev.pause_creative_image_path'),
            self::ContentThumbnails => config('dev.content_thumbnail_path'),
            default => null,
        };
        $extensions = implode('|', SeedImage::Extensions);
        $thumbnailName = ContentThumbnailCsv::FileNamePattern;
        $name = $collection === self::ContentThumbnails ? "(?:{$thumbnailName}/)?{$thumbnailName}" : '[A-Za-z0-9_-]{1,32}';

        if (! is_string($directory) || preg_match("~\\A{$name}\\.(?:{$extensions})\\z~", $file) !== 1) {
            return null;
        }

        $root = realpath($directory);
        if ($root === false) {
            return null;
        }

        $path = realpath($root.'/'.$file);

        return $path !== false && str_starts_with($path, $root.'/') && is_file($path) && is_readable($path)
            ? $path
            : null;
    }
}
