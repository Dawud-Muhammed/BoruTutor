<?php

declare(strict_types=1);

namespace App\Queries;

use App\Support\Localization\Languages;
use Illuminate\Support\Facades\DB;

final class ReferenceData
{
    public const VALUES = [
        'subject' => ['subjectMath', 'subjectEnglish', 'subjectPhysics', 'subjectChemistry', 'subjectBiology', 'subjectHistory', 'subjectGeography'],
        'grade' => ['gradeNine', 'gradeTen', 'gradeEleven', 'gradeTwelve'],
        'teaching_language' => ['teachAmharic', 'teachOromo', 'teachTigrinya', 'teachSomali', 'teachAfar', 'teachEnglish'],
        'method' => ['methodPractice', 'methodDiscussion', 'methodExamples'],
        'area' => ['areaBahirDar', 'areaNationwide'],
        'format' => ['formatOnline', 'formatInPerson'],
        'accommodation' => ['supportStepFree', 'supportCaptions', 'supportText', 'supportSign', 'supportPrint'],
    ];

    /**
     * Localized matching runs over one short group. The returned codes are also UI message keys.
     *
     * @param  list<string>  $retained
     * @return list<array{code:string, active:bool}>
     */
    public function search(string $group, string $term = '', array $retained = [], bool $lock = false): array
    {
        $known = self::VALUES[$group] ?? [];
        if (! $known) {
            return [];
        }
        $query = DB::table('reference_values')->where('group_name', $group)->whereIn('code', $known);
        if ($lock) {
            $query->sharedLock();
        }
        $active = $query->pluck('active', 'code');
        $term = trim($term);
        $labels = $term === '' ? [] : Languages::group('support', app()->getLocale());

        $options = [];
        foreach ($known as $code) {
            if ($active->has($code) && ($active[$code] || in_array($code, $retained, true))
                && ($term === '' || mb_stripos($labels[$code], $term) !== false)) {
                $options[] = ['code' => $code, 'active' => $active[$code]];
            }
        }

        return $options;
    }
}
