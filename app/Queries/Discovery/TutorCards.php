<?php

declare(strict_types=1);

namespace App\Queries\Discovery;

use App\Data\Hundredths;
use App\Enums\AccountCategory;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class TutorCards
{
    /** Keep the eligibility checks and public fields on the same PostgreSQL snapshot. */
    public function page(Builder $matches, ?User $viewer, bool $details): Builder
    {
        // The subquery carries the stable page order, total and distance.
        // OFFSET rows must never cause JSON aggregation or media lookups.
        $matches->addSelect('public_id', 'display_name', 'headline', 'rate_santim', 'unit', 'portrait_revision');
        $query = DB::query()->fromSub($matches, 'member_profiles')
            ->select('public_id', 'display_name', 'headline', 'rate_santim', 'unit', 'total', 'distance')
            ->selectSub(DB::table('users')->select('photo_revision')->whereColumn('id', 'member_profiles.user_id')
                ->whereNotNull('photo_uuid')->whereColumn('photo_revision', 'member_profiles.portrait_revision'), 'portrait')
            ->selectSub(DB::table('tutor_service_areas')->select('place')->whereColumn('user_id', 'member_profiles.user_id'), 'place')
            ->selectSub(TutorOffers::pairs()->selectRaw("json_agg(json_build_object('subject',ts.subject,'grade',ts.grade)
                ORDER BY ts.subject,ts.grade)"), 'pairs')
            ->selectSub(TutorOffers::references()->selectRaw("json_agg(json_build_object('group',v.group_name,'code',v.code)
                ORDER BY v.code)"), 'refs')
            ->selectSub(TutorOffers::slots()->selectRaw("json_agg(json_build_object('day',slot.day,'starts',slot.starts,
                'ends',slot.ends,'format',slot.format) ORDER BY slot.day,slot.starts)"), 'slots');
        if ($viewer && $viewer->category === AccountCategory::Member && $viewer->isEligible()) {
            $query->selectSub(DB::table('tutor_bookmarks as b')->join('users as owner', 'owner.id', 'b.user_id')
                ->where('owner.id', $viewer->id)->where('owner.session_version', $viewer->session_version)
                ->where('owner.category', 'member')->whereNull('owner.suspended_at')->whereNotNull('owner.mobile_verified_at')
                ->whereColumn('b.tutor_id', 'member_profiles.user_id')->selectRaw('true'), 'saved');
        }
        if ($details) {
            $query->selectSub(DB::table('tutor_qualifications')->whereColumn('user_id', 'member_profiles.user_id')
                ->selectRaw("json_agg(json_build_object('title',title,'institution',institution,'field',coalesce(field,''),
                    'completed_on',coalesce(completed_on::text,'')) ORDER BY id)"), 'qualifications')
                ->selectSub(DB::table('tutor_experience')->whereColumn('user_id', 'member_profiles.user_id')
                    ->selectRaw("json_agg(json_build_object('title',title,'description',coalesce(description,''),
                        'starts_on',coalesce(starts_on::text,''),'ends_on',coalesce(ends_on::text,'')) ORDER BY id)"), 'experience');
        }

        return $query;
    }

    /**
     * @param  list<string>  $subjects
     * @return array<string,mixed>
     */
    public function present(stdClass $row, array $subjects, ?string $grade): array
    {
        $pairs = self::items($row->pairs);
        $priority = static fn (array $pair): int => (int) (($subjects && ! in_array($pair['subject'], $subjects, true))
            || ($grade && $pair['grade'] !== $grade));
        usort($pairs, static fn (array $a, array $b) => $priority($a) <=> $priority($b));
        $slots = array_map(static fn (array $slot) => [
            'day' => $slot['day'], 'start' => self::time($slot['starts']), 'end' => self::time($slot['ends']), 'format' => $slot['format'],
        ], self::items($row->slots));
        $formats = array_values(array_unique(array_column($slots, 'format')));
        $groups = ['teaching_language' => [], 'method' => [], 'accommodation' => []];
        foreach (self::items($row->refs) as $ref) {
            if (isset($groups[$ref['group']])) {
                $groups[$ref['group']][] = $ref['code'];
            }
        }

        return $groups + [
            'publicId' => $row->public_id, 'display_name' => $row->display_name, 'headline' => $row->headline,
            'rate' => Hundredths::format($row->rate_santim), 'unit' => $row->unit, 'verified' => true, 'pairs' => $pairs,
            'portrait' => $row->portrait ? route('portrait.show', [$row->public_id, $row->portrait], false) : null,
            'distance' => $row->distance, 'saved' => $row->saved ?? false, 'format' => $formats, 'availability' => $slots,
            'area' => array_map(static fn ($format) => $format === 'formatOnline' ? 'areaNationwide' : 'areaBahirDar', $formats),
            'place' => in_array('formatInPerson', $formats, true) ? $row->place : null,
            'qualifications' => self::items($row->qualifications ?? null), 'experience' => self::items($row->experience ?? null),
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function items(?string $json): array
    {
        return $json ? json_decode($json, true, flags: JSON_THROW_ON_ERROR) : [];
    }

    private static function time(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
