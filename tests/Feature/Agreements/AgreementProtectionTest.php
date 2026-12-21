<?php

declare(strict_types=1);

namespace Tests\Feature\Agreements;

use App\Jobs\DeliverNotification;
use App\Models\User;
use App\Services\Access\AccessAudit;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class AgreementProtectionTest extends TestCase
{
    use Agreements, RefreshDatabase;

    public function test_only_the_customer_can_share_specific_arrangements_and_withdrawal_redacts_all_history(): void
    {
        $this->parties();
        $r = $this->hired($this->opportunity($this->customer, ['private_support' => 'Do not reveal even to selected tutor']));
        $other = $this->hired();
        $url = '/agreements/'.$r->public_id;
        $share = ['operation' => 'share', 'confirmed' => true, 'consent' => 0, 'revision' => 0, 'arrangements' => ['written', 'reading']];
        $this->acting($this->tutor)->postJson($url, $share)->assertForbidden();
        $this->acting($this->customer)->postJson($url, ['confirmed' => false] + $share)->assertUnprocessable();
        $this->postJson($url, ['arrangements' => ['arbitrary private note']] + $share)->assertUnprocessable();
        $this->postJson($url, $share)->assertOk();
        $this->postJson($url, $share)->assertConflict();
        $id = DB::table('agreement_consents')->sole()->id;
        $this->assertDatabaseCount('observation_decisions', 0);
        $this->acting($this->tutor)->postJson($url.'/read')->assertOk()
            ->assertJsonPath('consent.arrangements', ['written', 'reading'])->assertDontSee('Do not reveal');
        $this->postJson('/agreements/'.$other->public_id.'/read')->assertOk()->assertJsonPath('consent', null);
        $this->postJson('/agreements/'.$other->public_id, ['consent' => $id] + $this->submission())->assertConflict();
        $this->submit($r, ['consent' => $id]);
        $this->sign($this->customer, $r);
        $revoke = ['operation' => 'revoke', 'revision' => 1, 'consent' => $id];
        $this->postJson($url, $revoke)->assertForbidden();
        $this->acting($this->customer)->postJson($url, $revoke)->assertOk();
        $this->acting($this->tutor)->postJson($url.'/read')->assertOk()->assertDontSee('Do not reveal')
            ->assertJsonPath('consent', null)->assertJsonPath('history.0.consent.arrangements', null)->assertJsonPath('history.0.review', true);
        $this->postJson($url.'/accept', $this->confirmation())->assertConflict();
        $this->acting($this->customer)->postJson($url, ['revision' => 1] + $share)->assertConflict();
        $this->postJson($url, ['revision' => 1, 'consent' => $id] + $share)->assertOk();
        $newId = $this->desk($r)['consent']['id'];
        self::assertNotSame($id, $newId);
        $this->postJson($url, $revoke)->assertConflict();
        $this->submit($r, ['revision' => 1, 'consent' => $newId]);
        $this->sign($this->tutor, $r, 2);
        $this->sign($this->customer, $r, 2);
        $this->postJson($url, ['revision' => 2, 'consent' => $newId] + $revoke)->assertOk();
        $view = $this->desk($r, $this->tutor);
        self::assertSame(2, $view['active']);
        self::assertTrue($view['history'][0]['review']);
        self::assertSame([null, null], array_column(array_column($view['history'], 'consent'), 'arrangements'));
        $this->assertDatabaseHas('agreement_revisions', ['revision' => 2, 'consent_id' => $newId]);
        foreach (['agreement_consents', 'access_events', 'jobs'] as $table) {
            $payload = DB::table($table)->get()->toJson();
            self::assertStringNotContainsString('written', $payload);
            self::assertStringNotContainsString('Do not reveal', $payload);
        }
    }

    public function test_accepted_history_has_no_edit_delete_or_append_path(): void
    {
        $this->parties();
        $r = $this->hired();
        $this->submit($r);
        $this->sign($this->customer, $r);
        $this->rejectSql("INSERT INTO agreement_finalizations (request_id,edition,revision) VALUES ($r->id,1,1)", '23503');
        $this->rejectSql("INSERT INTO agreement_acceptances (request_id,revision,side) VALUES ($r->id,1,'customer')", '23505');
        $this->sign($this->tutor, $r);
        $original = $this->desk($r)['history'][0];
        foreach ([
            "UPDATE agreement_revisions SET quote=jsonb_set(quote,'{total}','1')",
            "UPDATE agreement_revisions SET quote=jsonb_set(quote,'{allocations,0}','10000')",
            "UPDATE agreement_revisions SET terms=jsonb_set(terms,'{lessons,1,minutes}','1')",
            'UPDATE agreement_acceptances SET accepted_at=clock_timestamp()',
            'DELETE FROM agreement_acceptances',
            'DELETE FROM agreement_revisions',
            'DELETE FROM agreement_finalizations',
            'TRUNCATE request_requirements',
            'UPDATE agreement_finalizations SET finalized_at=clock_timestamp()',
            "INSERT INTO request_requirements (revision_id,user_id,grade,subject)
              SELECT id,$r->customer_id,'gradeTen','subjectMath' FROM request_revisions WHERE request_id=$r->id",
        ] as $sql) {
            $this->rejectSql($sql, 'P0001');
        }
        $this->commission(1);
        $this->conditions(1);
        User::whereKey($this->customer->id)->update(['name' => 'Changed afterwards']);
        self::assertSame($original, $this->desk($r)['history'][0]);
        $this->destination(1, '0700000022');
        $after = $this->desk($r)['history'][0];
        self::assertSame(array_replace($original, ['review' => true]), $after);
        self::assertSame(1, $after['quote']['destination']['version']);
        self::assertSame(4000, $after['quote']['commission']);
        self::assertSame(76000, $after['quote']['net']);
        $this->destination(2, null);
        self::assertSame($after, $this->desk($r)['history'][0]);
    }

    private function rejectSql(string $sql, string $code): void
    {
        try {
            DB::transaction(static fn () => DB::statement($sql));
            self::fail('PostgreSQL must reject invalid or destructive changes to recorded terms.');
        } catch (QueryException $failure) {
            self::assertSame($code, $failure->getCode(), $sql);
        }
    }

    public function test_finalization_audit_fault_rolls_back_signature_and_queue_before_a_clean_retry(): void
    {
        $this->parties();
        $r = $this->hired();
        $this->submit($r);
        $this->sign($this->customer, $r);
        $jobs = DB::table('jobs')->count();
        DB::statement("ALTER TABLE access_events ADD CONSTRAINT fault CHECK (action <> 'agreement.finalized') NOT VALID");
        try {
            $this->sign($this->tutor, $r);
            self::fail('The second signature and finalization must fail together.');
        } catch (QueryException $failure) {
            self::assertSame('23514', $failure->getCode());
        }
        $this->assertDatabaseCount('agreement_acceptances', 1);
        $this->assertDatabaseCount('agreement_finalizations', 0);
        $this->assertDatabaseCount('jobs', $jobs);
        $this->assertDatabaseMissing('access_events', ['action' => 'agreement.finalized']);
        DB::statement('ALTER TABLE access_events DROP CONSTRAINT fault');
        $this->sign($this->tutor, $r);
        $this->sign($this->tutor, $r);
        $this->assertDatabaseCount('jobs', $jobs + 2);
        $this->assertDatabaseCount('agreement_acceptances', 2);
        $this->assertDatabaseCount('agreement_finalizations', 1);
    }

    public function test_only_an_independently_approved_fixture_can_agree_without_a_wallet_or_policy(): void
    {
        $this->parties(false);
        $this->conditions();
        $r = $this->hired();
        $zero = $this->submission();
        $zero['amount'] = '0.00';
        $zero['policy'] = $zero['destination'] = 0;
        foreach ($zero['lessons'] as $key => $lesson) {
            unset($zero['lessons'][$key]['allocation']);
        }
        $url = '/agreements/'.$r->public_id;
        $this->acting($this->customer)->postJson($url, $zero)->assertUnprocessable();
        app(AccessAudit::class)->record($this->owner, 'demo.voluntary', 'marketplace', $r->id);
        $this->postJson($url, $zero)->assertOk();
        $this->sign($this->customer, $r);
        $this->sign($this->tutor, $r);
        $desk = $this->desk($r);
        self::assertTrue($desk['voluntary']);
        $quote = $desk['history'][0]['quote'];
        self::assertSame([0, 0, 0, [], null], [$quote['total'], $quote['commission'], $quote['net'], $quote['units'], $quote['destination']]);
        $this->assertDatabaseCount('agreement_finalizations', 1);
    }

    public function test_retried_notifications_reveal_no_private_terms_and_settle_nothing(): void
    {
        $this->parties();
        $r = $this->hired();
        $this->submit($r);
        Http::fake();
        Queue::fake([DeliverNotification::class]);
        $this->sign($this->customer, $r);
        $this->sign($this->customer, $r);
        $this->sign($this->tutor, $r);
        $this->sign($this->tutor, $r);
        Queue::assertPushed(DeliverNotification::class, 3);
        foreach (Queue::pushed(DeliverNotification::class) as $job) {
            $job->handle();
            $job->handle();
        }
        $this->assertDatabaseCount('agreement_finalizations', 1);
        self::assertSame(2, DB::table('notifications')->where('type', 'agreement.finalized')->count());
        self::assertSame(1, DB::table('notifications')->where('type', 'agreement.accepted')->count());
        $details = DB::table('notifications')->where('type', 'like', 'agreement.%')->pluck('data');
        foreach ($details as $payload) {
            self::assertSame([], json_decode($payload, true, flags: JSON_THROW_ON_ERROR));
        }
        $this->assertDatabaseCount('observation_requests', 0);
        $this->assertDatabaseCount('observation_decisions', 0);
        self::assertSame('hired', $r->refresh()->status);
        Http::assertNothingSent();
    }
}
