<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductImageOptimizer
{
    /** Largest dimension stored — POS cards display at ~400px, so 800px is 2× retina-safe. */
    public const MAX_DIMENSION = 800;

    public const WEBP_QUALITY = 82;

    /**
     * Optimize an uploaded product image (resize + WebP) onto the public
     * disk and return its storage path (products/{shopId}/{random}.webp).
     * Falls back to the untouched upload when GD/WebP is unavailable.
     */
    public function store(UploadedFile $file, int $shopId): string
    {
        $contents = file_get_contents($file->getRealPath());
        $optimized = $contents !== false ? $this->optimize($contents) : null;

        if ($optimized === null) {
            return $file->store("products/{$shopId}", 'public');
        }

        $path = "products/{$shopId}/".Str::random(40).'.'.$optimized['extension'];
        Storage::disk('public')->put($path, $optimized['binary']);

        return $path;
    }

    /**
     * Re-encode an already stored image in place (backfill command).
     * Returns the new path, the unchanged path when already optimal,
     * or null on failure.
     */
    public function optimizeExisting(string $path): ?string
    {
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return null;
        }

        $contents = $disk->get($path);
        $optimized = $this->optimize($contents, $path);
        if ($optimized === null) {
            return $path;
        }

        $newPath = dirname($path).'/'.pathinfo($path, PATHINFO_FILENAME).'.'.$optimized['extension'];
        if ($newPath === $path) {
            $disk->put($path, $optimized['binary']);

            return $path;
        }

        $disk->put($newPath, $optimized['binary']);
        $disk->delete($path);

        return $newPath;
    }

    /**
     * @return array{binary: string, extension: string}|null
     */
    public function optimize(string $bytes, ?string $sourcePath = null): ?array
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return null;
        }

        try {
            $image = $this->autoOrient($image, $bytes);

            $width = imagesx($image);
            $height = imagesy($image);
            $maxDimension = max($width, $height);

            // Already a right-sized WebP: nothing to gain.
            if ($sourcePath !== null
                && str_ends_with(strtolower($sourcePath), '.webp')
                && $maxDimension <= self::MAX_DIMENSION) {
                return null;
            }

            if ($maxDimension > self::MAX_DIMENSION) {
                $scale = self::MAX_DIMENSION / $maxDimension;
                $newWidth = max(1, (int) round($width * $scale));
                $newHeight = max(1, (int) round($height * $scale));

                $resized = imagecreatetruecolor($newWidth, $newHeight);
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
                imagefill($resized, 0, 0, $transparent);
                imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                imagedestroy($image);
                $image = $resized;
            }

            ob_start();
            if (function_exists('imagewebp')) {
                $ok = imagewebp($image, null, self::WEBP_QUALITY);
                $extension = 'webp';
            } else {
                // No WebP encoder: flatten onto white and emit JPEG instead.
                $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
                $white = imagecolorallocate($flat, 255, 255, 255);
                imagefill($flat, 0, 0, $white);
                imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
                imagedestroy($image);
                $image = $flat;
                $ok = imagejpeg($image, null, self::WEBP_QUALITY);
                $extension = 'jpg';
            }
            $binary = ob_get_clean();

            return ($ok && $binary !== false && $binary !== '')
                ? ['binary' => $binary, 'extension' => $extension]
                : null;
        } finally {
            imagedestroy($image);
        }
    }

    private function autoOrient($image, string $bytes)
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'img');
        if ($tmp === false) {
            return $image;
        }
        try {
            file_put_contents($tmp, $bytes);
            $orientation = @exif_read_data($tmp)['Orientation'] ?? 1;
        } finally {
            @unlink($tmp);
        }

        return match ((int) $orientation) {
            3 => $this->rotate($image, 180, false),
            6 => $this->rotate($image, -90, false),
            8 => $this->rotate($image, 90, false),
            default => $image,
        };
    }

    private function rotate($image, int $degrees, bool $flipVertical)
    {
        $rotated = imagerotate($image, $degrees, 0);
        if ($rotated === false) {
            return $image;
        }
        if ($flipVertical) {
            imageflip($rotated, IMG_FLIP_VERTICAL);
        }
        imagedestroy($image);

        return $rotated;
    }
}
