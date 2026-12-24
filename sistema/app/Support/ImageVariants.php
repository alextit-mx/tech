<?php

namespace App\Support;

use GdImage;
use Illuminate\Support\Facades\Storage;

class ImageVariants
{
    public const WIDTHS = [400, 800];

    public static function path(string $original, int $width): string
    {
        return $original.'.'.$width.'w.webp';
    }

    public static function pending(string $path): bool
    {
        $disk = Storage::disk('uploads');

        return $disk->exists($path) && collect(self::WIDTHS)->contains(fn ($width) => ! $disk->exists(self::path($path, $width)));
    }

    /** No amplía originales pequeños; el descriptor srcset usa el ancho real. */
    public static function generate(string $path): bool
    {
        if (! function_exists('imagewebp') || WebpImage::$webp === false || ! self::pending($path)) {
            return false;
        }
        $disk = Storage::disk('uploads');
        $file = $disk->path($path);
        $size = @getimagesize($file);
        // Evita decodificar fotos que excedan la memoria del hosting.
        $memoryLimit = (int) ini_parse_quantity(ini_get('memory_limit'));
        if (! $size || $size[0] * $size[1] > 20_000_000 || ($memoryLimit > 0 && memory_get_usage(true) + $size[0] * $size[1] * 6 + 24 * 1024 * 1024 > $memoryLimit)) {
            return false;
        }
        $image = @imagecreatefromstring($disk->get($path));
        if (! $image instanceof GdImage) {
            return false;
        }
        try {
            foreach (self::WIDTHS as $width) {
                $variant = self::path($path, $width);
                if ($disk->exists($variant)) {
                    continue;
                }
                $w = min($width, imagesx($image));
                $h = max(1, (int) round(imagesy($image) * $w / imagesx($image)));
                $out = imagecreatetruecolor($w, $h);
                imagealphablending($out, false);
                imagesavealpha($out, true);
                imagecopyresampled($out, $image, 0, 0, 0, 0, $w, $h, imagesx($image), imagesy($image));
                ob_start();
                try {
                    $encoded = imagewebp($out, null, 82);
                    $bytes = (string) ob_get_contents();
                } finally {
                    ob_end_clean();
                    imagedestroy($out);
                }
                if (! $encoded || ! $disk->put($variant, $bytes)) {
                    return false;
                }
            }
        } finally {
            imagedestroy($image);
        }

        return true;
    }

    public static function srcset(string $url): string
    {
        $urlPath = parse_url($url, PHP_URL_PATH) ?: '';
        $prefix = str_starts_with($urlPath, '/uploads/') ? '/uploads/' : rtrim(parse_url(Storage::disk('uploads')->url(''), PHP_URL_PATH) ?: '', '/').'/';
        if (! str_starts_with($urlPath, $prefix) || str_contains($urlPath, '..')) {
            return '';
        }
        $path = substr($urlPath, strlen($prefix));
        $disk = Storage::disk('uploads');
        $sources = [];
        foreach (self::WIDTHS as $width) {
            $variant = self::path($path, $width);
            if ($disk->exists($variant) && ($size = @getimagesize($disk->path($variant)))) {
                $sources[$size[0]] = strtok($url, '?').'.'.$width.'w.webp '.$size[0].'w';
            }
        }
        if ($sources && $disk->exists($path) && ($size = @getimagesize($disk->path($path)))) {
            $sources[$size[0]] = $url.' '.$size[0].'w';
        }
        ksort($sources);

        return implode(', ', $sources);
    }

    public static function delete(string $path): void
    {
        Storage::disk('uploads')->delete(array_merge([$path], array_map(fn ($width) => self::path($path, $width), self::WIDTHS)));
    }
}
