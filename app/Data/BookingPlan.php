<?php

declare(strict_types=1);

namespace App\Data;

use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Unit and occurrence numbers are stable zero-based indexes into a sealed revision. */
final readonly class BookingPlan
{
    /** @var array<string,mixed> */
    public array $terms;

    /** @var array<string,mixed> */
    public array $quote;

    /** @var list<array{lessons:list<int>,total:int}> */
    public array $units;

    public function __construct(public stdClass $revision)
    {
        $this->terms = json_decode($revision->terms, true, flags: JSON_THROW_ON_ERROR);
        $this->quote = json_decode($revision->quote, true, flags: JSON_THROW_ON_ERROR);
        // Free tuition has no planned collection. Keep one operational roster for all occurrences.
        $this->units = $revision->total === 0
            ? [['lessons' => array_keys($this->terms['lessons']), 'total' => 0]]
            : $this->quote['units'];
    }

    public static function current(AgreementState $state): self
    {
        $active = $state->active;
        abort_unless($active !== null, 409);
        $revision = $state->latest?->revision === $active->revision ? $state->latest
            : DB::table('agreement_revisions')->where('request_id', $state->request->id)->where('revision', $active->revision)->firstOrFail();

        return new self($revision);
    }

    public static function holdMinutes(): ?int
    {
        $value = filter_var(config('scheduling.hold_minutes'), FILTER_VALIDATE_INT);

        return $value > 0 ? $value : null;
    }

    public static function local(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::instance(LessonPlan::date($date, $time));
    }

    /** @return array{CarbonImmutable,CarbonImmutable} */
    public function interval(int $index, ?string $date = null, ?string $time = null): array
    {
        $lesson = $this->terms['lessons'][$index];
        $start = self::local($date ?? $lesson['date'], $time ?? $lesson['time']);
        $end = $start->addMinutes($lesson['minutes']);
        if ($start->toDateString() < $this->terms['start'] || $end->subSecond()->toDateString() > $this->terms['end']) {
            throw new DomainException('bkReview');
        }

        return [$start->utc(), $end->utc()];
    }

    /** @return list<int> */
    public static function participants(AgreementState $state): array
    {
        $learners = DB::table('request_requirements')->where('revision_id', $state->requirements->id)
            ->distinct()->orderBy('user_id')->pluck('user_id')->all();
        $tutor = $state->offer->tutor_id;
        abort_unless(count($learners) === $state->requirements->learner_count && ! in_array($tutor, $learners, true), 409);

        return array_values([$tutor, ...$learners]);
    }
}
