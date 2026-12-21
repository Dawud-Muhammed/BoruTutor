<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\Media;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class PhotoStorage
{
    public function write(Media $media, string $contents): void
    {
        try {
            $disk = Storage::disk($media->disk);
            $written = ! $disk->fileExists($media->storage_key) && $disk->put($media->storage_key, $contents);
        } catch (Throwable) {
            abort(503);
        }
        abort_unless($written, 503);
        $this->read($media);
    }

    public function read(Media $media): string
    {
        try {
            $stream = Storage::disk($media->disk)->readStream($media->storage_key);
            $bytes = is_resource($stream) ? stream_get_contents($stream, $media->byte_size + 1) : false;
        } catch (Throwable) {
            abort(503);
        } finally {
            if (isset($stream) && is_resource($stream)) {
                fclose($stream);
            }
        }
        abort_unless($bytes && strlen($bytes) === $media->byte_size && hash('sha256', $bytes) === $media->sha256, 503);

        return $bytes;
    }

    public function delete(Media $media): bool
    {
        try {
            $disk = Storage::disk($media->disk);

            return ! $disk->fileExists($media->storage_key) || $disk->delete($media->storage_key);
        } catch (Throwable) {
            return false;
        }
    }
}
