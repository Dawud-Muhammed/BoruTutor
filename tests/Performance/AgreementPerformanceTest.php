<?php

declare(strict_types=1);

namespace Tests\Performance;

use App\Queries\Agreements\AgreementList;
use App\Queries\Agreements\AgreementSummary;
use App\Queries\NotificationInbox;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Agreements\Agreements;
use Tests\TestCase;

/** Opt-in local PostgreSQL measurements. Never print bindings or personal data. */
final class AgreementPerformanceTest extends TestCase
{
    use Agreements, RefreshDatabase;

    public function test_query_counts_remain_bounded_across_revision_histories(): void
    {
        $this->parties();
        $r = $this->hired();
        $last = 0;
        $counts = [];
        // Keep real encrypted queue dispatch for timed acceptances.
        foreach ([2, 40] as $size) {
            while ($last < $size) {
                $terms = $this->submission($last);
                $terms['amount'] = (string) (800 + $last);
                $terms['lessons'][1]['allocation'] = (string) (500 + $last);
                $this->submit($r, $terms);
                $last++;
            }
            $this->sign($this->customer, $r, $last);
            $preview = $this->customer->notifications();
            $preview->create(['id' => (string) Str::uuid(), 'type' => 'agreement.accepted', 'data' => []]);
            $queries = [
                'summary' => fn () => app(AgreementSummary::class)->for($this->customer),
                'pending' => fn () => app(AgreementList::class)->page($this->tutor, 1)['items'],
                'review' => fn () => $this->desk($r),
                'inbox' => fn () => app(NotificationInbox::class)->preview($this->customer),
                'finalize' => function () use ($r, $last): array {
                    $this->sign($this->tutor, $r, $last);

                    return ['revision' => $last];
                },
            ];
            // Each review fetches its comparison, allocations and history together.
            foreach (range(0, 5) as $round) {
                foreach ($queries as $name => $operation) {
                    DB::beginTransaction();
                    try {
                        [$data,$elapsed,$log] = $this->measure($operation);
                        match ($name) {
                            'summary' => self::assertSame(['waiting' => 1], $data),
                            'pending' => self::assertSame('review', $data[0]['status']),
                            'review' => self::assertSame([$size, $last - 1, 80000 + 100 * ($last - 1)],
                                [count($data['history']), $data['history'][1]['revision'], array_sum($data['history'][0]['quote']['allocations'])]),
                            'finalize' => self::assertSame($last, DB::table('agreement_finalizations')->sole()->revision),
                            'inbox' => self::assertGreaterThan(0, $data['unreadCount']),
                        };
                        $counts[$name] ??= count($log);
                        self::assertSame($counts[$name], count($log));
                        if ($round) {
                            $times[$size][$name][] = $elapsed;
                        }
                        if (! $round && $name === 'review') {
                            foreach ($log as $statement) {
                                if (str_contains($statement['query'], 'from "agreement_revisions" as "a"')) {
                                    $plan = DB::select('EXPLAIN (ANALYZE,BUFFERS) '.$statement['query'], $statement['bindings']);
                                    foreach ($plan as $line) {
                                        if (str_contains($line->{'QUERY PLAN'}, 'Scan')) {
                                            fwrite(STDOUT, trim($line->{'QUERY PLAN'})."\n");
                                        }
                                    }
                                }
                            }
                        }
                    } finally {
                        DB::rollBack();
                    }
                }
            }
            foreach ($times[$size] as $name => $runs) {
                sort($runs);
                fwrite(STDOUT, sprintf("%s revisions=%d queries=%d median=%.2fms range=%.2f..%.2fms\n", $name, $size, $counts[$name], $runs[2], $runs[0], $runs[4]));
            }
        }
    }

    /** @return array{array<mixed>,float,array<mixed>} */
    private function measure(Closure $operation): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $start = hrtime(true);
            $data = $operation();

            return [$data, (hrtime(true) - $start) / 1e6, DB::getQueryLog()];
        } finally {
            DB::disableQueryLog();
        }
    }
}
