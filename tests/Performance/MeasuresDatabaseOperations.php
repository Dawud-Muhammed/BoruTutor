<?php

declare(strict_types=1);

namespace Tests\Performance;

use Closure;
use Illuminate\Support\Facades\DB;

trait MeasuresDatabaseOperations
{
    /** Five warm observations after discarding the first. Savepoints give each sample an identical starting state. */
    private function measure(Closure $operation): array
    {
        $samples = [];
        for ($i = 0; $i < 6; $i++) {
            DB::beginTransaction();
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $start = hrtime(true);
                $result = $operation();
                if ($i) {
                    $samples[] = (hrtime(true) - $start) / 1e6;
                }
                $queries = DB::getQueryLog();
            } finally {
                DB::disableQueryLog();
                DB::rollBack();
            }
        }
        sort($samples);

        return [$samples[2], count($queries), strlen(json_encode($result, JSON_THROW_ON_ERROR)), $queries, $result];
    }

    /** Print only plan characteristics. Conditions and bindings can contain identifiers. */
    private function explain(array $queries, string $pattern): void
    {
        foreach ($queries as $query) {
            if (! str_starts_with($query['query'], 'select ') || ! preg_match($pattern, $query['query'])) {
                continue;
            }
            $row = DB::scalar('EXPLAIN (ANALYZE,BUFFERS,FORMAT JSON) '.$query['query'], $query['bindings']);
            $report = json_decode($row, true, flags: JSON_THROW_ON_ERROR)[0];
            $plan = $report['Plan'];
            preg_match_all('/"Index Name"\\s*:\\s*"([^"]+)"/', $row, $indexes);
            fwrite(STDOUT, sprintf("plan=%.2fms execution=%.2fms hits=%d reads=%d indexes=%s\n",
                $report['Planning Time'], $report['Execution Time'], $plan['Shared Hit Blocks'], $plan['Shared Read Blocks'], implode(',', array_unique($indexes[1]))));
            if (getenv('COMMUNICATION_PLAN')) {
                $this->describe($plan);
            }

            return;
        }
    }

    private function describe(array $node): void
    {
        $time = $node['Actual Total Time'] * $node['Actual Loops'];
        if ($time < 0.5 && $node['Shared Hit Blocks'] < 100) {
            return;
        }
        fwrite(STDOUT, sprintf("node=%s:%s %.2fms rows=%d loops=%d hits=%d\n",
            $node['Node Type'], $node['Relation Name'] ?? '', $time, $node['Actual Rows'], $node['Actual Loops'], $node['Shared Hit Blocks']));
        foreach ($node['Plans'] ?? [] as $child) {
            $this->describe($child);
        }
    }
}
