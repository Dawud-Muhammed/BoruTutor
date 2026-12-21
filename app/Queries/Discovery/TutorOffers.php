<?php

declare(strict_types=1);

namespace App\Queries\Discovery;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Identical active service predicates for eligibility, filtering and display. */
final class TutorOffers
{
    public static function references(): Builder
    {
        return DB::table('tutor_references as tr')->join('reference_values as v', 'v.code', 'tr.code')
            ->where('v.active', true)->whereColumn('tr.user_id', 'member_profiles.user_id');
    }

    /** @param list<string> $subjects */
    public static function pairs(array $subjects = [], ?string $grade = null): Builder
    {
        return DB::table('tutor_subjects as ts')
            ->join('reference_values as subject_value', 'subject_value.code', 'ts.subject')
            ->join('reference_values as grade_value', 'grade_value.code', 'ts.grade')
            ->where('subject_value.active', true)->where('grade_value.active', true)
            ->whereColumn('ts.user_id', 'member_profiles.user_id')
            ->when($subjects, fn ($pairs) => $pairs->whereIn('ts.subject', $subjects))
            ->when($grade, fn ($pairs) => $pairs->where('ts.grade', $grade));
    }

    /** @param array<string,mixed> $filters */
    public static function slots(array $filters = []): Builder
    {
        // Availability belongs to one format. Its corresponding service area
        // must still be offered and enabled, including for hybrid tutors.
        $slots = DB::table('tutor_availability as slot')
            ->join('reference_values as format_value', 'format_value.code', 'slot.format')
            ->join('tutor_references as region', 'region.user_id', 'slot.user_id')
            ->join('reference_values as area_value', 'area_value.code', 'region.code')
            ->whereRaw("region.code = CASE slot.format WHEN 'formatOnline' THEN 'areaNationwide' ELSE 'areaBahirDar' END")
            ->where('format_value.active', true)->where('area_value.active', true)
            ->whereColumn('slot.user_id', 'member_profiles.user_id');
        $format = $filters['format'] ?? null;
        if ($format) {
            $slots->where('slot.format', $format);
        }
        if (isset($filters['day'])) {
            $slots->where('slot.day', $filters['day']);
        }
        if (isset($filters['start'])) {
            // A single slot must contain the instant or entire [start,end) interval.
            $start = self::minutes($filters['start']);
            $end = isset($filters['end']) ? self::minutes($filters['end']) : $start + 1;
            $slots->where('slot.starts', '<=', $start)->where('slot.ends', '>=', $end);
        }

        return $slots;
    }

    private static function minutes(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3);
    }
}
