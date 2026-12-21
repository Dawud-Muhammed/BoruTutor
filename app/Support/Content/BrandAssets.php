<?php

declare(strict_types=1);

namespace App\Support\Content;

final class BrandAssets
{
    public const SLOTS = [
        'logo' => ['logo'],
        'darkLogo' => ['dark_logo'],
        'favicon' => ['favicon', 'favicon_small'],
        'hero' => ['hero', 'hero_small', 'hero_png'],
        'darkHero' => ['dark_hero', 'dark_hero_small', 'dark_hero_png'],
    ];

    /** Pixel width, height, storage encoding. */
    public const OUTPUTS = [
        'logo' => [256, 256, 'png'],
        'dark_logo' => [256, 256, 'png'],
        'favicon' => [64, 64, 'png'],
        'favicon_small' => [32, 32, 'png'],
        'hero' => [1374, 1145, 'webp'],
        'hero_small' => [480, 400, 'webp'],
        'hero_png' => [1374, 1145, 'png'],
        'dark_hero' => [1374, 1145, 'webp'],
        'dark_hero_small' => [480, 400, 'webp'],
        'dark_hero_png' => [1374, 1145, 'png'],
    ];
}
