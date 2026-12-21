<?php

declare(strict_types=1);

namespace App\Actions\Profiles;

use App\Data\Hundredths;
use App\Models\MemberProfile;
use App\Models\User;
use App\Queries\ProfileData;
use App\Services\Profiles\TutorSelections;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\DB;

final readonly class UpdateTutorDetails
{
    public function __construct(private ProfileLock $lock, private ProfileChanges $changes,
        private TutorSelections $selections, private ProfileData $profiles) {}

    /** @param array<string,mixed> $data */
    public function execute(User $actor, array $data): MemberProfile
    {
        return DB::transaction(function () use ($actor, $data) {
            $profile = $this->lock->forMember($actor, $data['version']);
            if (in_array('formatOnline', $data['format'], true) && ! in_array('areaNationwide', $data['area'], true)) {
                $data['area'][] = 'areaNationwide';
            }
            $this->selections->validate($data);
            $before = $this->profiles->editor($actor, $profile);
            $this->qualifications($actor->id, $data['qualifications']);
            $this->experience($actor->id, $data['experience']);
            $this->lessonOptions($actor->id, $data);
            if (! in_array('formatInPerson', $data['format'], true)) {
                DB::table('tutor_service_areas')->where('user_id', $actor->id)->delete();
            }
            $profile->headline = $data['headline'];
            $profile->biography = $data['biography'];
            $profile->unit = $data['unit'];
            $profile->rate_santim = $data['rate'] === null ? null : Hundredths::parse($data['rate']);
            $profile->timezone = $data['timezone'];
            $after = $this->profiles->editor($actor, $profile);
            if ($before !== $after || $data['version'] === 0) {
                $material = $before['qualifications'] !== $after['qualifications'] || $before['experience'] !== $after['experience'];
                $this->changes->record($profile, 'tutor', $material);
            }

            return $profile;
        });
    }

    /** @param list<array<string,mixed>> $rows */
    private function qualifications(int $id, array $rows): void
    {
        $existing = DB::table('tutor_qualifications')->where('user_id', $id)->get()->keyBy('id');
        $seen = [];
        $keep = [];
        foreach ($rows as $row) {
            $key = $row['id'] ?? null;
            if ($key !== null && (! $existing->has($key) || in_array($key, $keep, true))) {
                throw FieldMessages::failure('qualifications', 'verification.vStale');
            }
            $values = ['title' => $row['title'], 'institution' => $row['institution'], 'field' => $row['field'] ?? null, 'completed_on' => $row['completed_on'] ?? null];
            if (in_array($values, $seen, true)) {
                throw FieldMessages::failure('qualifications', 'verification.vDuplicate');
            }
            $seen[] = $values;
            if ($key !== null) {
                $keep[] = $key;
            }
        }
        if ($existing->except($keep)->contains(static fn ($row) => $row->evidence_uuid !== null)) {
            throw FieldMessages::failure('qualifications', 'verification.vRemove');
        }
        // IDs carrying evidence remain stable. A deferred key permits swapping two descriptions.
        DB::table('tutor_qualifications')->where('user_id', $id)->whereNotIn('id', $keep)->delete();
        foreach ($seen as $i => $values) {
            if (isset($rows[$i]['id'])) {
                DB::table('tutor_qualifications')->where('user_id', $id)->where('id', $rows[$i]['id'])->update($values);
            } else {
                DB::table('tutor_qualifications')->insert(['user_id' => $id] + $values);
            }
        }
    }

    /** @param list<array<string,mixed>> $rows */
    private function experience(int $id, array $rows): void
    {
        $values = [];
        foreach ($rows as $row) {
            $key = json_encode([$row['title'], $row['starts_on'] ?? null, $row['ends_on'] ?? null], JSON_THROW_ON_ERROR);
            if (isset($values[$key])) {
                throw FieldMessages::failure('experience', 'verification.vDuplicate');
            }
            $values[$key] = ['user_id' => $id, 'title' => $row['title'], 'description' => $row['description'] ?? null,
                'starts_on' => $row['starts_on'] ?? null, 'ends_on' => $row['ends_on'] ?? null];
        }
        DB::table('tutor_experience')->where('user_id', $id)->delete();
        DB::table('tutor_experience')->insert(array_values($values));
    }

    /** @param array<string,mixed> $data */
    private function lessonOptions(int $id, array $data): void
    {
        DB::table('tutor_subjects')->where('user_id', $id)->delete();
        DB::table('tutor_references')->where('user_id', $id)->delete();
        DB::table('tutor_subjects')->insert(array_map(static fn ($row) => ['user_id' => $id, 'subject' => $row['subject'], 'grade' => $row['grade']], $data['pairs']));
        $refs = [];
        foreach (ProfileData::GROUPS as $group) {
            foreach ($data[$group] as $code) {
                $refs[] = ['user_id' => $id, 'code' => $code];
            }
        }
        DB::table('tutor_references')->insert($refs);
        DB::table('tutor_availability')->insert(array_map(static fn ($row) => [
            'user_id' => $id, 'day' => $row['day'], 'format' => $row['format'],
            'starts' => self::minutes($row['start']), 'ends' => self::minutes($row['end']),
        ], $data['availability']));
    }

    private static function minutes(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3);
    }
}
