<?php

declare(strict_types=1);

namespace App\Data;

use DomainException;

/** One entry per dated lesson. Every entry is a fixed amount for the complete roster. */
final readonly class AgreementPrice
{
    /** @param list<int> $allocations */
    private function __construct(public int $rate, public int $total, public array $allocations) {}

    /** @return array<string,string> */
    public static function baseRules(): array
    {
        return [
            'currency' => 'required|string|in:ETB',
            'unit' => 'required|string|in:session,hour,week,month',
            'amount' => 'required|string|max:16',
            'per_person' => 'required|boolean:strict',
            'grouping' => 'required|string|in:together,separate',
            'start' => 'required|date_format:Y-m-d',
            'end' => 'required|date_format:Y-m-d',
        ];
    }

    /** @return array<string,string> */
    public static function rules(): array
    {
        return self::baseRules() + [
            'frequency' => 'required|integer:strict|between:1,'.LessonPlan::MAX_LESSONS,
            'lessons' => 'required|array|list|min:1|max:'.LessonPlan::MAX_LESSONS,
            'lessons.*' => 'required|array:date,time,minutes,allocation',
            'lessons.*.date' => 'required|date_format:Y-m-d',
            'lessons.*.time' => 'required|date_format:H:i',
            'lessons.*.minutes' => LessonPlan::MINUTES_RULE,
            'lessons.*.allocation' => 'nullable|string|max:16',
        ];
    }

    /**
     * Offer a new fixed split in whole santim. The earliest lessons receive
     * any remaining santim. The same validation as a manual split follows.
     *
     * @param  array<string,mixed>  $terms
     * @param  non-empty-list<array{date:string,time:string,minutes:int}>  $lessons
     * @return non-empty-list<array{date:string,time:string,minutes:int,allocation:string}>
     */
    public static function equalShares(array $terms, array $lessons, int $learners): array
    {
        $total = TutoringQuote::gross(self::money($terms['amount']), $terms['per_person'] ? $learners : 1);
        $count = count($lessons);
        $base = intdiv($total, $count);
        $remainder = $total % $count;
        $result = [];
        foreach ($lessons as $index => $lesson) {
            $result[] = $lesson + ['allocation' => Hundredths::format($base + ($index < $remainder ? 1 : 0))];
        }

        return $result;
    }

    /** @param array<string,mixed> $terms */
    public static function calculate(array $terms, int $learners, bool $voluntary): self
    {
        if ($terms['currency'] !== 'ETB' || ! in_array($terms['grouping'], ['together', 'separate'], true)
            || $learners < 1 || ($terms['per_person'] && ($learners === 1 || $voluntary))) {
            throw new DomainException('comAmount');
        }
        LessonPlan::validate($terms);
        $lessons = $terms['lessons'];
        $rate = self::money($terms['amount']);
        if ($voluntary && $rate !== 0) {
            throw new DomainException('comAmount');
        }
        $count = $terms['per_person'] ? $learners : 1;
        $hourly = $terms['unit'] === 'hour';
        $total = $voluntary ? TutoringQuote::voluntary($rate, 'ETB')->total
            : TutoringQuote::gross($rate, $count, $hourly ? array_sum(array_column($lessons, 'minutes')) : 60);
        $manual = ! $voluntary && ! $hourly && count($lessons) > 1;
        $allocated = 0;
        $minutes = 0;
        $allocations = [];

        foreach ($lessons as $lesson) {
            $minutes += $lesson['minutes'];
            if ($manual !== isset($lesson['allocation'])) {
                throw new DomainException('comAllocation');
            }
            // Differences of cumulative hourly quotes carry fractional santim forward.
            // The last cumulative quote is exactly the accepted Phase 8 gross.
            $amount = match (true) {
                $voluntary => 0,
                $manual => self::money($lesson['allocation'], 'comAllocation'),
                $hourly => TutoringQuote::gross($rate, $count, $minutes) - $allocated,
                default => $total,
            };
            if ((! $voluntary && $amount <= 0) || $amount > $total - $allocated) {
                throw new DomainException('comAllocation');
            }
            $allocations[] = $amount;
            $allocated += $amount;
        }
        if ($allocated !== $total) {
            throw new DomainException('comAllocation');
        }

        return new self($rate, $total, $allocations);
    }

    private static function money(string $input, string $error = 'comAmount'): int
    {
        try {
            return Hundredths::parse($input);
        } catch (DomainException) {
            throw new DomainException($error);
        }
    }
}
