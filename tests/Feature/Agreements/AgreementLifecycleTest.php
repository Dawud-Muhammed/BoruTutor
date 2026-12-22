<?php

declare(strict_types=1);

namespace Tests\Feature\Agreements;

use App\Queries\Agreements\AgreementEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AgreementLifecycleTest extends TestCase
{
    use Agreements, RefreshDatabase;

    public function test_server_expands_the_same_month_at_preview_draft_and_submission_and_rejects_forged_calculations(): void
    {
        $this->parties();
        $r = $this->hired();
        $url = '/agreements/'.$r->public_id;
        $month = now('Africa/Addis_Ababa')->addMonthsNoOverflow(2)->startOfMonth();
        $input = ['unit' => 'month', 'start' => $month->toDateString(), 'end' => $month->copy()->endOfMonth()->toDateString(),
            'pattern' => ['kind' => 'repeat', 'days' => [1, 3], 'from' => '16:00', 'to' => '18:00', 'times' => [], 'exclude' => [], 'split' => true]]
            + array_diff_key($this->terms(), array_flip(['lessons', 'frequency']));
        $preview = $input + ['operation' => 'preview', 'revision' => 0];
        $terms = $this->acting($this->customer)->postJson($url.'/preview', $preview)->assertOk()
            ->assertJsonPath('quote.total', 80000)->assertJsonPath('terms.frequency', 2)->assertJsonPath('terms.lessons.0.minutes', 120)->json('terms');
        self::assertGreaterThanOrEqual(8, count($terms['lessons']));
        $uneven = ['pattern' => ['split' => false] + $input['pattern']];
        $this->postJson($url.'/preview', $uneven + $preview)->assertOk()->assertJsonMissingPath('quote')
            ->assertJsonMissingPath('terms.lessons.0.allocation')->assertJsonCount(count($terms['lessons']), 'terms.lessons');
        foreach (['lessons' => [], 'frequency' => 1, 'total' => 1, 'minutes' => 1] as $field => $value) {
            $this->postJson($url.'/preview', $preview + [$field => $value])->assertUnprocessable();
        }
        foreach ([['days' => [1, 1]], ['days' => []], ['minutes' => 5], ['exclude' => [$month->toDateString(), $month->toDateString()]], ['to' => '15:00']] as $bad) {
            $this->postJson($url.'/preview', ['pattern' => $bad + $input['pattern']] + $preview)->assertUnprocessable();
        }
        $this->postJson($url, $input + ['operation' => 'draft', 'consent' => 0, 'revision' => 0])->assertOk();
        self::assertSame($terms, $this->desk($r)['draft']);
        self::assertNull($this->desk($r, $this->tutor)['draft']);
        $submission = $input + array_diff_key($this->submission(), array_flip(['frequency', 'lessons']));
        $this->postJson($url, $submission + ['allocations' => [1]])->assertUnprocessable();
        $this->postJson($url, $uneven + $submission)->assertUnprocessable()->assertJsonPath('errors.pattern', 'agChooseSplit');
        $this->postJson($url, $submission)->assertOk();
        $history = $this->desk($r)['history'];
        self::assertEquals($terms, $history[0]['terms']);
        self::assertSame(80000, array_sum($history[0]['quote']['allocations']));
        $this->postJson($url, $submission)->assertConflict();
        $this->assertDatabaseCount('agreement_acceptances', 0);
    }

    public function test_the_customer_in_an_old_tab_cannot_bind_a_new_weekly_price(): void
    {
        $this->parties();
        $r = $this->hired();
        $url = '/agreements/'.$r->public_id;
        $this->acting($this->customer)->postJson('/agreements/read')->assertOk()->assertJsonPath('items.0.status', 'prepare');
        $this->postJson($url.'/preview', $this->terms() + ['revision' => 0, 'operation' => 'preview'])
            ->assertOk()->assertJsonPath('quote.total', 80000)->assertJsonPath('quote.commission', 4000)->assertJsonPath('quote.net', 76000);
        $this->postJson($url, $this->submission())->assertOk();
        $this->postJson($url.'/accept', $this->confirmation())->assertOk();
        $next = $this->submission(1);
        $next['amount'] = '900';
        $next['lessons'][1]['allocation'] = '600';
        $this->acting($this->tutor)->postJson($url, $next)->assertOk();
        $this->acting($this->customer)->postJson($url.'/accept', $this->confirmation())->assertConflict();
        $this->acting($this->tutor)->postJson($url.'/accept', $this->confirmation(2))->assertOk();
        $this->assertDatabaseCount('agreement_finalizations', 0);
        $history = $this->acting($this->customer)->postJson($url.'/read')->assertOk()->json('history');
        self::assertSame(['awaiting', 'superseded'], array_column($history, 'status'));
        self::assertSame([90000, 80000], array_column(array_column($history, 'quote'), 'total'));
        self::assertNull($history[0]['customerAt']);
        self::assertNotNull($history[0]['tutorAt']);
        self::assertNotNull($history[1]['customerAt']);
        $this->postJson($url.'/accept', $this->confirmation(2))->assertOk();
        $this->postJson($url.'/accept', $this->confirmation(2))->assertOk();
        $this->assertDatabaseCount('agreement_acceptances', 3);
        $this->assertDatabaseCount('agreement_finalizations', 1);
        self::assertSame(2, $this->desk($r)['active']);
        self::assertSame(1, DB::table('access_events')->where('action', 'agreement.finalized')->count());
    }

    public function test_duration_date_and_allocation_changes_never_carry_either_signature(): void
    {
        $this->parties();
        $r = $this->hired();
        $this->submit($r);
        $lessons = $this->terms()['lessons'];
        foreach (['minutes', 'date', 'allocation'] as $i => $field) {
            $this->sign($this->customer, $r, $i + 1);
            switch ($field) {
                case 'minutes': $lessons[0]['minutes'] = 45;
                    break;
                case 'date': $lessons[1]['date'] = now('Africa/Addis_Ababa')->addWeeks(3)->addDays(3)->toDateString();
                    break;
                case 'allocation':
                    $lessons[0]['allocation'] = '325';
                    $lessons[1]['allocation'] = '475';
                    break;
            }
            $this->submit($r, ['revision' => $i + 1, 'lessons' => $lessons], $this->tutor);
            $this->acting($this->customer)->postJson('/agreements/'.$r->public_id.'/accept', $this->confirmation($i + 1))->assertConflict();
            $this->assertDatabaseMissing('agreement_acceptances', ['revision' => $i + 2]);
        }
        $this->sign($this->tutor, $r, 4);
        $this->assertDatabaseCount('agreement_finalizations', 0);
        $this->sign($this->customer, $r, 4);
        $history = $this->desk($r)['history'];
        self::assertSame(45, $history[0]['terms']['lessons'][0]['minutes']);
        self::assertSame([32500, 47500], $history[0]['quote']['allocations']);
        self::assertSame([30000, 50000], $history[3]['quote']['allocations']);
    }

    public function test_decline_or_request_changes_stops_that_revision_even_after_first_acceptance(): void
    {
        $this->parties();
        $r = $this->hired();
        $url = '/agreements/'.$r->public_id;
        foreach (['changes', 'decline'] as $i => $decision) {
            $this->submit($r, ['revision' => $i]);
            $this->sign($this->tutor, $r, $i + 1);
            $input = ['operation' => $decision, 'revision' => $i + 1];
            $this->acting($this->customer)->postJson($url, $input)->assertOk();
            $this->postJson($url, $input)->assertConflict();
            $this->postJson($url.'/accept', $this->confirmation($i + 1))->assertConflict();
        }
        self::assertSame(['declined', 'changes'], array_column($this->desk($r)['history'], 'status'));
        $this->assertDatabaseCount('agreement_finalizations', 0);
    }

    public function test_changed_policy_wallet_or_cancellation_terms_require_renewed_acceptance(): void
    {
        $this->parties();
        $r = $this->hired();
        $url = '/agreements/'.$r->public_id;
        $this->submit($r);
        $input = $this->submission();
        foreach (['destination', 'policy', 'conditions'] as $i => $term) {
            $this->sign($this->customer, $r, $i + 1);
            match ($term) {
                'destination' => $this->destination(1, '0700000022'),
                'policy' => $this->commission(1),
                'conditions' => $this->conditions(1),
            };
            $this->acting($this->tutor)->postJson($url.'/accept', $this->confirmation($i + 1))->assertConflict();
            $this->postJson($url.'/read')->assertOk()->assertJsonPath('history.0.review', true);
            $input['revision']++;
            $this->postJson($url, $input)->assertConflict();
            $input[$term]++;
            $this->postJson($url, $input)->assertOk();
            $this->assertDatabaseMissing('agreement_acceptances', ['revision' => $i + 2]);
        }
        $this->assertDatabaseCount('agreement_finalizations', 0);
        $this->sign($this->tutor, $r, 4);
        $this->sign($this->customer, $r, 4);
        self::assertSame(5600, $this->desk($r)['history'][0]['quote']['commission']);
    }

    public function test_a_replacement_takes_effect_only_with_both_signatures_and_cannot_bypass_funding(): void
    {
        $this->parties();
        $r = $this->hired();
        $this->submit($r);
        $this->sign($this->customer, $r);
        $this->sign($this->tutor, $r);
        $this->submit($r, ['active' => 1, 'revision' => 1, 'grouping' => 'separate']);
        $this->sign($this->tutor, $r, 2);
        self::assertSame(1, $this->desk($r)['active']);
        $this->sign($this->customer, $r, 2);
        $desk = $this->desk($r);
        self::assertSame(2, $desk['active']);
        self::assertSame(['accepted', 'replaced'], array_column($desk['history'], 'status'));
        self::assertSame(1, $desk['history'][0]['replaces']);
        self::assertSame([2, 1], array_column($desk['history'], 'edition'));
        self::assertCount(2, $desk['history'][0]['quote']['units']);
        self::assertCount(1, $desk['history'][1]['quote']['units']);
        $this->submit($r, ['active' => 2, 'revision' => 2]);
        $this->sign($this->tutor, $r, 3);
        $eligibility = $this->mock(AgreementEligibility::class);
        $eligibility->shouldReceive('voluntary')->andReturn(false);
        $eligibility->shouldReceive('funded')->with($r->id)->andReturn(true);
        $this->acting($this->customer)->postJson('/agreements/'.$r->public_id.'/accept', $this->confirmation(3))->assertConflict();
        $this->postJson('/agreements/'.$r->public_id, ['revision' => 3, 'active' => 2] + $this->submission())->assertConflict();
        $this->assertDatabaseCount('agreement_finalizations', 2);
    }

    public function test_paid_drafts_are_private_and_acceptance_cannot_skip_a_missing_setting(): void
    {
        $this->parties(false);
        $r = $this->hired();
        $url = '/agreements/'.$r->public_id;
        $draft = $this->terms() + ['operation' => 'draft', 'revision' => 0, 'consent' => 0];
        $this->acting($this->customer)->postJson($url, $draft)->assertOk();
        $this->postJson($url, ['grouping' => 'separate'] + $draft)->assertOk();
        $this->postJson($url.'/read')->assertOk()->assertJsonPath('draft.grouping', 'separate');
        $this->assertDatabaseCount('agreement_drafts', 1);
        $this->acting($this->tutor)->postJson($url.'/read')->assertOk()->assertJsonPath('draft', null);
        $this->postJson($url, $this->submission())->assertConflict();
        $this->commission();
        $this->postJson($url, $this->submission())->assertConflict();
        $this->conditions();
        $this->postJson($url, $this->submission())->assertConflict();
        $this->destination();
        $this->acting($this->customer)->postJson($url, $this->submission())->assertOk();
        $this->assertDatabaseCount('agreement_drafts', 0);
        $this->destination(1, null);
        $this->postJson($url.'/accept', $this->confirmation())->assertConflict();
        $this->postJson($url.'/read')->assertJsonPath('history.0.review', true);
        $this->assertDatabaseCount('agreement_acceptances', 0);
    }
}
