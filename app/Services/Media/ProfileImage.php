<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Support\Localization\FieldMessages;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class ProfileImage
{
    public const SIZE = 256;

    public function render(UploadedFile $file, int $zoom, int $x, int $y, int $rotation): string
    {
        $bytes = $this->validate($file);
        $orientation = 1;
        if (str_starts_with($bytes, "\xff\xd8")) {
            $exif = @exif_read_data($file->getPathname(), 'IFD0');
            $orientation = $exif && is_int($exif['Orientation'] ?? null) ? $exif['Orientation'] : 1;
        }

        $old = ini_set('gd.jpeg_ignore_warning', '0');
        set_error_handler(static fn () => throw FieldMessages::failure('photo', 'photo.photoInvalid'));
        try {
            $image = imagecreatefromstring($bytes);
        } finally {
            restore_error_handler();
            if ($old !== false) {
                ini_set('gd.jpeg_ignore_warning', $old);
            }
        }
        if (! $image) {
            throw $this->invalid();
        }

        set_error_handler(static fn () => abort(503));
        try {
            return $this->orientAndCrop($image, $orientation, $zoom, $x, $y, $rotation);
        } finally {
            restore_error_handler();
        }
    }

    private function orientAndCrop(GdImage $image, int $orientation, int $zoom, int $x, int $y, int $rotation): string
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

        return $this->crop($image, $zoom, $x, $y);
    }

    private function validate(UploadedFile $file): string
    {
        abort_if($file->getSize() > config('media.max_bytes'), 413);
        $filename = $file->getClientOriginalPath();
        if (! $file->isValid() || strlen($filename) > 255
            || ! preg_match('/^[\p{L}\p{M}\p{N}_ ()+\x{2d}]+\.(jpe?g|png|webp)$/iuD', $filename)) {
            throw $this->invalid();
        }

        $bytes = $file->get();
        if ($bytes === false || $bytes === '' || preg_match('/<\?(?:php\b|=\s*\$)|<script\b/i', $bytes)) {
            throw $this->invalid();
        }
        $size = @getimagesizefromstring($bytes);
        $mime = match (strtolower($file->getClientOriginalExtension())) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => 'image/webp',
        };
        if (! $size || $size['mime'] !== $mime || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $mime
            || ! $this->matchesSignature($bytes, $mime)
            || min($size[0], $size[1]) < 1 || max($size[0], $size[1]) > config('media.max_edge')
            || config('media.max_pixels') < $size[0] * $size[1]) {
            throw $this->invalid();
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

    private function invalid(): ValidationException
    {
        return FieldMessages::failure('photo', 'photo.photoInvalid');
    }

    private function crop(GdImage $source, int $zoom, int $x, int $y): string
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $side = max(1, (int) round(min($width, $height) * 100 / $zoom));
        $left = (int) round(($width - $side) * ($x + 100) / 200);
        $top = (int) round(($height - $side) * ($y + 100) / 200);
        $thumbnail = imagecreatetruecolor(self::SIZE, self::SIZE);
        abort_unless($thumbnail, 503);
        imagefill($thumbnail, 0, 0, 0xFFFFFF);
        imagecopyresampled($thumbnail, $source, 0, 0, $left, $top, self::SIZE, self::SIZE, $side, $side);
        ob_start();
        try {
            abort_unless(imagejpeg($thumbnail, null, 86), 503);
            $jpeg = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        abort_unless($jpeg && strlen($jpeg) <= 262144 && str_ends_with($jpeg, "\xff\xd9") && @imagecreatefromstring($jpeg), 503);

        return $jpeg;
    }
}
