<?php

declare(strict_types=1);

namespace Tests\Feature\Participation;

use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Family\RequestGuardianLink;
use App\Actions\Observation\WithdrawObserverConsent;
use App\Jobs\DeliverNotification;
use App\Queries\ParticipationSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ParticipationInboxTest extends TestCase
{
    use ObservationFixtures, RefreshDatabase;

    public function test_worker_discards_stale_requests_and_replays_no_duplicate_or_private_details(): void
    {
        $sender = $this->participant('Almaz');
        $learner = $this->participant('Hana');
        Queue::fake([DeliverNotification::class]);
        $request = app(RequestGuardianLink::class)->execute($sender, $learner->mobile);
        $summary = app(ParticipationSummary::class);
        self::assertSame(1, $summary->for($learner)['requests']);
        self::assertSame(0, $summary->for($sender)['learners']);
        app(ChangeGuardianLink::class)->execute($learner, $request->id, 'accept');
        self::assertSame(1, $summary->for($sender)['learners']);
        self::assertSame(0, $summary->for($learner)['requests']);
        app(ChangeGuardianLink::class)->execute($learner, $request->id, 'revoke');
        self::assertSame(0, $summary->for($sender)['learners']);
        foreach (Queue::pushed(DeliverNotification::class) as $job) {
            $job->handle();
            $job->handle();
        }
        $this->assertDatabaseCount('notifications', 1);
        $notice = $sender->notifications()->sole();
        self::assertSame('guardian.revoked', $notice->type);
        self::assertSame([], $notice->data);
        $events = DB::table('access_events')->where('target', 'participation')->orderBy('id')->get();
        self::assertSame(['guardian.requested', 'guardian.accepted', 'guardian.revoked'], $events->pluck('action')->all());
        self::assertStringNotContainsString($learner->name, $events->toJson());
        self::assertStringNotContainsString($learner->mobile, $events->toJson());
        $this->asParticipant($learner)->get('/notifications')->assertDontSee((string) $notice->getKey());
    }

    public function test_late_worker_cannot_send_outdated_approval_or_deliver_to_suspended_member(): void
    {
        $guardian = $this->participant();
        $learner = $this->participant();
        $host = $this->participant('Host', 'tutor');
        $roster = $this->roster($guardian, [$this->link($guardian, $learner)]);
        $revision = $this->arrange($guardian, $roster, $host);
        Queue::fake([DeliverNotification::class]);
        $request = $this->observe($guardian, $revision);
        $summary = app(ParticipationSummary::class);
        self::assertSame(1, $summary->for($host)['decisions']);
        $this->accept($request, $learner, $host);
        self::assertSame(0, $summary->for($host)['decisions']);
        app(WithdrawObserverConsent::class)->execute($learner, $request->id);
        $guardian->forceFill(['suspended_at' => now()])->save();
        foreach (Queue::pushed(DeliverNotification::class) as $job) {
            $job->handle();
        }
        $this->assertDatabaseCount('notifications', 1);
        self::assertSame('observation.host', $host->notifications()->sole()->type);
    }
}
