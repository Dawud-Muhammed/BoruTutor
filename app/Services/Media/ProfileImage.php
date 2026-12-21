<?php

declare(strict_types=1);

namespace App\Services\Media;

use GdImage;
use Illuminate\Http\UploadedFile;

final class ProfileImage
{
    public const SIZE = 256;

    public function __construct(private readonly UploadedImage $decoder) {}

    public function render(UploadedFile $file, int $zoom, int $x, int $y, int $rotation): string
    {
        $image = $this->decoder->decode($file, $rotation);
        set_error_handler(static fn () => abort(503));
        try {
            return $this->crop($image, $zoom, $x, $y);
        } finally {
            restore_error_handler();
        }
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
