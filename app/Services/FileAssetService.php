<?php

namespace App\Services;

use App\Models\FileAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class FileAssetService
{
    public function __construct(private ImageWebpService $images) {}

    public function store(
        UploadedFile $file,
        string $directory,
        string $imageField = 'photo',
        int $maxImageBytes = 8 * 1024 * 1024,
    ): FileAsset {
        $uuid = (string) Str::uuid();
        $mime = $file->getMimeType();
        $webp = str_starts_with((string) $mime, 'image/') ? $this->images->encode($file, $imageField, $maxImageBytes) : null;
        $extension = $webp !== null ? 'webp' : $file->getClientOriginalExtension();

        $storageKey = $directory
            .'/'
            .$uuid
            .'.'
            .$extension;

        $disk = Storage::disk('local');

        try {
            $stored = $webp !== null ? $disk->put($storageKey, $webp)
                : $disk->putFileAs($directory, $file, basename($storageKey));
            if ($stored === false) {
                throw new RuntimeException('File gagal disimpan ke storage.');
            }

            return FileAsset::create([
                'id' => $uuid,
                'storage_key' => $storageKey,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $webp !== null ? ImageWebpService::MIME : $mime,
                'size_bytes' => $webp !== null ? strlen($webp) : $file->getSize(),
                'sha256_hex' => $webp !== null ? hash('sha256', $webp) : hash_file('sha256', $file->getRealPath()),
            ]);
        } catch (Throwable $exception) {
            // Jika metadata gagal dibuat, bersihkan file fisik.
            try {
                $disk->delete($storageKey);
            } catch (Throwable $cleanupException) {
                // Jangan menutupi error asli.
                report($cleanupException);
            }

            throw $exception;
        }
    }

    public function delete(FileAsset $fileAsset): void
    {
        DB::transaction(function () use ($fileAsset) {
            $disk = Storage::disk('local');
            $storageKey = $fileAsset->storage_key;
            // Check foreign-key references before touching the physical file.
            $current = FileAsset::whereKey($fileAsset->id)->lockForUpdate()->first();
            $current?->delete();

            if ($disk->exists($storageKey)) {
                $deleted = $disk->delete($storageKey);
                if (! $deleted && $disk->exists($storageKey)) {
                    throw new RuntimeException('File fisik gagal dihapus: '.$storageKey);
                }
            }
        });
    }
}
