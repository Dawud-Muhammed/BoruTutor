<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\Media\ChangeProfilePhoto;
use App\Actions\Profiles\SetPublicPortrait;
use App\Models\MemberProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/** Fictional offers. Each row also identifies its own portrait fixture. */
final class DemoDiscovery
{
    public const TUTORS = [
        'local-01' => 'Hewan Tadesse',
        'local-02' => 'Yonas Bekele',
        'local-03' => 'Mahlet Abebe',
        'local-04' => 'Dawit Yilma',
        'local-05' => 'Samrawit Hailu',
        'local-06' => 'Biniam Getachew',
        'local-07' => 'Desta Kebede',
        'local-08' => 'Henok Tesfaye',
        'local-09' => 'Meron Mulu',
        'local-10' => 'Fikru Alemu',
        'local-11' => 'Rahel Belay',
        'local-12' => 'Mekonnen Haile',
        'math-01' => 'Tigist Assefa',
        'math-02' => 'Elias Alemayehu',
        'math-03' => 'Liya Getnet',
        'math-04' => 'Eyob Worku',
        'math-05' => 'Aster Gebru',
        'math-06' => 'Mulugeta Desta',
        'science-01' => 'Mekdes Teshome',
        'science-02' => 'Abel Fikadu',
        'science-03' => 'Almaz Yared',
        'science-04' => 'Samuel Gashaw',
        'science-05' => 'Kalkidan Mamo',
        'science-06' => 'Daniel Zewdu',
    ];

    public const EXCLUDED = [
        'local-pending' => 'Senait Sample',
        'local-suspended' => 'Beka Example',
        'local-private' => 'Kassa Sample',
        'local-revoked' => 'Amina Example',
    ];

    // Subject, grade, format, ETB, basis and a lesson example. Times are advertised local time.
    private const OFFERS = [
        'local-01' => ['Physics', 'Eleven', 'both', 350, 'hour', 'We use paper planes to test predictions about forces and motion.'],
        'local-02' => ['Physics', 'Eleven', 'local', 420, 'hour', 'I use bicycle gears and wheels to explain torque.'],
        'local-03' => ['Physics', 'Eleven', 'both', 300, 'hour', 'We practise drawing ray diagrams for lenses.'],
        'local-04' => ['Physics', 'Eleven', 'local', 450, 'hour', 'We build simple circuits and read voltage graphs together.'],
        'local-05' => ['Physics', 'Eleven', 'local', 600, 'session', 'I use short experiments to introduce sound and wave motion.'],
        'local-06' => ['Physics', 'Eleven', 'both', 390, 'hour', 'We practise making predictions from displacement graphs.'],
        'local-07' => ['Physics', 'Eleven', 'local', 1500, 'week', 'We investigate friction with familiar objects and record our results.'],
        'local-08' => ['Physics', 'Eleven', 'both', 400, 'hour', 'I use sketches and everyday examples to explain heat transfer.'],
        'local-09' => ['Physics', 'Eleven', 'local', 520, 'hour', 'We trace the energy changes in a pendulum.'],
        'local-10' => ['Physics', 'Eleven', 'local', 340, 'hour', 'I use diagrams to connect speed, acceleration and time.'],
        'local-11' => ['Physics', 'Eleven', 'local', 4000, 'month', 'We look at pressure and buoyancy through the example of a boat.'],
        'local-12' => ['Physics', 'Eleven', 'local', 500, 'session', 'We model momentum in collisions and check our calculations.'],
        'math-01' => ['Mathematics', 'Ten', 'online', 320, 'hour', 'We graph a quadratic and use the curve to check its roots.'],
        'math-02' => ['Mathematics', 'Ten', 'online', 380, 'hour', 'I teach trigonometry using heights and shadows.'],
        'math-03' => ['Mathematics', 'Ten', 'online', 280, 'hour', 'We practise factoring with worked examples and feedback.'],
        'math-04' => ['Mathematics', 'Ten', 'online', 400, 'hour', 'We compare different ways to solve simultaneous equations.'],
        'math-05' => ['Mathematics', 'Ten', 'online', 360, 'hour', 'I help learners turn word problems into equations.'],
        'math-06' => ['Mathematics', 'Ten', 'online', 450, 'hour', 'We practise geometry proofs one diagram at a time.'],
        'science-01' => ['Chemistry', 'Twelve', 'both', 1600, 'week', 'I teach reaction rates using tables and diagrams.'],
        'science-02' => ['Biology', 'Nine', 'local', 300, 'hour', 'We use labelled diagrams to compare animal and plant cells.'],
        'science-03' => ['English', 'Eleven', 'online', 500, 'session', 'I help learners plan, draft and revise a short essay.'],
        'science-04' => ['Chemistry', 'Ten', 'online', 3800, 'month', 'We use particle diagrams to learn about chemical bonds.'],
        'science-05' => ['Biology', 'Twelve', 'both', 460, 'hour', 'We practise interpreting genetic crosses and probability.'],
        'science-06' => ['English', 'Nine', 'local', 450, 'session', 'We read short stories and practise discussing them in pairs.'],
    ];

    /** @return array<string,mixed> */
    public static function draft(string $key, int $version): array
    {
        $offer = isset(self::EXCLUDED[$key]) ? 'local-01' : $key;
        [$subject, $grade, $format, $rate, $unit, $example] = self::OFFERS[$offer];
        $index = (int) array_search($offer, array_keys(self::OFFERS), true);
        $pairs = [['subject' => $subject === 'Mathematics' ? 'subjectMath' : 'subject'.$subject, 'grade' => 'grade'.$grade]];
        if ($key === 'science-01') {
            $pairs[] = ['subject' => 'subjectMath', 'grade' => 'gradeNine'];
            $pairs[] = ['subject' => 'subjectPhysics', 'grade' => 'gradeTwelve'];
        }
        $hours = [];
        if ($format !== 'online') {
            $hours[] = ['day' => 1, 'start' => '09:00', 'end' => '12:00', 'format' => 'formatInPerson'];
        }
        if ($format !== 'local') {
            $hours[] = ['day' => 1 + $index % 7, 'start' => '16:00', 'end' => '19:00', 'format' => 'formatOnline'];
        }
        $language = ['teachEnglish', 'teachOromo', 'teachTigrinya', 'teachSomali', 'teachAfar'][$index % 5];
        $method = ['methodExamples', 'methodDiscussion', 'methodPractice'][$index % 3];

        return [
            'version' => $version, 'headline' => $subject.' lessons', 'biography' => $example,
            'rate' => (string) $rate, 'unit' => $unit, 'timezone' => 'Africa/Addis_Ababa',
            'qualifications' => [[
                'title' => $subject.' education', 'institution' => 'Fictional Demo College',
                'field' => $subject, 'completed_on' => '2020-07-01',
            ]],
            'experience' => [['title' => $subject.' tutor', 'description' => $example, 'starts_on' => '202'.(1 + $index % 5).'-09-01']],
            'pairs' => $pairs, 'teaching_language' => ['teachAmharic', $language], 'method' => [$method],
            'area' => $format !== 'online' ? ['areaBahirDar'] : [],
            'format' => array_column($hours, 'format'), 'availability' => $hours,
            'accommodation' => ['supportText', $format === 'online' ? 'supportCaptions' : ($index % 2 ? 'supportPrint' : 'supportStepFree')],
        ];
    }

    public static function portrait(string $key, User $user, MemberProfile $profile): void
    {
        $index = array_search($key, array_keys(self::TUTORS), true);
        if ($index === false) {
            return;
        }
        DemoEnvironment::credentialsPath();
        $name = sprintf('%02d.jpg', $index + 1);
        $file = new UploadedFile(base_path('tests/Browser/fixtures/discovery/'.$name), $name, 'image/jpeg', null, true);
        app(ChangeProfilePhoto::class)->replace($user, $user->photo_revision, $file);
        app(SetPublicPortrait::class)->execute($user, $profile->refresh()->version, $user->refresh()->photo_revision);
    }
}
