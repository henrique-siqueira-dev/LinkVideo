<?php

namespace App\Support;

use GdImage;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CoverImage
{
    private const MAX_WIDTH = 1080;

    private const LIGHT_BYTES = 250 * 1024;

    private const MAX_PIXELS = 16_000_000;

    private const DIRECTORY = 'covers/otimizadas';

    public static function path(string $coverPath): string
    {
        $disk = Storage::disk('local');
        $optimized = static::optimizedPath($coverPath);

        if ($disk->exists($optimized)) {
            return $optimized;
        }

        if (! function_exists('imagecreatefromstring') || ! $disk->exists($coverPath)) {
            return $coverPath;
        }

        try {
            $image = static::resized($disk->path($coverPath));
            if (! $image) {
                return $coverPath;
            }
            $disk->makeDirectory(self::DIRECTORY);
            imagejpeg($image, $disk->path($optimized), 80);

            return $optimized;
        } catch (Throwable $e) {
            report($e);

            return $coverPath;
        }
    }

    public static function forget(?string $coverPath): void
    {
        if ($coverPath) {
            Storage::disk('local')->delete(static::optimizedPath($coverPath));
        }
    }

    public static function placeholder(): Response
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 90 160"><rect width="90" height="160" fill="#14141b"/><path d="M38 68v24l20-12z" fill="#383846"/></svg>';

        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'no-store']);
    }

    private static function optimizedPath(string $coverPath): string
    {
        return self::DIRECTORY.'/'.pathinfo($coverPath, PATHINFO_FILENAME).'.jpg';
    }

    private static function resized(string $file): ?GdImage
    {
        $info = @getimagesize($file);
        if (! $info || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }
        [$width, $height] = $info;
        $isJpeg = $info[2] === IMAGETYPE_JPEG;

        if ($width <= self::MAX_WIDTH && filesize($file) <= self::LIGHT_BYTES) {
            return null;
        }

        $orientation = 1;
        if ($isJpeg) {
            if (! function_exists('exif_read_data')) {
                return null;
            }
            $orientation = (int) (@exif_read_data($file)['Orientation'] ?? 1);
        }

        $source = @imagecreatefromstring((string) file_get_contents($file));
        if (! $source) {
            return null;
        }

        $source = match ($orientation) {
            3 => imagerotate($source, 180, 0),
            6 => imagerotate($source, -90, 0),
            8 => imagerotate($source, 90, 0),
            default => $source,
        };
        $width = imagesx($source);
        $height = imagesy($source);

        $targetWidth = min($width, self::MAX_WIDTH);
        $targetHeight = (int) round($height * $targetWidth / $width);

        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($target, 0, 0, imagecolorallocate($target, 11, 11, 16));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        return $target;
    }
}
