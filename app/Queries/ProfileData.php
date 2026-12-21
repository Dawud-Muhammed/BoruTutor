<?php

declare(strict_types=1);

namespace App\Queries;

use App\Data\Hundredths;
use App\Models\MemberProfile;
use App\Models\User;
use App\Support\Localization\Languages;
use Illuminate\Support\Facades\DB;
use stdClass;

final class ProfileData
{
    public const GROUPS = ['teaching_language', 'method', 'area', 'format', 'accommodation'];

    /** @return array<string,mixed> */
    public function editor(User $member, ?MemberProfile $profile): array
    {
        $id = $member->id;
        $data = [
            'publicId' => $profile?->public_id, 'version' => $profile->version ?? 0,
            'display_name' => $profile->display_name ?? '', 'introduction' => $profile->introduction ?? '',
            'headline' => $profile->headline ?? '', 'biography' => $profile->biography ?? '',
            'rate' => Hundredths::format($profile?->rate_santim), 'unit' => $profile->unit ?? '',
            'timezone' => $profile->timezone ?? Languages::ZONE, 'published' => $profile->published ?? false,
            'portrait_revision' => $profile?->portrait_revision === $member->photo_revision ? $member->photo_revision : null,
            'qualifications' => [], 'experience' => [], 'pairs' => [], 'availability' => [],
        ] + array_fill_keys(self::GROUPS, []);
        if (! $profile) {
            return $data;
        }
        $data['qualifications'] = $this->qualifications($id);
        $data['experience'] = DB::table('tutor_experience')->where('user_id', $id)->orderBy('id')
            ->get(['title', 'description', 'starts_on', 'ends_on'])->map(self::fields(...))->all();
        $data['pairs'] = DB::table('tutor_subjects')->where('user_id', $id)->orderBy('subject')->orderBy('grade')
            ->get(['subject', 'grade'])->map(self::fields(...))->all();
        $data['availability'] = DB::table('tutor_availability')->where('user_id', $id)->orderBy('day')->orderBy('starts')
            ->get()->map(static fn ($row) => ['day' => $row->day, 'start' => self::time($row->starts), 'end' => self::time($row->ends), 'format' => $row->format])->all();
        $references = array_fill_keys(self::GROUPS, []);
        foreach (DB::table('tutor_references')->join('reference_values', 'reference_values.code', '=', 'tutor_references.code')->where('user_id', $id)
            ->orderBy('reference_values.code')->get(['group_name', 'reference_values.code']) as $item) {
            $references[$item->group_name][] = $item->code;
        }

        return array_replace($data, $references);
    }

    /** @return list<array<string,mixed>> */
    public function qualifications(int $user): array
    {
        return $this->qualificationsByUser([$user])[$user] ?? [];
    }

    /**
     * @param  list<int>  $users
     * @return array<int,list<array<string,mixed>>>
     */
    public function qualificationsByUser(array $users): array
    {
        $result = [];
        foreach (DB::table('tutor_qualifications')->whereIn('user_id', $users)->orderBy('id')
            ->get(['user_id', 'id', 'title', 'institution', 'field', 'completed_on', 'evidence_uuid']) as $row) {
            $owner = $row->user_id;
            unset($row->user_id);
            $result[$owner][] = ['evidence_uuid' => $row->evidence_uuid] + self::fields($row);
        }

        return $result;
    }

    /** @return array<string,mixed> */
    private static function fields(stdClass $row): array
    {
        return array_map(static fn ($value) => $value ?? '', (array) $row);
    }

    private static function time(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** @param array<string,mixed> $data
     * @return list<string>
     */
    public function missing(array $data, string $kind): array
    {
        $required = $kind === 'basic' ? ['display_name', 'introduction'] :
            ['display_name', 'headline', 'biography', 'rate', 'qualifications', 'pairs', 'teaching_language', 'method', 'format'];
        $missing = array_values(array_filter($required, static fn ($key) => blank($data[$key])));
        if ($kind === 'tutor') {
            if (in_array(null, array_column($data['qualifications'], 'evidence_uuid'), true)) {
                $missing[] = 'evidence';
            }
            if (in_array('formatInPerson', $data['format'], true) && ! in_array('areaBahirDar', $data['area'], true)) {
                $missing[] = 'area';
            }
            if (! $data['availability'] || array_diff($data['format'], array_column($data['availability'], 'format'))) {
                $missing[] = 'availability';
            }
        }

        return $missing;
    }

    /** @return array<string,list<string>> */
    public function options(bool $lock = false): array
    {
        $rows = DB::table('reference_values')->where('active', true);
        if ($lock) {
            $rows->sharedLock();
        }
        $groups = $rows->get()->groupBy('group_name');
        $result = [];
        foreach (ReferenceData::VALUES as $group => $codes) {
            $result[$group] = array_values(array_intersect($codes, $groups->get($group, collect())->pluck('code')->all()));
        }

        return $result;
    }
}
