<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Data\ServiceAreas;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DemoServiceAreas
{
    // Metres and bearing from each manual origin, then declared coverage in metres.
    // The projected points are test cases, never real addresses.
    private const OFFSETS = [
        'local-01' => [600, 145, 5000],
        'local-02' => [600, 145, 3000],
        'local-03' => [1100, 230, 3000],
        'local-04' => [1450, 270, 5000],
        'local-05' => [2100, 150, 3000],
        'local-06' => [2600, 180, 5000],
        'local-07' => [3300, 110, 5000],
        'local-08' => [4100, 240, 10000],
        'local-09' => [5000, 210, 10000],
        'local-10' => [5001, 210, 10000],
        'local-11' => [1500, 145, 1000],
        'local-12' => [8100, 180, 10000],
        'local-pending' => [100, 180, 5000],
        'local-suspended' => [200, 180, 5000],
        'local-private' => [300, 180, 5000],
        'local-revoked' => [400, 180, 5000],
        'hybrid' => [1750, 120, 5000],
        'science-01' => [1150, 120, 5000],
        'science-02' => [2200, 250, 3000],
        'science-05' => [2350, 140, 5000],
        'science-06' => [3850, 180, 5000],
    ];

    public static function assign(string $key, User $tutor): void
    {
        if (! isset(self::OFFSETS[$key])) {
            return;
        }
        DemoEnvironment::credentialsPath();
        $place = match ($key) {
            'science-02' => 'areaAirport',
            'science-05' => 'areaUniversity',
            'science-06' => 'areaStadium',
            default => 'areaBahirDar',
        };
        [$latitude, $longitude] = ServiceAreas::POINTS[$place];
        [$metres, $bearing, $coverage] = self::OFFSETS[$key];
        DB::insert(<<<'SQL'
            INSERT INTO tutor_service_areas (user_id, place, origin, coverage_m)
            VALUES (?, ?, ST_Project(ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography,
                ?::double precision, radians(?::double precision)), ?)
            SQL, [$tutor->id, $place, $longitude, $latitude, $metres, $bearing, $coverage]);
    }
}
