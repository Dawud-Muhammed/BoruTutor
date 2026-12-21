<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Support\Localization\FieldMessages;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final readonly class EvidenceDocument
{
    public function __construct(private UploadedImage $images, private StaticPdf $pdf) {}

    /** One private, metadata-free review image per upload. Never store or serve the original. */
    public function render(UploadedFile $file): string
    {
        $pages = strtolower($file->getClientOriginalExtension()) === 'pdf'
            ? $this->pdf->pages($file)
            : [$this->images->decode($file, evidence: true)];

        $width = max(array_map(imagesx(...), $pages));
        $height = array_sum(array_map(imagesy(...), $pages));
        $image = imagecreatetruecolor($width, $height);
        abort_unless($image, 503);
        imagefill($image, 0, 0, 0xFFFFFF);
        $top = 0;
        foreach ($pages as $page) {
            imagecopy($image, $page, intdiv($width - imagesx($page), 2), $top, 0, 0, imagesx($page), imagesy($page));
            $top += imagesy($page);
        }
        unset($page, $pages);

        ob_start();
        try {
            abort_unless(imagejpeg($image, null, 90), 503);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (! $bytes || strlen($bytes) > 8 * 1024 * 1024 || ! str_ends_with($bytes, "\xff\xd9")) {
            throw self::invalid();
        }

        return $bytes;
    }

    public static function invalid(): ValidationException
    {
        return FieldMessages::failure('evidence', 'photo.evidenceFileInvalid');
    }
}
