<?php

declare(strict_types=1);

namespace Tests\Feature\Family;

use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Family\SaveFamilyRoster;
use App\Models\FamilyRoster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class FamilyRosterTest extends TestCase
{
    use FamilyFixtures,RefreshDatabase;

    public function test_mixed_grade_roster_saves_each_subject_and_customer_separately_without_leaking_other_needs(): void
    {
        $guardian = $this->participant('Guardian');
        $one = $this->participant('First learner');
        $one->forceFill(['accommodations' => ['supportStepFree']])->save();
        $first = $this->link($guardian, $one);
        $second = $this->link($guardian, $this->participant('Second learner'));
        $third = $this->link($guardian, $this->participant('Third learner'));
        $data = $this->preparation($first, $second);
        $data['learners'][] = ['link' => $third->id, 'grade' => 'gradeTwelve', 'subjects' => ['subjectChemistry']];
        $this->asParticipant($guardian)->post('/family/roster', $data)->assertSessionHasNoErrors();
        $roster = FamilyRoster::sole();
        self::assertSame($one->id, $roster->customer_id);
        self::assertSame($guardian->id, $roster->payer_id);
        $this->assertDatabaseCount('family_roster_subjects', 5);
        $this->post('/family/roster', $data)->assertRedirect('/family?roster='.$roster->id);
        $this->assertDatabaseCount('family_rosters', 1);
        $this->get('/family?roster='.$roster->id)->assertInertia(fn (Assert $page) => $page
            ->where('roster.learners.0.grade', 'gradeNine')->where('roster.learners.0.subjects', ['subjectEnglish', 'subjectMath'])
            ->where('roster.learners.1.grade', 'gradeEleven')->where('roster.learners.1.subjects', ['subjectMath', 'subjectPhysics'])
            ->where('roster.learners.2.grade', 'gradeTwelve')->where('roster.learners.2.subjects', ['subjectChemistry'])
            ->where('roster.customer', $first->id)->where('roster.payer', 0)->missing('learners.data.0.accommodations')->missing('roster.payer_id'));
        $data['roster'] = $roster->id;
        $data['version'] = 1;
        $data['customer'] = 0;
        $data['payer'] = $third->id;
        $this->post('/family/roster', $data)->assertSessionHasNoErrors();
        $this->post('/family/roster', $data)->assertSessionHasNoErrors();
        self::assertSame(2, $roster->refresh()->version);
        self::assertSame($guardian->id, $roster->customer_id);
        self::assertSame($third->learner_id, $roster->payer_id);
        $data['language'] = 'teachAmharic';
        $this->post('/family/roster', $data)->assertSessionHasErrors('form');
        $this->asParticipant($one)->get('/family?roster='.$roster->id)->assertNotFound();
        $this->post('/family/roster', $data)->assertNotFound();
    }

    public function test_individual_customer_must_be_the_learner_even_when_guardian_funds_them(): void
    {
        $guardian = $this->participant();
        $link = $this->link($guardian, $this->participant());
        $data = $this->preparation($link);
        $this->asParticipant($guardian)->post('/family/roster', ['customer' => 0] + $data)->assertSessionHasErrors('form');
        $roster = app(SaveFamilyRoster::class)->execute($guardian, $data);
        self::assertSame($link->learner_id, $roster->customer_id);
        self::assertSame($guardian->id, $roster->payer_id);
    }

    public function test_wrong_reference_group_invalid_fields_cross_household_links_and_suspension_reject_entire_plan(): void
    {
        $guardian = $this->participant();
        $learner = $this->participant();
        $first = $this->link($guardian, $learner);
        $second = $this->link($guardian, $this->participant());
        $unrelated = $this->link($this->participant(), $this->participant());
        $this->asParticipant($guardian);
        $data = $this->preparation($first, $second);
        foreach (['learners' => [], 'learners.1.link' => $first->id, 'learners.1.grade' => 'subjectEnglish', 'learners.1.subjects' => ['subjectMath', 'subjectMath'],
            'learners.0.subjects' => ['unknown'], 'format' => 'teachEnglish', 'customer' => $unrelated->id, 'payer' => 4832,
            'learners.0.link' => $unrelated->id, 'learners.0.guardian_id' => $guardian->id, 'approval_authority' => $guardian->id] as $key => $value) {
            $invalid = $data;
            data_set($invalid, $key, $value);
            $this->postJson('/family/roster', $invalid)->assertUnprocessable();
        }
        DB::table('reference_values')->where('code', 'subjectPhysics')->update(['active' => false]);
        $this->postJson('/family/roster', $data)->assertUnprocessable();
        DB::table('reference_values')->where('code', 'subjectPhysics')->update(['active' => true]);
        $learner->forceFill(['suspended_at' => now()])->save();
        $this->postJson('/family/roster', $data)->assertUnprocessable();
        $this->get('/family?learner='.$first->id)->assertNotFound();
        $this->assertDatabaseCount('family_rosters', 0);
        $this->assertDatabaseCount('family_roster_members', 0);
    }

    public function test_switching_learner_reauthorizes_and_revocation_blocks_open_draft_even_if_removed_from_payload(): void
    {
        $guardian = $this->participant();
        $one = $this->participant();
        $first = $this->link($guardian, $one);
        $second = $this->link($guardian, $this->participant());
        $save = app(SaveFamilyRoster::class);
        $roster = $save->execute($guardian, $this->preparation($first));
        $this->asParticipant($guardian)->get('/family?learner='.$first->id)
            ->assertInertia(fn (Assert $page) => $page->where('drafts.total', 1)->where('selected', $first->id));
        $this->get('/family?learner='.$second->id)
            ->assertInertia(fn (Assert $page) => $page->where('drafts.total', 0)->where('selected', $second->id)->where('roster', null));
        $this->get('/family?learner='.$second->id.'&roster='.$roster->id)->assertNotFound();
        app(ChangeGuardianLink::class)->execute($one, $first->id, 'revoke');
        $this->get('/family?learner='.$first->id)->assertNotFound();
        $this->get('/family?roster='.$roster->id)->assertNotFound();
        $this->get('/family')->assertInertia(fn (Assert $page) => $page->where('drafts.total', 0));
        $this->postJson('/family/roster', ['roster' => $roster->id, 'version' => 1] + $this->preparation($second))->assertUnprocessable();
        self::assertSame(1, $roster->refresh()->version);
    }
}
