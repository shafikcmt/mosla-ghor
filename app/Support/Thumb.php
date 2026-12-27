<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Small copies of uploaded images for cards and thumbnails, so phones don't download
 * 1600px originals for a 200px box. url() returns the small copy when it exists, otherwise
 * the original; missing copies are made after the response is sent (a few per request), so
 * no visitor waits. If GD can't handle WebP nothing is generated and originals keep working.
 */
class Thumb
{
    public const WIDTHS = [160, 480, 800];
    private const PER_REQUEST = 6;

    /** @var array<string, array{0: string, 1: int, 2: string}> */
    private static array $missing = [];
    private static bool $hooked = false;

    public static function url(?string $path, int $width): ?string
    {
        $original = ProductMedia::url($path);
        $source = self::source($path);
        if (! $source || ! in_array($width, self::WIDTHS, true)) {
            return $original;
        }
        $thumb = 'thumbs/'.$width.'/'.preg_replace('/\.[a-z0-9]+$/i', '', $source).'.webp';
        if (is_file(Storage::disk('public')->path($thumb))) {
            return asset('storage/'.$thumb);
        }
        self::queue($source, $width, $thumb);

        return $original;
    }

    /** srcset for a large image; null when no small copy exists yet. */
    public static function srcset(?string $path, int $width = 800, int $originalWidth = 1600): ?string
    {
        $small = self::url($path, $width);
        $original = ProductMedia::url($path);

        return $small && $small !== $original ? "{$small} {$width}w, {$original} {$originalWidth}w" : null;
    }

    /** Make the copies this page asked for. Never throws. */
    public static function flush(int $limit = self::PER_REQUEST): int
    {
        $made = 0;
        $jobs = self::$missing;
        self::$missing = [];
        foreach ($jobs as [$source, $width, $thumb]) {
            if ($made >= $limit) {
                break;
            }
            try {
                $disk = Storage::disk('public');
                $key = 'thumb-try:'.md5($thumb);
                // Cache::add: one worker at a time, and no endless retries of an image GD can't shrink.
                if ($disk->exists($thumb) || ! $disk->exists($source) || ! Cache::add($key, 1, 86400)) {
                    continue;
                }
                $made++;
                $result = ImageOptimizer::optimize($disk->path($source), ['max' => $width, 'quality' => 78, 'format' => 'webp', 'crop' => null], 'thumb');
                if ($result && $result['ext'] === 'webp') {
                    // Write then rename, so a visitor never gets a half-written file.
                    $disk->put($thumb.'.tmp', $result['bytes']) && $disk->move($thumb.'.tmp', $thumb);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $made;
    }

    private static function queue(string $source, int $width, string $thumb): void
    {
        if (! ImageOptimizer::webpSupported()) {
            return;
        }
        self::$missing[$thumb] = [$source, $width, $thumb];
        if (! self::$hooked) {
            self::$hooked = true;
            app()->terminating(function () {
                self::$hooked = false;
                self::flush();
            });
        }
    }

    /** Path inside the public disk, only for our own uploaded raster images. */
    private static function source(?string $path): ?string
    {
        $path = preg_replace('~^storage/~', '', ltrim(str_replace('\\', '/', (string) $path), '/'));

        return preg_match('~^(?!thumbs/)[a-zA-Z0-9_-]+(/[a-zA-Z0-9_-]+)*/[a-zA-Z0-9._-]+\.(jpe?g|png|webp)$~Di', $path) && ! str_contains($path, '..') ? $path : null;
    }
}
