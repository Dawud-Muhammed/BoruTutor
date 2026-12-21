<?php

declare(strict_types=1);

namespace Tests\Performance;

use App\Actions\Offers\AcceptProposal;
use App\Actions\Offers\InviteTutor;
use App\Actions\Offers\SubmitOffer;
use App\Models\MemberProfile;
use App\Queries\Offers\ProposalDesk;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\OfferFixtures;
use Tests\Support\WorkSamples;
use Tests\TestCase;

/** Run explicitly on the isolated PostgreSQL test database. No private queries are printed. */
final class OfferPerformanceTest extends TestCase
{
    use OfferFixtures, RefreshDatabase;

    public function test_read_and_selection_cost_as_unrelated_requests_grow(): void
    {
        $customer = $this->participant('Customer');
        $desk = app(ProposalDesk::class);
        $selection = app(AcceptProposal::class);
        $request = $this->opportunity($customer);
        $ids = [];
        foreach (['Aster', 'Dawit', 'Selam'] as $name) {
            $tutor = $this->participant($name, 'tutor');
            app(InviteTutor::class)->execute($customer, $request, 1, MemberProfile::findOrFail($tutor->id)->public_id, 'Please review the schedule.');
            $id = $this->apply($tutor, $request);
            $ids[] = $id;
            app(SubmitOffer::class)->execute($customer, $request, 1, $id, 1, $this->offer(['amount' => '370']));
            app(SubmitOffer::class)->execute($tutor, $request, 1, $id, 2, $this->offer(['amount' => '385']));
        }
        $counts = [];
        foreach ([24, 1000, 5000] as $size) {
            WorkSamples::populate($size);
            $offers = DB::table('tutor_proposals')->count();
            self::assertSame(3 * $size, $offers);
            foreach ([
                'customer' => fn () => $desk->read($customer, $request),
                'tutor' => fn () => $desk->read($tutor, $request),
                'compare' => fn () => $desk->read($customer, $request, ['compare' => array_slice($ids, 0, 2)]),
                'invitations' => fn () => $desk->read($customer, $request, ['invitations' => 1]),
                'hire' => function () use ($customer, $request, $ids, $selection) {
                    $selection->execute($customer, $request, 1, $ids[0], 3);

                    return ['saved' => true];
                },
            ] as $name => $read) {
                $sample = $this->measure($read);
                $counts[$name] ??= $sample['queries'];
                self::assertSame($counts[$name], $sample['queries']);
                fwrite(STDOUT, json_encode(compact('size', 'offers', 'name') + $sample, JSON_THROW_ON_ERROR)."\n");
            }
        }
    }

    private function measure(Closure $read): array
    {
        $times = $sql = [];
        DB::enableQueryLog();
        try {
            for ($i = 0; $i <= 5; $i++) {
                DB::beginTransaction();
                try {
                    DB::flushQueryLog();
                    $start = hrtime(true);
                    $response = $read();
                    $elapsed = (hrtime(true) - $start) / 1e6;
                    $log = DB::getQueryLog();
                    if ($i) {
                        $times[] = $elapsed;
                        $sql[] = array_sum(array_column($log, 'time'));
                    }
                } finally {
                    DB::rollBack();
                }
            }
        } finally {
            DB::disableQueryLog();
        }
        sort($times);
        sort($sql);
        $plan = [];
        foreach ($log as $query) {
            if (preg_match('/^select .*from "tutor_proposals" where "request_id".*limit 9/i', $query['query'])) {
                foreach (DB::select('EXPLAIN (ANALYZE,BUFFERS) '.$query['query'], $query['bindings']) as $line) {
                    $node = $line->{'QUERY PLAN'};
                    if (preg_match('/(Scan|Buffers:|Execution Time:)/', $node)) {
                        $plan[] = trim($node);
                    }
                }
            }
        }

        return ['queries' => count($log), 'median_ms' => round($times[2], 2), 'sql_ms' => round($sql[2], 2),
            'bytes' => strlen(json_encode($response, JSON_THROW_ON_ERROR)), 'plan' => $plan];
    }
}
