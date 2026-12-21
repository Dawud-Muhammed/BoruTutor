<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Support\Localization\FieldMessages;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class UploadedImage
{
    public function decode(UploadedFile $file, int $rotation = 0, bool $evidence = false): GdImage
    {
        $bytes = $this->validate($file, $evidence);
        $orientation = 1;
        if (str_starts_with($bytes, "\xff\xd8")) {
            $exif = @exif_read_data($file->getPathname(), 'IFD0');
            $orientation = $exif && is_int($exif['Orientation'] ?? null) ? $exif['Orientation'] : 1;
        }

        $old = ini_set('gd.jpeg_ignore_warning', '0');
        set_error_handler(fn () => throw $this->invalid($evidence));
        try {
            $image = imagecreatefromstring($bytes);
        } finally {
            restore_error_handler();
            if ($old !== false) {
                ini_set('gd.jpeg_ignore_warning', $old);
            }
        }
        if (! $image) {
            throw $this->invalid($evidence);
        }

        set_error_handler(static fn () => abort(503));
        try {
            return $this->orient($image, $orientation, $rotation);
        } finally {
            restore_error_handler();
        }
    }

    private function orient(GdImage $image, int $orientation, int $rotation): GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $rotation += match ($orientation) {
            3, 4 => 180,
            5, 8 => 270,
            6, 7 => 90,
            default => 0,
        };
        if ($rotation % 360 !== 0) {
            $image = imagerotate($image, -($rotation % 360), 0);
            abort_if($image === false, 503);
        }

        return $image;
    }

    private function validate(UploadedFile $file, bool $evidence): string
    {
        abort_if($file->getSize() > config('media.max_bytes'), 413);
        $filename = $file->getClientOriginalPath();
        if (! $file->isValid() || strlen($filename) > 255
            || ! preg_match('/^[\p{L}\p{M}\p{N}_ ()+\x{2d}]+\.(jpe?g|png|webp)$/iuD', $filename)) {
            throw $this->invalid($evidence);
        }

        $bytes = $file->get();
        if ($bytes === false || $bytes === '' || preg_match('/<\?(?:php\b|=\s*\$)|<script\b/i', $bytes)) {
            throw $this->invalid($evidence);
        }
        $size = @getimagesizefromstring($bytes);
        $mime = match (strtolower($file->getClientOriginalExtension())) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => 'image/webp',
        };
        if (($evidence && $mime === 'image/webp') || ! $size || $size['mime'] !== $mime || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $mime
            || ! $this->matchesSignature($bytes, $mime)
            || min($size[0], $size[1]) < 1 || max($size[0], $size[1]) > config('media.max_edge')
            || config('media.max_pixels') < $size[0] * $size[1]) {
            throw $this->invalid($evidence);
        }

        return $bytes;
    }

    private function matchesSignature(string $bytes, string $mime): bool
    {
        return match ($mime) {
            'image/jpeg' => str_starts_with($bytes, "\xff\xd8\xff") && str_ends_with($bytes, "\xff\xd9"),
            'image/png' => str_starts_with($bytes, "\x89PNG\r\n\x1a\n") && str_ends_with($bytes, "IEND\xaeB\x60\x82"),
            'image/webp' => str_starts_with($bytes, 'RIFF'.pack('V', strlen($bytes) - 8).'WEBP'),
            default => false,
        };
    }

    private function invalid(bool $evidence): ValidationException
    {
        return $evidence ? EvidenceDocument::invalid() : FieldMessages::failure('photo', 'photo.photoInvalid');
    }
}
