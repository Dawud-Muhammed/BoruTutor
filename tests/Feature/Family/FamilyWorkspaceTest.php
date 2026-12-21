<?php

declare(strict_types=1);

namespace Tests\Feature\Family;

use App\Actions\Family\SaveFamilyRoster;
use App\Queries\Family\FamilyWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class FamilyWorkspaceTest extends TestCase
{
    use FamilyFixtures,RefreshDatabase;

    public function test_guest_and_authorized_profile_reviewer_have_no_family_permissions(): void
    {
        $guardian = $this->participant('Fictional Guardian');
        $learner = $this->participant('Fictional Learner');
        $link = $this->link($guardian, $learner);
        $data = $this->preparation($link);
        $roster = app(SaveFamilyRoster::class)->execute($guardian, $data);
        $page = '/family?learner='.$link->id.'&roster='.$roster->id;
        $this->getJson($page)->assertUnauthorized();
        $this->asParticipant($this->staffReviewer('basic'))->getJson($page)
            ->assertForbidden()->assertDontSee($learner->name)->assertDontSee($guardian->name);
        $this->postJson('/family/requests', ['mobile' => $learner->mobile])->assertForbidden();
        $this->postJson('/family/links/'.$link->id, ['operation' => 'revoke', 'confirmed' => true])->assertForbidden();
        $this->postJson('/family/roster', ['roster' => $roster->id, 'version' => 1] + $data)->assertForbidden();
        self::assertSame('accepted', $link->refresh()->status);
        self::assertSame(1, $roster->refresh()->version);
    }

    public function test_active_learners_history_and_filtered_drafts_remain_bounded_without_per_person_queries(): void
    {
        $guardian = $this->participant('Example Guardian');
        $first = $this->link($guardian, $this->participant('Example learner 1'));
        $workspace = app(FamilyWorkspace::class);
        app(SaveFamilyRoster::class)->execute($guardian, $this->preparation($first));
        $measure = static function () use ($workspace, $guardian, $first): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $data = $workspace->for($guardian, ['learner' => $first->id]);

                return [count(DB::getQueryLog()), $data];
            } finally {
                DB::disableQueryLog();
            }
        };
        [$small,$one] = $measure();
        for ($i = 2; $i <= 24; $i++) {
            $last = $this->link($guardian, $this->participant('Example learner '.$i));
        }
        [$large,$many] = $measure();
        self::assertSame(1, $one['learners']['total']);
        self::assertSame(24, $many['learners']['total']);
        self::assertCount(20, $many['learners']['data']);
        self::assertCount(12, $many['links']['data']);
        self::assertSame($small, $large);
        self::assertLessThanOrEqual(12, $large);
        $beyond = $workspace->for($guardian, ['learner' => $last->id]);
        self::assertSame($last->id, $beyond['selected']);
        self::assertCount(21, $beyond['learners']['data']);
        self::assertSame(0, $beyond['drafts']['total']);
    }
}
