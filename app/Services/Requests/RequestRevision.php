<?php

declare(strict_types=1);

namespace App\Services\Requests;

use App\Data\Hundredths;
use App\Models\TutoringRequest;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class RequestRevision
{
    private const FIELDS = ['operation_id', 'kind', 'source_version', 'title', 'brief', 'objective', 'language', 'method', 'format', 'area', 'start_date', 'calendar', 'duration', 'frequency', 'sessions', 'unit', 'per_person'];

    /** @param array<string,mixed> $data
     * @param  list<array<string,mixed>>  $people
     */
    public function store(TutoringRequest $request, User $author, array $data, array $people, string $hash): void
    {
        $count = count(array_unique(array_column($people, 'user_id')));
        $amount = $data['amount'] === null ? null : Hundredths::parse($data['amount']);
        if ($data['per_person'] && $amount > intdiv(9007199254740991, $count)) {
            throw ValidationException::withMessages(['amount' => 'rqInvalid']);
        }
        $id = DB::table('request_revisions')->insertGetId(array_intersect_key($data, array_flip(self::FIELDS)) + [
            'author_id' => $author->id, 'request_id' => $request->id, 'revision' => $request->revision, 'fingerprint' => $hash,
            'learner_count' => $count, 'family_roster_id' => $data['kind'] === 'family' ? $data['source'] : null,
            'study_group_id' => $data['kind'] === 'group' ? $data['source'] : null,
            'amount_santim' => $amount, 'days' => json_encode($data['days'], JSON_THROW_ON_ERROR),
            'starts' => RequestTerms::minutes($data['start']), 'ends' => RequestTerms::minutes($data['end']),
            'availability' => isset($data['availability']) ? json_encode($data['availability'], JSON_THROW_ON_ERROR) : null,
            'support' => json_encode($data['support'], JSON_THROW_ON_ERROR),
            'private_support' => $data['private_support'] === null ? null : Crypt::encryptString($data['private_support']),
        ]);
        DB::table('request_requirements')->insert(array_map(static fn ($person) => ['revision_id' => $id] + $person, $people));
    }

    public function latest(TutoringRequest $request): stdClass
    {
        return DB::table('request_revisions')->where('request_id', $request->id)->where('revision', $request->revision)->firstOrFail();
    }

    /** Check the same learner names shown in the private preview. Group
     * leaders see display names only. Never return a matched identity.
     *
     * @param  array<string,mixed>  $data
     */
    public function checkNames(TutoringRequest $request, array $data): void
    {
        $people = DB::table('request_requirements as rr')->join('request_revisions as v', 'v.id', 'rr.revision_id')
            ->where('v.request_id', $request->id)->where('v.revision', $request->revision);
        $names = $data['kind'] === 'group'
            ? $people->join('member_profiles as p', 'p.user_id', 'rr.user_id')->pluck('p.display_name')
            : $people->join('users as u', 'u.id', 'rr.user_id')->pluck('u.name');
        foreach ($names->unique() as $name) {
            $first = explode(' ', trim($name))[0];
            $identity = $data['kind'] !== 'self' && mb_strlen($first) >= 4 ? $first : trim($name);
            if (mb_strlen($identity) < 3) {
                continue;
            }
            $pattern = '~(?<![\pL\pN])'.preg_quote($identity, '~').'(?![\pL\pN])~iu';
            foreach (['title', 'brief', 'objective'] as $field) {
                if (preg_match($pattern, $data[$field])) {
                    throw ValidationException::withMessages([$field => 'rqPrivacy']);
                }
            }
        }
    }

    /** @return array<string,mixed> */
    public function input(stdClass $row, ?string $target, int $reader): array
    {
        $single = in_array($row->kind, ['self', 'linked'], true);
        $pair = $single ? DB::table('request_requirements')->where('revision_id', $row->id)->firstOrFail() : null;

        $extra = isset($row->availability) ? ['availability' => json_decode($row->availability, true, flags: JSON_THROW_ON_ERROR)] : [];

        return array_intersect_key((array) $row, array_flip(self::FIELDS)) + $extra + [
            'target' => $target, 'source' => $row->family_roster_id ?? $row->study_group_id ?? $pair?->guardian_link_id,
            'grade' => $pair?->grade, 'subject' => $pair?->subject, 'days' => json_decode($row->days, true, flags: JSON_THROW_ON_ERROR),
            'start' => RequestAvailability::time($row->starts), 'end' => RequestAvailability::time($row->ends),
            'amount' => $row->amount_santim === null ? null : Hundredths::format($row->amount_santim),
            'support' => json_decode($row->support, true, flags: JSON_THROW_ON_ERROR),
            'private_support' => $reader === $row->author_id && $row->private_support !== null ? Crypt::decryptString($row->private_support) : null,
        ];
    }
}
