<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Queries\ReferenceData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class ReferenceSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [];
        foreach (ReferenceData::VALUES as $group => $codes) {
            foreach ($codes as $code) {
                $rows[] = ['group_name' => $group, 'code' => $code];
            }
        }
        DB::table('reference_values')->insertOrIgnore($rows);

        DB::table('review_queues')->insertOrIgnore([
            ['name' => 'queueProfileApproval'],
            ['name' => 'queueTutorCredentials'],
            ['name' => 'queueVoluntaryOffers'],
            ['name' => 'queueCases'],
        ]);
    }
}
