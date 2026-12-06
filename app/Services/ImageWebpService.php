<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class ImageWebpService
{
    public const MIME = 'image/webp';

    private const WEBP_MAX_SIDE = 16383;

    public function encode(UploadedFile $file, string $field, int $maxBytes): string
    {
        $path = $file->getRealPath();
        $info = $path ? @getimagesize($path) : false;
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_BMP, IMAGETYPE_WEBP], true)) {
            throw ValidationException::withMessages([$field => 'Pilih gambar yang valid dan dapat dibaca.']);
        }
        if ($info[0] < 1 || $info[1] < 1) {
            throw ValidationException::withMessages([$field => 'Dimensi gambar tidak valid.']);
        }

        $bytes = @file_get_contents($path);
        if ($bytes === false || $bytes === '') {
            throw ValidationException::withMessages([$field => 'Gambar tidak dapat dibaca. Unggah ulang berkasnya.']);
        }
        if ($info[2] === IMAGETYPE_WEBP && strlen($bytes) <= $maxBytes) {
            return $bytes;
        }
        if (! function_exists('imagewebp') || ! (gd_info()['WebP Support'] ?? false)) {
            throw ValidationException::withMessages([$field => 'Server memerlukan dukungan WebP pada ekstensi PHP GD untuk menyimpan gambar.']);
        }

        $memoryLimit = ini_parse_quantity((string) ini_get('memory_limit'));
        $estimatedBytes = $info[0] * $info[1] * 5 + memory_get_usage(true);
        if (max($info[0], $info[1]) > self::WEBP_MAX_SIDE || ($memoryLimit > 0 && $estimatedBytes > $memoryLimit)) {
            throw ValidationException::withMessages([$field => 'Resolusi gambar terlalu besar untuk dikonversi. Pilih resolusi yang lebih kecil.']);
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw ValidationException::withMessages([$field => 'Gambar rusak atau tidak dapat dikonversi.']);
        }
        unset($bytes);
        if ($info[2] === IMAGETYPE_JPEG) {
            $image = $this->orientJpeg($image, $path);
        }
        if (! imageistruecolor($image) && ! imagepalettetotruecolor($image)) {
            throw ValidationException::withMessages([$field => 'Warna gambar tidak dapat dikonversi.']);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        $qualities = [92, 82, 72, 60];
        if ($info[2] !== IMAGETYPE_JPEG && defined('IMG_WEBP_LOSSLESS')) {
            array_unshift($qualities, IMG_WEBP_LOSSLESS);
        }
        foreach ($qualities as $quality) {
            ob_start();
            try {
                $success = @imagewebp($image, null, $quality);
                $encoded = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            if ($success && is_string($encoded) && $encoded !== '' && strlen($encoded) <= $maxBytes
                && ((@getimagesizefromstring($encoded))[2] ?? null) === IMAGETYPE_WEBP) {
                return $encoded;
            }
        }

        throw ValidationException::withMessages([$field => 'Gambar WebP belum dapat disimpan dalam batas ukuran. Coba gambar yang lebih kecil.']);
    }

    private function orientJpeg(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = (int) ((@exif_read_data($path, 'IFD0'))['Orientation'] ?? 1);
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }
        $rotation = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };

        return $rotation !== 0 ? (imagerotate($image, $rotation, 0) ?: $image) : $image;
    }
}
