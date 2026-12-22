<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\Requests\CloseTutoringRequest;
use App\Actions\Requests\PublishTutoringRequest;
use App\Actions\Requests\SaveTutoringRequest;
use App\Models\MemberProfile;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Queries\ParticipantAuthority;
use Illuminate\Support\Facades\DB;
use LogicException;
use Ramsey\Uuid\Uuid;

/** These requests and offers share the launcher's guarded transaction. */
final readonly class DemoRequests
{
    public function __construct(private SaveTutoringRequest $save, private PublishTutoringRequest $publish, private DemoOffers $offers) {}

    /** @param array<string,User> $accounts */
    public function create(array $accounts, bool $preview): string
    {
        DemoEnvironment::credentialsPath();
        if (! DB::transactionLevel()) {
            throw new LogicException('The demo launcher must commit the catalogue together.');
        }
        $pending = 'Would add tutoring requests and proposals if the original demo arrangements are available.';
        if ($preview && ! isset($accounts['hana'], $accounts['guardian'], $accounts['hybrid'], $accounts['sami'], $accounts['liya'], $accounts['abel'])) {
            return $pending;
        }
        $hana = $accounts['hana'];
        $marker = self::key('direct');
        if (DB::table('request_revisions')->where('author_id', $hana->id)->where('operation_id', $marker)->exists()) {
            return 'Kept existing tutoring requests and proposals.';
        }
        $sources = $this->originalRosters($accounts);
        if (! $sources) {
            return 'Skipped tutoring requests and proposals. The original demo family or study group is no longer available. Existing relationships are unchanged.';
        }
        if ($preview) {
            return $pending;
        }

        $direct = $this->open($hana, ['operation_id' => $marker, 'title' => 'Private algebra support',
            'target' => MemberProfile::findOrFail($accounts['hybrid']->id)->public_id]);
        $this->offers->direct($direct, $accounts['hybrid']);

        $closed = $this->open($hana, ['title' => 'Algebra revision']);
        app(CloseTutoringRequest::class)->execute($hana, $closed->public_id, $closed->version, 'closed');
        $past = $this->open($hana, ['title' => 'Quadratic graphs']);
        $this->offers->selected($past, $hana, $accounts['math-02']);
        $this->save->execute($hana, self::terms(['title' => 'Factoring practice']));
        $guardian = $accounts['guardian'];

        foreach (array_reverse(DemoNeeds::PUBLIC, true) as $index => [$kind,$subject,$grade,$title,$brief,$local,$amount,$unit]) {
            $actor = match ($kind) {
                'linked','family' => $guardian, 'group' => $accounts['sami'],
                default => $index === 0 ? $hana : $accounts[['liya', 'abel', 'sami', 'hana'][$index % 4]],
            };
            $one = $unit === 'session';
            $values = ['operation_id' => self::key("listing-$index"), 'title' => $title, 'brief' => $brief, 'objective' => $brief,
                'kind' => $kind, 'source' => $sources[$kind]['id'] ?? null, 'source_version' => $sources[$kind]['version'] ?? null,
                'format' => $local ? 'formatInPerson' : 'formatOnline', 'area' => $local ? 'areaBahirDar' : null,
                'subject' => $subject ? 'subject'.$subject : null, 'grade' => $grade ? 'grade'.$grade : null,
                'language' => match ($index) {
                    5,7,10,20 => 'teachEnglish',9 => 'teachOromo',17 => 'teachSomali',21 => 'teachTigrinya',default => 'teachAmharic'
                },
                'support' => $kind === 'group' ? ['supportText'] : [], 'amount' => (string) $amount, 'unit' => $unit,
                'per_person' => $index === 17, 'days' => $index % 2 ? [2, 4] : [1, 3], 'frequency' => $one ? 1 : 2,
                'sessions' => match ($unit) {
                    'session' => 1,'week' => 2,'month' => 8,default => 4
                },
                'start' => $local ? '09:00' : '16:00', 'end' => $local ? '12:00' : '18:00'];
            if ($index === 0) {
                // Either afternoon suits this learner. Only one lesson is requested.
                $values['frequency'] = $values['sessions'] = 1;
            } elseif ($index === 1) {
                $values['availability'] = ['flexible' => false, 'times' => [
                    ['day' => 2, 'start' => '09:00', 'end' => '12:00'],
                    ['day' => 4, 'start' => '16:00', 'end' => '18:00'],
                ]];
            } elseif ($index === 4) {
                $values['days'] = range(1, 7);
                $values['start'] = '00:00';
                $values['end'] = '23:59';
                $values['availability'] = ['flexible' => true, 'times' => []];
            }
            $r = $this->open($actor, $values);
            $this->offers->examples($index, $r, $accounts);
            if ($index === 8) {
                $this->save->execute($actor, self::terms(array_replace($values, ['operation_id' => self::key('revised'), 'amount' => '475'])), $r->public_id, $r->version);
            }
        }

        return 'Added tutoring requests and proposals.';
    }

    /**
     * The original Phase 6 arrangements were sealed in the same transaction as
     * the fictional family and group. Never substitute a newer roster or link.
     *
     * @param  array<string,User>  $accounts
     * @return array<string,array{id:int,version?:int}>
     */
    private function originalRosters(array $accounts): array
    {
        $hana = $accounts['hana']->id;
        $sami = $accounts['sami']->id;
        $original = DB::table('participation_revisions')->where('tutor_id', $accounts['hybrid']->id)->orderBy('id');
        $family = (clone $original)->where(['kind' => 'family', 'payer_id' => $accounts['guardian']->id, 'customer_id' => $hana])->first();
        $group = $original->where(['kind' => 'group', 'payer_id' => $sami, 'customer_id' => $sami])->first();
        if (! $family || ! $group || count(app(ParticipantAuthority::class)->currentIds([$family->id, $group->id])) !== 2) {
            return [];
        }
        $links = DB::table('participation_members')->where('revision_id', $family->id)->pluck('guardian_link_id', 'user_id')->all();
        $members = DB::table('participation_members')->where('revision_id', $group->id)->pluck('user_id')->all();
        $expected = [$hana, $accounts['liya']->id, $accounts['abel']->id];
        if (count($links) !== 3 || array_diff($expected, array_keys($links))
            || count($members) !== 4 || array_diff([...$expected, $sami], $members)) {
            return [];
        }

        return [
            'linked' => ['id' => $links[$hana]],
            'family' => ['id' => $family->family_roster_id, 'version' => $family->version],
            'group' => ['id' => $group->study_group_id, 'version' => $group->version],
        ];
    }

    /** @param array<string,mixed> $attributes */
    public function open(User $actor, array $attributes): TutoringRequest
    {
        $r = $this->save->execute($actor, self::terms($attributes));

        return $this->publish->execute($actor, $r->public_id, $r->version);
    }

    /** @param array<string,mixed> $attributes
     * @return array<string,mixed> */
    private static function terms(array $attributes): array
    {
        return $attributes + ['operation_id' => self::key($attributes['title']), 'kind' => 'self', 'source' => null, 'source_version' => null, 'target' => null,
            'subject' => 'subjectMath', 'grade' => 'gradeTen', 'brief' => 'Please help with quadratic equations.',
            'objective' => 'Solve equations independently.', 'format' => 'formatOnline', 'area' => null, 'language' => 'teachAmharic',
            'method' => 'methodPractice', 'days' => [1, 3], 'start' => '16:00', 'end' => '18:00', 'start_date' => now()->addWeeks(4)->toDateString(),
            'duration' => 90, 'frequency' => 1, 'sessions' => 1, 'calendar' => 'gregorian', 'unit' => 'hour', 'amount' => '400.00', 'per_person' => false,
            'support' => [], 'private_support' => null];
    }

    private static function key(string $name): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'urn:borututor:demo:request:'.$name)->toString();
    }
}
