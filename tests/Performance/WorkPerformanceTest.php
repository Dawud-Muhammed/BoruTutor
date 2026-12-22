<?php

declare(strict_types=1);

namespace Tests\Performance;

use App\Actions\Bookmarks\SetRequestBookmark;
use App\Queries\Work\FindWork;
use App\Queries\Work\SavedWork;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\OfferFixtures;
use Tests\Support\WorkSamples;
use Tests\TestCase;

/** Explicit opt-in, isolated PostgreSQL testing database only. */
final class WorkPerformanceTest extends TestCase
{
    use OfferFixtures, RefreshDatabase;

    public function test_directory_query_budget_at_three_market_sizes(): void
    {
        $viewer = $this->participant();
        $author = $this->participant();
        $tutors = [$this->participant('Teacher', 'tutor'), $this->participant('Tutor', 'tutor')];
        $links = [$this->link($author, $this->participant()), $this->link($author, $this->participant())];
        $family = $this->roster($author, $links);
        $search = app(FindWork::class);
        $filters = ['format' => ['formatOnline'], 'posted' => ['student'], 'unit' => ['hour'], 'language' => 'teachEnglish',
            'grade' => 'gradeNine', 'subject' => 'subjectMath', 'kind' => ['individual']];
        for ($n = 0; $n < 24; $n++) {
            $request = $this->opportunity($author, match ($n % 6) {
                1 => ['kind' => 'linked', 'source' => $links[0], 'unit' => 'week', 'sessions' => 2],
                2 => ['grade' => 'gradeEleven', 'subject' => 'subjectPhysics', 'format' => 'formatInPerson', 'area' => 'areaBahirDar'],
                3 => ['kind' => 'family', 'source' => $family->id, 'source_version' => $family->version, 'subject' => null, 'grade' => null],
                4 => ['availability' => ['flexible' => false, 'times' => [
                    ['day' => 1, 'start' => '16:00', 'end' => '18:00'],
                    ['day' => 3, 'start' => '09:00', 'end' => '11:00'],
                ]]],
                5 => ['days' => range(1, 7), 'start' => '00:00', 'end' => '23:59', 'availability' => ['flexible' => true, 'times' => []]],
                default => [],
            });
            if ($n < 6) {
                app(SetRequestBookmark::class)->execute($viewer, $request->public_id, true);
            }
            if ($n % 6 !== 2) {
                foreach (array_slice($tutors, 0, $n % 3 + 1) as $tutor) {
                    $this->apply($tutor, $request);
                }
            }
        }
        foreach ([24, 1000, 5000] as $size) {
            WorkSamples::populate($size);
            self::assertSame($size, $search->visible()->count());
            $offers = DB::table('tutor_proposals')->count();
            self::assertGreaterThan($size, $offers);
            foreach ([
                'listing' => fn () => $search->search(),
                'combined' => fn () => $search->search($filters, $viewer),
                'page' => fn () => $search->search(['page' => (int) ceil($size / 12)], $viewer),
                'preview' => fn () => $search->latest(null),
                'saved' => fn () => app(SavedWork::class)->for($viewer),
            ] as $name => $read) {
                $sample = self::measure($read);
                self::assertSame($name === 'preview' ? 3 : 6, $sample['returned']);
                self::assertSame($name === 'saved' ? 4 : 1, $sample['queries']);
                fwrite(STDOUT, json_encode(compact('size', 'offers', 'name') + $sample, JSON_THROW_ON_ERROR)."\n");
            }
        }
    }

    private static function measure(Closure $read): array
    {
        $read();
        $latency = [];
        DB::enableQueryLog();
        try {
            for ($i = 0; $i < 5; $i++) {
                DB::flushQueryLog();
                $start = hrtime(true);
                $result = $read();
                $latency[] = round((hrtime(true) - $start) / 1e6, 2);
                $queries = DB::getQueryLog();
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        sort($latency);

        return [
            'queries' => count($queries), 'returned' => count($result['items'] ?? $result),
            'matches' => $result['total'] ?? null, 'bytes' => strlen(json_encode($result, JSON_THROW_ON_ERROR)),
            'median_ms' => $latency[2], 'range_ms' => [$latency[0], $latency[4]],
            'plans' => array_map(self::plan(...), $queries),
        ];
    }

    private static function plan(array $query): array
    {
        self::assertStringStartsWith('select', strtolower(ltrim($query['query'])));
        $plan = json_decode(DB::scalar('EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) '.$query['query'], $query['bindings']),
            true, flags: JSON_THROW_ON_ERROR)[0];
        $root = $plan['Plan'];
        $nodes = [$root];
        $scans = [];
        while ($nodes) {
            $node = array_pop($nodes);
            if (in_array($node['Relation Name'] ?? '', ['tutoring_requests', 'request_revisions', 'request_requirements', 'tutor_proposals', 'request_bookmarks'], true)) {
                $scans[] = [$node['Index Name'] ?? $node['Relation Name'], $node['Node Type'], $node['Actual Rows'], $node['Actual Loops']];
            }
            array_push($nodes, ...($node['Plans'] ?? []));
        }

        return ['ms' => $plan['Execution Time'], 'planning_ms' => $plan['Planning Time'], 'hits' => $root['Shared Hit Blocks'],
            'reads' => $root['Shared Read Blocks'], 'scans' => $scans];
    }
}
