<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CatalogThumbnail
{
    public const MAX_WIDTH = 640;

    public const MAX_HEIGHT = 384;

    public const QUALITY = 55;

    public const PREVIEW_MAX_WIDTH = 1920;

    public const PREVIEW_MAX_HEIGHT = 1440;

    public const PREVIEW_QUALITY = 82;

    /**
     * @return array{path: string, preview_path: string}
     */
    public static function store(UploadedFile $file, string $directory = 'product-catalog-images'): array
    {
        if (! function_exists('imagewebp') || ! function_exists('imagecreatefromstring')) {
            throw ValidationException::withMessages([
                'image' => 'This server cannot save WebP images.',
            ]);
        }

        $contents = file_get_contents($file->getRealPath());
        $source = is_string($contents) ? @imagecreatefromstring($contents) : false;

        if ($source === false) {
            throw ValidationException::withMessages([
                'image' => 'Choose a JPG, PNG, WEBP, or GIF.',
            ]);
        }

        $source = self::oriented($source, $file);
        if (! imageistruecolor($source)) {
            imagepalettetotruecolor($source);
        }

        $disk = Storage::disk('public');
        $disk->makeDirectory($directory);
        $path = self::write($source, $directory, self::MAX_WIDTH, self::MAX_HEIGHT, self::QUALITY);
        $previewPath = self::write(
            $source,
            $directory,
            self::PREVIEW_MAX_WIDTH,
            self::PREVIEW_MAX_HEIGHT,
            self::PREVIEW_QUALITY,
        );
        imagedestroy($source);

        return [
            'path' => $path,
            'preview_path' => $previewPath,
        ];
    }

    private static function write(
        \GdImage $source,
        string $directory,
        int $maxWidth,
        int $maxHeight,
        int $quality,
    ): string {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min($maxWidth / max($width, 1), $maxHeight / max($height, 1), 1);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);
        imagecopyresampled(
            $canvas,
            $source,
            0,
            0,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $width,
            $height,
        );

        $path = $directory.'/'.Str::uuid().'.webp';
        $saved = imagewebp($canvas, Storage::disk('public')->path($path), $quality);
        imagedestroy($canvas);

        if ($saved !== true) {
            throw ValidationException::withMessages([
                'image' => 'The image could not be converted to WebP.',
            ]);
        }

        return $path;
    }

    private static function oriented(\GdImage $image, UploadedFile $file): \GdImage
    {
        $mime = (string) $file->getMimeType();

        if (! function_exists('exif_read_data') || ! in_array($mime, ['image/jpeg', 'image/jpg'], true)) {
            return $image;
        }

        $exif = @exif_read_data($file->getRealPath());
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => null,
        };

        if ($angle === null) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        if ($rotated === false) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }
}
