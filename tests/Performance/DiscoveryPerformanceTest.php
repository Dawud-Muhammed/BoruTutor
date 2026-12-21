<?php

declare(strict_types=1);

namespace Tests\Performance;

use App\Actions\Discovery\CompareTutors;
use App\Actions\Discovery\SearchTutors;
use App\Enums\AccountCategory;
use App\Models\User;
use App\Queries\SavedTutors;
use App\Queries\TutorEligibility;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Explicit opt-in only. Run vendor/bin/phpunit tests/Performance/DiscoveryPerformanceTest.php. */
final class DiscoveryPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_discovery_query_budget_and_plans_at_three_catalogue_sizes(): void
    {
        $this->seed();
        $viewer = User::factory()->create();
        $reviewer = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Staff]);
        $factory = new TutorPopulation($reviewer);
        $search = app(SearchTutors::class);
        $local = ['area' => 'areaBahirDar', 'sort' => 'nearest', 'radius' => 1];
        $filters = [
            'format' => 'formatOnline', 'subject' => 'subjectMath', 'grade' => 'gradeTen',
            'method' => 'methodExamples', 'language' => 'teachAmharic', 'support' => ['supportText'],
            'min' => '300', 'max' => '500', 'unit' => 'hour', 'day' => 2, 'start' => '16:00', 'end' => '17:00',
        ];
        $sizes = [24, 1000, 5000];
        $counts = [];
        $prior = 0;
        foreach ($sizes as $size) {
            $factory->grow($prior, $size);
            self::assertSame($size, app(TutorEligibility::class)->discoverable()->count());
            $profiles = DB::table('member_profiles')->orderBy('user_id')->limit(6)->pluck('public_id', 'user_id')->all();
            $ids = array_slice(array_values($profiles), 0, 3);
            if ($prior === 0) {
                foreach (array_keys($profiles) as $id) {
                    DB::table('tutor_bookmarks')->insert(['user_id' => $viewer->id, 'tutor_id' => $id]);
                }
            }
            $prior = $size;
            foreach ([
                'online' => fn () => $search->execute(['format' => 'formatOnline']),
                'nearby' => fn () => $search->execute($local),
                'combined' => fn () => $search->execute($filters),
                'page' => fn () => $search->execute(['page' => (int) ceil($size / 12)]),
                'saved' => fn () => app(SavedTutors::class)->for($viewer),
                'compare' => fn () => app(CompareTutors::class)->execute($ids, $viewer, $local),
                'featured' => fn () => $search->execute(perPage: 3)['tutors'],
            ] as $name => $operation) {
                $sample = $this->measure($operation);
                self::assertGreaterThan(0, $sample['matches']);
                self::assertLessThanOrEqual(match ($name) {
                    'saved' => 4, 'compare' => 2, default => 1,
                }, $sample['queries'], $name.' exceeded its query budget');
                self::assertSame(in_array($name, ['compare', 'featured'], true) ? 3 : 6, $sample['returned']);
                $counts[$name] ??= $sample['queries'];
                self::assertSame($counts[$name], $sample['queries'], $name.' query count grew');
                fwrite(STDOUT, json_encode(compact('size', 'name') + $sample, JSON_THROW_ON_ERROR)."\n");
            }
        }
    }

    private function measure(Closure $read): array
    {
        $read();
        $elapsed = $sql = [];
        $connection = DB::connection();
        $connection->enableQueryLog();
        try {
            for ($n = 0; $n < 5; $n++) {
                $connection->flushQueryLog();
                $start = hrtime(true);
                $response = $read();
                $elapsed[] = (hrtime(true) - $start) / 1e6;
                $queries = $connection->getQueryLog();
                $sql[] = array_sum(array_column($queries, 'time'));
            }
        } finally {
            $connection->disableQueryLog();
            $connection->flushQueryLog();
        }
        sort($elapsed);
        sort($sql);

        return [
            'matches' => $response['total'] ?? $response['results']['total'] ?? count($response),
            'returned' => count($response['tutors'] ?? $response['results']['tutors'] ?? $response),
            'queries' => count($queries),
            'median_ms' => round($elapsed[2], 2), 'median_sql_ms' => round($sql[2], 2),
            'json_bytes' => strlen(json_encode($response, JSON_THROW_ON_ERROR)),
            'plans' => array_map(self::plan(...), $queries),
        ];
    }

    private static function plan(array $query): array
    {
        self::assertStringStartsWith('select', strtolower(ltrim($query['query'])));
        $raw = DB::scalar('EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) '.$query['query'], $query['bindings']);
        $result = json_decode($raw, true, flags: JSON_THROW_ON_ERROR)[0];
        $root = $result['Plan'];
        $scans = [];
        $stack = [$root];
        while ($stack) {
            $node = array_pop($stack);
            if (($node['Relation Name'] ?? '') === 'tutor_service_areas' || ($node['Index Name'] ?? '') === 'tutor_service_origin_gist') {
                $scans[] = [$node['Node Type'], $node['Index Name'] ?? '', $node['Actual Rows'], $node['Actual Loops']];
            }
            array_push($stack, ...($node['Plans'] ?? []));
        }

        // No SQL, bindings, names or coordinates are printed.
        return [
            'ms' => $result['Execution Time'], 'plan_ms' => $result['Planning Time'], 'rows' => $root['Actual Rows'],
            'hits' => $root['Shared Hit Blocks'], 'reads' => $root['Shared Read Blocks'], 'service' => $scans,
        ];
    }
}
