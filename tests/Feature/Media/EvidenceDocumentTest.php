<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Services\Media\EvidenceDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class EvidenceDocumentTest extends TestCase
{
    public function test_static_pdf_flattens_all_pages_and_discards_original_objects_and_metadata(): void
    {
        $file = UploadedFile::fake()->createWithContent('certificate.pdf', $this->pdf(2));
        $image = app(EvidenceDocument::class)->render($file);
        $this->assertSame([1800, 1800, IMAGETYPE_JPEG], array_slice(getimagesizefromstring($image), 0, 3));
        $this->assertStringNotContainsString('%PDF', $image);
        $this->assertStringNotContainsString('not-for-disclosure', $image);
        $raster = imagecreatefromstring($image);
        $this->assertLessThan(0x101010, imagecolorat($raster, 600, 650));
        $this->assertLessThan(0x101010, imagecolorat($raster, 600, 1550));
    }

    public function test_active_malformed_disguised_and_excessive_pdf_uploads_are_refused(): void
    {
        foreach ([
            $this->pdf(1, '/OpenAction [3 0 R /Fit]'),
            $this->pdf(1, '/Open#41ction [3 0 R /Fit]'),
            $this->pdf(1, '/AcroForm << /Fields [] >>'),
            $this->pdf(4),
            substr($this->pdf(1), 0, 120).'%%EOF',
            $this->pdf(1).'trailing data',
            '<!DOCTYPE html>',
        ] as $input) {
            try {
                app(EvidenceDocument::class)->render(UploadedFile::fake()->createWithContent('sample.pdf', $input));
                $this->fail('Expected upload rejection.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('evidence', $error->errors());
            }
        }
    }

    /** Minimal fictional pages with a black rectangle and a private metadata comment. */
    private function pdf(int $count, string $catalog = ''): string
    {
        $kids = implode(' ', array_map(fn (int $i) => "$i 0 R", range(3, 2 + $count)));
        $objects = [
            "<< /Type /Catalog /Pages 2 0 R $catalog >>",
            "<< /Type /Pages /Kids [$kids] /Count $count >>",
        ];
        $stream = "10 10 100 50 re f\n";
        $contents = $count + 3;
        for ($i = 0; $i < $count; $i++) {
            $objects[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 100] /Resources << >> /Contents $contents 0 R >>";
        }
        $objects[] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}endstream";
        $body = "%PDF-1.4\n%not-for-disclosure\n";
        $offsets = "0000000000 65535 f \n";
        foreach ($objects as $index => $object) {
            $offsets .= sprintf("%010d 00000 n \n", strlen($body));
            $body .= ($index + 1)." 0 obj\n$object\nendobj\n";
        }
        $size = count($objects) + 1;

        return $body."xref\n0 $size\n".$offsets."trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n".strlen($body)."\n%%EOF\n";
    }
}
