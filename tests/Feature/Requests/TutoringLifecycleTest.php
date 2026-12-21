<?php

declare(strict_types=1);

namespace Tests\Feature\Requests;

use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Family\RequestGuardianLink;
use App\Actions\Family\SaveFamilyRoster;
use App\Actions\Groups\CreateStudyGroup;
use App\Actions\Groups\DecideGroupInvitation;
use App\Actions\Groups\InviteGroupMember;
use App\Actions\Requests\CloseTutoringRequest;
use App\Actions\Requests\PublishTutoringRequest;
use App\Actions\Requests\SaveTutoringRequest;
use App\Models\TutoringRequest;
use App\Queries\Requests\RequestAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Participation\ObservationFixtures;
use Tests\Support\RequestFixtures;
use Tests\TestCase;

final class TutoringLifecycleTest extends TestCase
{
    use ObservationFixtures,RefreshDatabase,RequestFixtures;

    public function test_creation_and_publication_retries_keep_one_request_and_revision_history(): void
    {
        $owner = $this->participant();
        $data = $this->requestData(['private_support' => 'Private detail']);
        $save = app(SaveTutoringRequest::class);
        $r = $save->execute($owner, $data);
        self::assertSame($r->id, $save->execute($owner, $data)->id);
        self::assertNotSame('Private detail', DB::table('request_revisions')->value('private_support'));
        $publish = app(PublishTutoringRequest::class);
        $open = $publish->execute($owner, $r->public_id, 1);
        self::assertSame(2, $publish->execute($owner, $r->public_id, 1)->version);
        self::assertSame(1, DB::table('access_events')->where('action', 'request.published')->count());
        $revision = $save->execute($owner, $this->requestData(['amount' => '327.05']), $r->public_id, $open->version);
        self::assertSame([40000, 32705], DB::table('request_revisions')->orderBy('revision')->pluck('amount_santim')->all());
        self::assertSame(2, $revision->revision);
        $closed = app(CloseTutoringRequest::class)->execute($owner, $r->public_id, $revision->version, 'closed');
        self::assertSame('closed', $closed->status);
        $this->expectException(HttpException::class);
        $save->execute($owner, $this->requestData(), $r->public_id, $closed->version);
    }

    public function test_incomplete_private_draft_can_be_withdrawn_but_not_published(): void
    {
        $owner = $this->participant();
        $r = $this->draftRequest($owner, ['brief' => null, 'amount' => null]);
        try {
            app(PublishTutoringRequest::class)->execute($owner, $r->public_id, $r->version);
            self::fail('Incomplete draft published');
        } catch (ValidationException $failure) {
            self::assertArrayHasKey('amount', $failure->errors());
        }
        self::assertSame('withdrawn', app(CloseTutoringRequest::class)->execute($owner, $r->public_id, 1, 'withdrawn')->status);
        self::assertNull($r->refresh()->published_at);
    }

    public function test_invalid_money_contacts_schedule_and_reference_choices_leave_no_records(): void
    {
        $owner = $this->participant();
        foreach ([['amount' => '0'], ['amount' => '-0.01'], ['amount' => '4.245'], ['amount' => '10000000000000'],
            ['unit' => 'year'], ['unit' => 'week'], ['unit' => 'session'], ['end' => '16:45'], ['start_date' => '2025-02-30'],
            ['duration' => 0], ['frequency' => 3], ['days' => []], ['subject' => 'gradeTen'], ['grade' => 'gradeXYZ'],
            ['private_support' => ['injected']], ['payer_id' => 1], ['area' => 'areaAirport'],
            ['brief' => 'Meet at 11.83611, 37.38123'], ['title' => 'Call +251 912 345 678'],
            ['objective' => 'Message me via example@example.test'], ['brief' => 'Go to https://meet.google.com/foo'],
            ['brief' => 'My son has ADHD'], ['title' => 'House number 37'], ['brief' => 'At Sunrise School']] as $invalid) {
            try {
                $this->draftRequest($owner, $invalid);
                self::fail('Unexpected draft');
            } catch (ValidationException $error) {
                self::assertNotEmpty($error->errors());
            }
        }
        self::assertSame(0, TutoringRequest::count());
    }

    public function test_accepted_link_is_required_and_revocation_removes_authority(): void
    {
        $owner = $this->participant();
        $child = $this->participant();
        $other = $this->participant();
        $link = app(RequestGuardianLink::class)->execute($owner, $child->mobile);
        $terms = ['kind' => 'linked', 'source' => $link->id];
        foreach ([$owner, $other] as $actor) {
            try {
                $this->draftRequest($actor, $terms);
                self::fail('Forged link');
            } catch (HttpException $error) {
                self::assertSame(403, $error->getStatusCode());
            }
        }
        app(ChangeGuardianLink::class)->execute($child, $link->id, 'accept');
        $r = $this->openRequest($owner, $terms);
        self::assertSame($child->id, $r->customer_id);
        self::assertSame($owner->id, $r->payer_id);
        self::assertTrue(app(RequestAuthority::class)->current()->exists());
        app(ChangeGuardianLink::class)->execute($child, $link->id, 'revoke');
        self::assertFalse(app(RequestAuthority::class)->current()->exists());
    }

    public function test_mixed_family_uses_plan_roles_and_preserves_distinct_subject_grade_pairs(): void
    {
        $owner = $this->participant();
        $child = $this->participant();
        $a = $this->link($owner, $child);
        $b = $this->link($owner, $this->participant());
        $roster = app(SaveFamilyRoster::class)->execute($owner, ['version' => 0, 'format' => 'formatOnline', 'language' => 'teachEnglish',
            'payer' => 0, 'customer' => $a, 'learners' => [
                ['link' => $a, 'grade' => 'gradeNine', 'subjects' => ['subjectMath']],
                ['link' => $b, 'grade' => 'gradeEleven', 'subjects' => ['subjectPhysics']],
            ]]);
        $r = $this->openRequest($owner, ['kind' => 'family', 'source' => $roster->id, 'source_version' => 1,
            'subject' => null, 'grade' => null, 'per_person' => true]);
        self::assertSame($child->id, $r->customer_id);
        self::assertSame($owner->id, $r->payer_id);
        self::assertSame('gradeEleven', DB::table('request_requirements')->where('subject', 'subjectPhysics')->value('grade'));
        self::assertSame('gradeNine', DB::table('request_requirements')->where('subject', 'subjectMath')->value('grade'));
        $this->expectException(HttpException::class);
        app(CloseTutoringRequest::class)->execute($owner, $r->public_id, $r->version, 'closed');
    }

    public function test_only_leader_may_post_after_a_participant_accepts(): void
    {
        $leader = $this->participant('Leader', 'basic');
        $other = $this->participant('Other', 'basic');
        $group = app(CreateStudyGroup::class)->execute($leader, ['name' => 'Science club', 'objective' => 'Explore forces together.',
            'language' => 'teachEnglish', 'format' => 'formatOnline', 'grade' => 'gradeTen', 'subject' => 'subjectPhysics']);
        $data = ['source' => $group->id, 'kind' => 'group', 'subject' => null, 'grade' => null, 'source_version' => 1];
        $invite = app(InviteGroupMember::class)->execute($leader, $group->id, $other->mobile);
        try {
            $this->draftRequest($leader, $data);
            self::fail('Pending participant');
        } catch (ValidationException $error) {
            self::assertArrayHasKey('source', $error->errors());
        }
        app(DecideGroupInvitation::class)->execute($other, $invite->id, 'accept');
        $data['source_version'] = $group->refresh()->version;
        $r = $this->openRequest($leader, $data);
        self::assertSame(2, DB::table('request_requirements')->count());
        self::assertSame($leader->id, $r->customer_id);
        $this->expectException(HttpException::class);
        $this->draftRequest($other, $data);
    }
}
