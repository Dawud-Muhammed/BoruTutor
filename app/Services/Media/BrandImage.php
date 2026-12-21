<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Support\Content\BrandAssets;
use App\Support\Localization\FieldMessages;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final readonly class BrandImage
{
    public function __construct(private UploadedImage $decoder) {}

    /** @return array<string,string> */
    public function render(UploadedFile $upload, string $slot, int $zoom, int $x, int $y): array
    {
        if (! isset(BrandAssets::SLOTS[$slot]) || $zoom < 100 || $zoom > 400 || abs($x) > 100 || abs($y) > 100) {
            throw FieldMessages::failure('brand', 'branding.brandInvalid');
        }
        try {
            $image = $this->decoder->decode($upload);
        } catch (ValidationException) {
            throw FieldMessages::failure('brand', 'branding.brandInvalid');
        }
        $assets = [];
        set_error_handler(static fn () => abort(503));
        try {
            foreach (BrandAssets::SLOTS[$slot] as $key) {
                [$w, $h, $encoding] = BrandAssets::OUTPUTS[$key];
                $ratio = min(imagesx($image) / $w, imagesy($image) / $h) * 100 / $zoom;
                $width = (int) round($w * $ratio);
                $height = (int) round($h * $ratio);
                $minimum = $w > 256 ? 400 : ($w === 256 ? 80 : 32);
                if (min($width, $height) < $minimum) {
                    throw FieldMessages::failure('brand', 'branding.brandSmall');
                }
                $left = (int) round((imagesx($image) - $width) * ($x + 100) / 200);
                $top = (int) round((imagesy($image) - $height) * ($y + 100) / 200);
                $output = imagecreatetruecolor($w, $h);
                abort_unless($output, 503);
                imagealphablending($output, false);
                imagesavealpha($output, true);
                imagecopyresampled($output, $image, 0, 0, $left, $top, $w, $h, $width, $height);
                $assets[$key] = $this->encode($output, $encoding);
            }
        } finally {
            restore_error_handler();
        }

        return $assets;
    }

    private function encode(GdImage $image, string $format): string
    {
        ob_start();
        try {
            abort_unless($format === 'png' ? imagepng($image, null, 6) : imagewebp($image, null, 85), 503);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        abort_unless($bytes && strlen($bytes) <= 8388608 && imagecreatefromstring($bytes), 503);

        return $bytes;
    }
}
