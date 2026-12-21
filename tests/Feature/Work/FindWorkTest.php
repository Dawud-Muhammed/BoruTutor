<?php

declare(strict_types=1);

namespace Tests\Feature\Work;

use App\Actions\Family\SaveFamilyRoster;
use App\Actions\Requests\CloseTutoringRequest;
use App\Models\MemberProfile;
use App\Queries\Work\FindWork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\OfferFixtures;
use Tests\TestCase;

final class FindWorkTest extends TestCase
{
    use OfferFixtures, RefreshDatabase;

    public function test_only_current_authorized_requirements_are_listed_or_counted_anywhere(): void
    {
        $author = $this->participant('Private publisher');
        $tutor = $this->participant('Private tutor', 'tutor');
        $draft = $this->draftRequest($author);
        $direct = $this->opportunity($author, ['target' => MemberProfile::findOrFail($tutor->id)->public_id, 'title' => 'Special geometry request']);
        $close = app(CloseTutoringRequest::class);
        $hidden = [$draft, $direct];
        foreach (['withdrawn', 'closed'] as $state) {
            $row = $this->openRequest($author);
            $hidden[] = $close->execute($author, $row->public_id, $row->version, $state);
        }
        $request = $this->opportunity($author, ['private_support' => 'Private requirements', 'amount' => '405.15']);
        $this->apply($tutor, $request);
        $home = $this->get('/')->assertOk()->inertiaProps('work');
        $listing = $this->get('/find-work')->assertOk()->inertiaProps('results');
        self::assertSame(1, $listing['total']);
        self::assertSame([$request->public_id], array_column($home, 'publicId'));
        self::assertSame($home, $listing['items']);
        self::assertSame(1, $home[0]['proposalCount']);
        self::assertFalse($home[0]['applied']);
        self::assertSame(0, $this->get('/find-work?q=special')->inertiaProps('results.total'));
        foreach ($hidden as $row) {
            $this->get('/find-work/'.$row->public_id)->assertNotFound();
        }
        $detail = $this->get('/find-work/'.$request->public_id)->assertOk()->inertiaProps('item');
        self::assertSame('405.15', $detail['total']);
        self::assertSame('Solve equations independently.', $detail['objective']);
        self::assertArrayNotHasKey('objective', $home[0]);
        foreach (['author_id', 'payer_id', 'user_id', 'creator_id', 'customer_id', 'tutor_id', 'private_support', 'message', 'invitation'] as $field) {
            self::assertArrayNotHasKey($field, $detail);
        }
        $serialized = json_encode([$home, $detail], JSON_THROW_ON_ERROR);
        foreach (['Private publisher', 'Private tutor', 'Private requirements', $author->mobile, $tutor->mobile, 'I can explain this topic.'] as $value) {
            self::assertStringNotContainsString($value, $serialized);
        }
        $this->asParticipant($tutor);
        self::assertTrue($this->get('/find-work')->inertiaProps('results.items.0.applied'));
        self::assertFalse($this->get('/find-work')->inertiaProps('results.items.0.creator'));
        DB::table('users')->where('id', $author->id)->update(['suspended_at' => now()]);
        self::assertSame(0, $this->get('/find-work')->inertiaProps('results.total'));
        self::assertSame([], $this->get('/')->inertiaProps('work'));
        $this->get('/find-work/'.$request->public_id)->assertNotFound();
    }

    public function test_pagination_is_stable_and_the_homepage_fills_gaps_after_authority_is_revoked(): void
    {
        $author = $this->participant();
        $ids = [];
        for ($i = 0; $i < 8; $i++) {
            $ids[] = $this->openRequest($author)->public_id;
        }
        $blocked = $this->participant();
        for ($i = 0; $i < 4; $i++) {
            $this->openRequest($blocked);
        }
        DB::table('users')->where('id', $blocked->id)->update(['suspended_at' => now()]);
        DB::table('tutoring_requests')->update(['published_at' => now()]);
        $listing = app(FindWork::class);
        self::assertSame(array_slice(array_reverse($ids), 0, 3), array_column($listing->latest(null), 'publicId'));
        $first = $listing->search();
        self::assertSame(8, $first['total']);
        self::assertSame(2, $first['last']);
        self::assertSame(array_reverse($ids), array_column([...$first['items'], ...$listing->search(['page' => 2])['items']], 'publicId'));
        self::assertSame($first, $listing->search(['page' => 998]));
        self::assertSame(array_slice($ids, 0, 6), array_column($listing->search(['sort' => 'oldest'])['items'], 'publicId'));
    }

    public function test_keyword_in_any_supported_subject_language_and_combined_filters(): void
    {
        $owner = $this->participant();
        $this->openRequest($owner);
        $local = $this->openRequest($owner, ['format' => 'formatInPerson', 'area' => 'areaBahirDar', 'unit' => 'session', 'sessions' => 1, 'frequency' => 1, 'language' => 'teachEnglish']);
        $query = ['posted' => ['student'], 'unit' => ['session'], 'kind' => ['individual'], 'language' => 'teachEnglish',
            'area' => 'areaBahirDar', 'format' => ['formatInPerson'], 'grade' => 'gradeTen'];
        foreach (['quadratic', 'equations', 'MATHEMATICS', __('support.subjectMath', [], 'am')] as $keyword) {
            $results = $this->get('/find-work?'.http_build_query(['q' => $keyword] + $query))->assertOk()->inertiaProps('results');
            self::assertSame(1, $results['total']);
            self::assertSame($local->public_id, $results['items'][0]['publicId']);
        }
        self::assertSame(0, $this->get('/find-work?posted=guardian')->inertiaProps('results.total'));
        self::assertSame(0, $this->get('/find-work?unit=week')->inertiaProps('results.total'));
        foreach (['lat=10', 'q=11.9902,37.5234', 'q=foo@example.test', 'q=0912345678', 'q[]=x', 'subject=inactive', 'sort=private',
            'kind[]=person', 'unit[]=hour&unit[]=hour', 'page=-1', 'status=closed', 'support[]=supportText'] as $invalid) {
            $this->getJson('/find-work?'.$invalid)->assertUnprocessable()->assertExactJson(['error' => 'dsInvalid']);
        }
        $this->get('/find-work?area=private')->assertRedirect('/find-work')->assertSessionHas('workIssue', 'dsInvalid');
        DB::table('reference_values')->where('code', 'areaBahirDar')->update(['active' => false]);
        $this->getJson('/find-work?area=areaBahirDar')->assertUnprocessable();
        self::assertSame([], $this->get('/find-work')->inertiaProps('places'));
        DB::table('reference_values')->where('code', 'gradeTen')->update(['active' => false]);
        self::assertSame(0, $this->get('/find-work')->inertiaProps('results.total'));
    }

    public function test_mixed_family_matches_same_requirement_once_and_computes_exact_per_learner_total(): void
    {
        $owner = $this->participant();
        $a = $this->link($owner, $this->participant());
        $b = $this->link($owner, $this->participant());
        $family = app(SaveFamilyRoster::class)->execute($owner, ['version' => 0, 'format' => 'formatOnline', 'language' => 'teachEnglish', 'payer' => 0,
            'customer' => $a, 'learners' => [
                ['link' => $a, 'grade' => 'gradeNine', 'subjects' => ['subjectMath']],
                ['link' => $b, 'grade' => 'gradeEleven', 'subjects' => ['subjectPhysics']],
            ]]);
        $this->openRequest($owner, ['kind' => 'family', 'source' => $family->id, 'source_version' => $family->version,
            'subject' => null, 'grade' => null, 'per_person' => true, 'amount' => '300.15']);
        $search = app(FindWork::class);
        self::assertSame(0, $search->search(['subject' => 'subjectMath', 'grade' => 'gradeEleven'])['total']);
        $matches = $search->search(['posted' => ['guardian'], 'kind' => ['family'], 'grade' => 'gradeNine', 'subject' => 'subjectMath']);
        self::assertSame(1, $matches['total']);
        $card = $matches['items'][0];
        self::assertSame('600.30', $card['total']);
        self::assertSame('300.15', $card['each']);
        self::assertSame(2, $card['count']);
        self::assertCount(2, $card['pairs']);
        foreach ($card['pairs'] as $pair) {
            self::assertEqualsCanonicalizing(['grade', 'subject'], array_keys($pair));
        }
        DB::table('family_rosters')->where('id', $family->id)->increment('version');
        self::assertSame(0, $search->search()['total']);
        self::assertSame([], $search->latest(null));
    }
}
