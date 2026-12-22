<?php

declare(strict_types=1);

namespace App\Data;

use DomainException;

/** Expand an explicit plan in Addis Ababa wall time. Request availability never supplies the weekdays. */
final class LessonPattern
{
    /** @return array<string,string> */
    public static function rules(): array
    {
        return AgreementPrice::baseRules() + [
            'pattern' => 'required|array:kind,from,to,days,times,exclude,split',
            'pattern.kind' => 'required|string|in:single,repeat',
            'pattern.from' => 'required|date_format:H:i',
            'pattern.to' => 'required|date_format:H:i',
            'pattern.days' => 'present|array|list|max:7',
            'pattern.days.*' => 'integer:strict|between:1,7|distinct:strict',
            'pattern.times' => 'present|array|list|max:7',
            'pattern.times.*' => 'required|array:day,from,to',
            'pattern.times.*.day' => 'required|integer:strict|between:1,7|distinct:strict',
            'pattern.times.*.from' => 'required|date_format:H:i',
            'pattern.times.*.to' => 'required|date_format:H:i',
            'pattern.exclude' => 'present|array|list|max:'.LessonPlan::MAX_LESSONS,
            'pattern.exclude.*' => 'date_format:Y-m-d|distinct:strict',
            'pattern.split' => 'required|boolean:strict',
        ];
    }

    /**
     * Return the same dated terms used by custom agreements and keep the original
     * choices so a private draft can be resumed without inferring a recurrence.
     *
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public static function expand(array $input, int $learners, bool $voluntary): array
    {
        $terms = array_intersect_key($input, AgreementPrice::baseRules());
        $pattern = $input['pattern'];
        $first = LessonPlan::date($terms['start']);
        $end = LessonPlan::date($terms['end']);
        $days = $pattern['days'];
        $single = $pattern['kind'] === 'single';
        if (! in_array($pattern['kind'], ['single', 'repeat'], true) || $first > $end || count($days) !== count(array_unique($days))
            || array_any($days, static fn ($day) => ! is_int($day) || $day < 1 || $day > 7)
            || ($single && ($first != $end || $days || $pattern['exclude'] || $pattern['times']))) {
            throw new DomainException('comCoverage');
        }
        if (! $single && ! $days) {
            throw new DomainException('agPickDays');
        }
        $common = self::slot($pattern);
        $times = [];
        foreach ($pattern['times'] as $override) {
            $day = $override['day'];
            if (! in_array($day, $days, true) || isset($times[$day])) {
                throw new DomainException('comCoverage');
            }
            $times[$day] = self::slot($override);
        }

        $skip = array_flip($pattern['exclude']);
        $lessons = [];
        if (count($skip) !== count($pattern['exclude'])) {
            throw new DomainException('comCoverage');
        }
        for ($date = $first; $date <= $end; $date = $date->modify('+1 day')) {
            $day = (int) $date->format('N');
            if (! $single && ! in_array($day, $days, true)) {
                continue;
            }
            $iso = $date->format('Y-m-d');
            if (isset($skip[$iso])) {
                unset($skip[$iso]);

                continue;
            }
            $lessons[] = ['date' => $iso] + ($times[$day] ?? $common);
            if (count($lessons) > LessonPlan::MAX_LESSONS) {
                throw new DomainException('comCoverage');
            }
        }
        if ($skip || ! $lessons) {
            throw new DomainException('agNoDates');
        }
        $count = count($lessons);
        $frequency = $terms['unit'] === 'week' ? $count : min($count, max(1, count($days)));
        $terms += compact('pattern', 'lessons', 'frequency');
        LessonPlan::validate($terms);
        if (self::requiresAllocation($terms, $voluntary)) {
            if ($pattern['split']) {
                $terms['lessons'] = AgreementPrice::equalShares($terms, $lessons, $learners);
            } elseif (($input['operation'] ?? null) !== 'preview') {
                throw new DomainException('agChooseSplit');
            }
        }

        return $terms;
    }

    /** @param array<string,mixed> $terms */
    public static function requiresAllocation(array $terms, bool $voluntary): bool
    {
        return isset($terms['pattern']) && ! $voluntary && count($terms['lessons']) > 1
            && in_array($terms['unit'], ['week', 'month'], true);
    }

    /** @param array<string,mixed> $input
     * @return array{time:string,minutes:int} */
    private static function slot(array $input): array
    {
        $start = LessonPlan::date('2000-01-01', $input['from']);
        $end = LessonPlan::date('2000-01-01', $input['to']);
        $minutes = intdiv($end->getTimestamp() - $start->getTimestamp(), 60);
        if ($minutes < 1 || $minutes > LessonPlan::MAX_MINUTES) {
            throw new DomainException('agCheckTime');
        }

        return ['time' => $input['from'], 'minutes' => $minutes];
    }
}
