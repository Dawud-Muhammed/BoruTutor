<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Actions\Access\ManageGrants;
use App\Actions\Access\ManageRoles;
use App\Actions\Media\ChangeTutorEvidence;
use App\Actions\Media\ReadTutorEvidence;
use App\Actions\Profiles\PublishProfile;
use App\Actions\Profiles\SubmitProfile;
use App\Actions\Profiles\UpdateTutorDetails;
use App\Actions\Verification\ReviewSubmission;
use App\Enums\AccountCategory;
use App\Models\MemberProfile;
use App\Models\ProfileSubmission;
use App\Models\User;
use App\Policies\VerificationPolicy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait ProfileFixtures
{
    /** @return array<string,mixed> */
    protected function tutorDraft(int $version = 0): array
    {
        return [
            'version' => $version, 'headline' => 'Small group mathematics',
            'biography' => 'Hana teaches mathematics. A lesson costs 250 ETB.',
            'rate' => '250.00', 'unit' => 'hour', 'timezone' => 'Africa/Addis_Ababa',
            'qualifications' => [['title' => 'Mathematics', 'institution' => 'Practice College', 'field' => 'Education', 'completed_on' => '2022-03-12']],
            'experience' => [['title' => 'Teaching practice', 'description' => 'I teach geometry.', 'starts_on' => '2023-04-05', 'ends_on' => null]],
            'pairs' => [['subject' => 'subjectMath', 'grade' => 'gradeNine'], ['subject' => 'subjectPhysics', 'grade' => 'gradeEleven']],
            'teaching_language' => ['teachEnglish'], 'method' => ['methodPractice'], 'format' => ['formatOnline', 'formatInPerson'],
            'area' => ['areaBahirDar'], 'accommodation' => ['supportCaptions'],
            'availability' => [['day' => 1, 'start' => '08:00', 'end' => '10:00', 'format' => 'formatOnline'],
                ['day' => 1, 'start' => '10:00', 'end' => '11:00', 'format' => 'formatInPerson']],
        ];
    }

    protected function tutor(User $member): MemberProfile
    {
        $profile = app(UpdateTutorDetails::class)->execute($member, $this->tutorDraft());
        $profile->forceFill(['display_name' => 'Hana', 'introduction' => 'I enjoy learning.'])->save();

        return $profile->refresh();
    }

    protected function staffReviewer(string $kind): User
    {
        $staff = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Staff]);
        $owner = User::where('category', 'owner')->first() ?? User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
        $this->grantVerification($owner, $staff, $kind);

        return $staff->refresh();
    }

    protected function grantVerification(User $owner, User $staff, string $kind): int
    {
        $role = app(ManageRoles::class)->create($owner, 'Reviewer '.Str::random(10), 'Review example submissions', [
            'reviews.view', 'verification.revoke', ...($kind === 'basic' ? ['profiles.review'] : ['tutor_credentials.review', 'tutor_evidence.view']),
        ], 'team');
        $queue = DB::table('review_queues')->where('name', VerificationPolicy::QUEUES[$kind])->value('id');

        return app(ManageGrants::class)->assign($owner, $staff->id, $staff->refresh()->access_version, $role, $queue, null, 'team', 0);
    }

    protected function attachEvidence(User $member): void
    {
        $id = DB::table('tutor_qualifications')->where('user_id', $member->id)->firstOrFail()->id;
        app(ChangeTutorEvidence::class)->execute($member, $id, MemberProfile::findOrFail($member->id)->version,
            UploadedFile::fake()->image('example.png', 640, 360));
    }

    protected function submitProfile(User $member, string $kind): int
    {
        return app(SubmitProfile::class)->execute($member, MemberProfile::findOrFail($member->id)->version, $kind)->id;
    }

    protected function inspectEvidence(User $actor, int $submission): void
    {
        foreach (ProfileSubmission::findOrFail($submission)->snapshot['qualifications'] ?? [] as $row) {
            app(ReadTutorEvidence::class)->execute($actor, $row['evidence_uuid'], $submission);
        }
    }

    protected function decideProfile(User $reviewer, int $id, string $decision): void
    {
        if ($decision === 'approved') {
            $this->inspectEvidence($reviewer, $id);
        }
        app(ReviewSubmission::class)->execute($reviewer, $id, ProfileSubmission::findOrFail($id)->revision, $decision, 'Human review complete.', 'Confidential staff note.');
    }

    protected function publishedTutor(User $member): MemberProfile
    {
        $profile = $this->tutor($member);
        $this->attachEvidence($member);
        $id = $this->submitProfile($member, 'tutor');
        $this->decideProfile($this->staffReviewer('tutor'), $id, 'approved');
        app(PublishProfile::class)->execute($member, $profile->refresh()->version, true);

        return $profile->refresh();
    }
}
