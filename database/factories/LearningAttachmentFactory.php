<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Http\UploadedFile;

/** A distance-time exercise drawn locally, with no outside files or metadata. */
final class LearningAttachmentFactory
{
    public static function graph(): UploadedFile
    {
        $graph = imagecreatetruecolor(720, 420);
        $ink = 0x172A49;
        $blue = 0x004BD4;
        $grid = 0xE1E9F3;
        imagefill($graph, 0, 0, 0xFFFFFF);
        imagestring($graph, 5, 30, 20, 'Distance (m)', $ink);
        imagestring($graph, 5, 555, 380, 'Time (s)', $ink);
        for ($i = 0; $i <= 6; $i++) {
            $x = 80 + 90 * $i;
            $y = 320 - 40 * $i;
            imageline($graph, $x, 80, $x, 320, $i === 0 ? $ink : $grid);
            imageline($graph, 80, $y, 620, $y, $i === 0 ? $ink : $grid);
            imagestring($graph, 5, $x - 4, 330, (string) $i, $ink);
            imagestring($graph, 5, 50, $y - 8, (string) (2 * $i), $ink);
        }
        imagesetthickness($graph, 4);
        imageline($graph, 80, 320, 260, 160, $blue);
        imageline($graph, 260, 160, 440, 160, $blue);
        imageline($graph, 440, 160, 620, 80, $blue);
        imagestring($graph, 5, 80, 380, 'When did the runner stop?', $ink);
        ob_start();
        imagepng($graph);

        return UploadedFile::fake()->createWithContent('Motion graph.png', (string) ob_get_clean());
    }
}
