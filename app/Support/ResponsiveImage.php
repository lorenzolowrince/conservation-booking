<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Turns an uploaded photo into a set of WebP files at fixed widths on the
 * public disk, so pages can serve a srcset instead of the original upload.
 *
 * An image is identified by its "key" (e.g. "areas/dvca/9f3c…"); the files
 * are "{key}-640.webp", "{key}-1280.webp" and "{key}-1920.webp". Uses GD only,
 * which supports WebP locally and on Hostinger, so no extra package.
 */
class ResponsiveImage
{
    public const WIDTHS = [640, 1280, 1920];

    /** Smallest width accepted at upload, so the 1280 file is never upscaled. */
    public const MIN_WIDTH = 1280;

    private const QUALITY = 78;

    /**
     * @return array{key: string, width: int, height: int} original aspect is kept
     */
    public static function store(UploadedFile $file, string $directory): array
    {
        $source = self::load($file->getRealPath());
        $source = self::orient($source, $file->getRealPath());

        $width = imagesx($source);
        $height = imagesy($source);
        $key = trim($directory, '/').'/'.Str::lower(Str::random(16));
        $disk = Storage::disk('public');

        foreach (self::WIDTHS as $target) {
            $w = min($target, $width);
            $h = (int) round($height * $w / $width);

            $resized = imagecreatetruecolor($w, $h);
            imagecopyresampled($resized, $source, 0, 0, 0, 0, $w, $h, $width, $height);

            ob_start();
            imagewebp($resized, null, self::QUALITY);
            $disk->put("{$key}-{$target}.webp", ob_get_clean());
            imagedestroy($resized);
        }

        imagedestroy($source);

        return ['key' => $key, 'width' => $width, 'height' => $height];
    }

    public static function delete(?string $key): void
    {
        if (! self::isKey($key)) {
            return;
        }

        Storage::disk('public')->delete(array_map(fn ($w) => "{$key}-{$w}.webp", self::WIDTHS));
    }

    /** True for keys made by store() (not, e.g., a hand-placed "areas/dvca.jpg"). */
    public static function isKey(?string $key): bool
    {
        return $key !== null && $key !== '' && ! preg_match('/\.[a-z0-9]{2,4}$/i', $key);
    }

    public static function exists(string $key): bool
    {
        return Storage::disk('public')->exists("{$key}-1280.webp");
    }

    public static function url(string $key, int $width = 1280): string
    {
        return Storage::disk('public')->url("{$key}-{$width}.webp");
    }

    public static function srcset(string $key): string
    {
        return collect(self::WIDTHS)->map(fn ($w) => self::url($key, $w)." {$w}w")->implode(', ');
    }

    private static function load(string $path): \GdImage
    {
        $info = @getimagesize($path);
        $image = match ($info[2] ?? null) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false,
        };

        if (! $image) {
            throw new RuntimeException('Unsupported or unreadable image.');
        }

        // PNGs may be palette-based; resampling needs true colour.
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        return $image;
    }

    /** Apply the camera's EXIF rotation so phone photos aren't sideways. */
    private static function orient(\GdImage $image, string $path): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = (@exif_read_data($path) ?: [])['Orientation'] ?? 1;

        $rotated = match ((int) $orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => null,
        };

        if ($rotated) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }
}
