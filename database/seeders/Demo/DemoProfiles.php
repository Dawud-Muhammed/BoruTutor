<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\Media\ChangeTutorEvidence;
use App\Actions\Media\ReadTutorEvidence;
use App\Actions\Profiles\PublishProfile;
use App\Actions\Profiles\SubmitProfile;
use App\Actions\Profiles\UpdateMemberProfile;
use App\Actions\Profiles\UpdateTutorDetails;
use App\Actions\Verification\ReviewSubmission;
use App\Models\MemberProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final readonly class DemoProfiles
{
    public function __construct(
        private UpdateMemberProfile $members,
        private UpdateTutorDetails $tutors,
        private ChangeTutorEvidence $evidence,
        private ReadTutorEvidence $read,
        private SubmitProfile $submit,
        private ReviewSubmission $review,
        private PublishProfile $publish,
    ) {}

    /** @param array<string,User> $accounts */
    public function create(string $key, User $member, array $accounts): void
    {
        DemoEnvironment::credentialsPath();
        if (in_array($key, ['member', 'no-profile', 'guardian', 'second-guardian'], true)) {
            return;
        }
        if (isset(DemoScenarios::COMMUNITY[$key])) {
            $key = 'basic-approved';
        }
        if (str_starts_with($key, 'basic-')) {
            $this->basic($key, $member, $accounts['basic-reviewer'] ?? null);

            return;
        }

        $profile = $this->members->execute($member, 0, $member->name, 'I am preparing to share my teaching experience.');
        if ($key === 'aspiring') {
            return;
        }
        $offer = isset(DemoDiscovery::TUTORS[$key]) || isset(DemoDiscovery::EXCLUDED[$key])
            ? DemoDiscovery::draft($key, $profile->version)
            : self::draft($key, $profile->version);
        $profile = $this->tutors->execute($member, $offer);
        DemoServiceAreas::assign($key, $member);
        if ($key === 'tutor-draft') {
            return;
        }
        $reviewer = $accounts['tutor-reviewer'];
        $qualification = DB::table('tutor_qualifications')->where('user_id', $member->id)->firstOrFail();
        $this->attach($member, $profile, $qualification->id, $qualification->field, 'First submission');
        $submission = $this->submit->execute($member, $profile->refresh()->version, 'tutor');
        if (in_array($key, ['tutor-pending', 'local-pending'], true)) {
            return;
        }

        $this->read->execute($reviewer, $submission->snapshot['qualifications'][0]['evidence_uuid'], $submission->id);
        if (in_array($key, ['tutor-rejected', 'tutor-resubmitted'], true)) {
            $this->review->execute($reviewer, $submission->id, $submission->revision, 'rejected', 'Demo review. Please provide a corrected sample.');
            if ($key === 'tutor-resubmitted') {
                $this->attach($member, $profile->refresh(), $qualification->id, $qualification->field, 'Corrected submission');
                $this->submit->execute($member, $profile->refresh()->version, 'tutor');
            }

            return;
        }

        $this->review->execute($reviewer, $submission->id, $submission->revision, 'approved', 'Simulated review of the fictional sample.');
        DemoDiscovery::portrait($key, $member, $profile);
        if (! in_array($key, ['tutor-private', 'local-private'], true)) {
            $this->publish->execute($member, $profile->refresh()->version, true);
        }
        if (in_array($key, ['tutor-revoked', 'local-revoked'], true)) {
            $this->review->execute($reviewer, $submission->id, $submission->revision, 'revoked', 'Demo withdrawal after a second review.');
        }
        if ($key === 'local-suspended') {
            $member->forceFill(['suspended_at' => now()])->save();
        }
    }

    private function basic(string $key, User $member, ?User $reviewer): void
    {
        $profile = $this->members->execute($member, 0, $member->name, match ($key) {
            'basic-draft' => null,
            'basic-pending' => 'I am revising English and geography for Grade 10.',
            'basic-approved' => 'I enjoy solving algebra problems with other learners.',
            default => 'I will finish this introduction later.',
        });
        if ($reviewer === null || $key === 'basic-draft') {
            return;
        }
        $submission = $this->submit->execute($member, $profile->version, 'basic');
        if ($key !== 'basic-pending') {
            $approve = $key === 'basic-approved';
            $this->review->execute($reviewer, $submission->id, $submission->revision,
                $approve ? 'approved' : 'rejected', $approve ? 'Demo profile approved.' : 'Please add your learning goals.');
        }
    }

    private function attach(User $member, MemberProfile $profile, int $id, string $field, string $edition): void
    {
        $image = imagecreatetruecolor(720, 240);
        if (! $image) {
            throw new \RuntimeException('Cannot generate sample evidence.');
        }
        imagefill($image, 0, 0, 0xFFFFFF);
        foreach (['FICTIONAL DEMO ONLY / NOT A CERTIFICATE', $member->name, $field, $edition] as $i => $line) {
            imagestring($image, 5, 32, 30 + 50 * $i, $line, $i ? 0x111C33 : 0xB83E1B);
        }
        ob_start();
        try {
            imagepng($image);
            $file = UploadedFile::fake()->createWithContent('sample.png', (string) ob_get_contents());
        } finally {
            ob_end_clean();
        }
        $this->evidence->execute($member, $id, $profile->version, $file);
    }

    /** @return array<string,mixed> */
    private static function draft(string $key, int $version): array
    {
        [$field, $rate, $pairs, $lesson, $day] = match ($key) {
            'online' => ['Physics', '360.00', [['subjectPhysics', 'gradeTwelve']], 'We work through motion and electricity questions together.', 1],
            'in-person' => ['Biology', '280.00', [['subjectBiology', 'gradeTen']], 'We use diagrams to explore cells and plant systems.', 2],
            'hybrid' => ['Mathematics and physics', '390.50', [['subjectMath', 'gradeNine'], ['subjectMath', 'gradeTen'], ['subjectPhysics', 'gradeEleven']], 'We connect algebra to mechanics through worked examples.', 3],
            'tutor-private' => ['Geography', '300.00', [['subjectGeography', 'gradeEleven']], 'We practise map reading and discuss the climate of Ethiopia.', 4],
            'tutor-rejected', 'tutor-resubmitted' => ['English', '260.00', [['subjectEnglish', 'gradeNine']], 'We build confidence in written and spoken English.', 5],
            default => ['Chemistry', '325.00', [['subjectChemistry', 'gradeTwelve']], 'We practise balancing equations before working on reaction rates.', 6],
        };
        $online = $key !== 'in-person';
        $inPerson = in_array($key, ['hybrid', 'in-person'], true);
        $hours = [];
        if ($online) {
            $hours[] = ['day' => $day, 'start' => '16:00', 'end' => '18:00', 'format' => 'formatOnline'];
        }
        if ($inPerson) {
            $hours[] = ['day' => $day, 'start' => '10:30', 'end' => '12:30', 'format' => 'formatInPerson'];
        }

        return [
            'version' => $version, 'headline' => $field.' lessons', 'biography' => $lesson,
            'rate' => $rate, 'unit' => 'hour', 'timezone' => 'Africa/Addis_Ababa',
            'qualifications' => [[
                'title' => $field.' education', 'institution' => 'Fictional Demo College',
                'field' => $field, 'completed_on' => '2021-07-15',
            ]],
            'experience' => [['title' => $field.' tutor', 'description' => $lesson, 'starts_on' => '2022-02-01']],
            'pairs' => array_map(static fn ($pair) => ['subject' => $pair[0], 'grade' => $pair[1]], $pairs),
            'teaching_language' => $online ? ['teachAmharic', 'teachEnglish'] : ['teachAmharic', 'teachOromo'],
            'method' => $online ? ['methodExamples', 'methodPractice'] : ['methodDiscussion'],
            'area' => $inPerson ? ['areaBahirDar'] : [],
            'format' => array_column($hours, 'format'), 'availability' => $hours,
            'accommodation' => [...($online ? ['supportCaptions', 'supportText'] : []), ...($inPerson ? ['supportStepFree', 'supportPrint'] : [])],
        ];
    }
}
