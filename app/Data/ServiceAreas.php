<?php

declare(strict_types=1);

namespace App\Data;

/** General public search anchors, latitude first. No private venues or neighbourhood boundaries. */
final class ServiceAreas
{
    public const POINTS = [
        'areaBahirDar' => [11.59364, 37.39077],
        'areaUniversity' => [11.574, 37.398],
        'areaStadium' => [11.58453, 37.38306],
        'areaAirport' => [11.60807, 37.32164],
    ];

    public const RADII = [1, 3, 5, 10, 20];
}
