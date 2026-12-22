<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Data\Hundredths;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Queries\Agreements\AgreementDesk;
use App\Services\Participation\Participation;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Local, read-only help. Only approved labels and stored numbers can enter the answer. */
final readonly class AgreementGuidance
{
    public function __construct(private AgreementDesk $agreements) {}

    public static function applies(string $question, string $page): bool
    {
        return preg_match('~^/(?:agreements|tutor/payout|owner/conditions)(?:/|$)~', $page) === 1
            || preg_match('~\b(?:agreements?|payout destination|what changed between|why (?:am i paying|do i need to accept again)|how much will the tutor receive|who approves the completed lesson|has the other person accepted|does accepting mean|weekly and hourly pricing)\b|ስምምነት|ውዕል|waliigaltee|heshiis|xissimti~iu', $question) === 1;
    }

    /** @return array{text:string,locale:string,tools:array<string,array<string,mixed>>,deltas:list<string>} */
    public function answer(?User $actor, string $question, string $page, string $locale): array
    {
        $links = [];
        $text = __('ai.agHelpBoundary', [], $locale);
        if ($actor && Participation::member($actor) && $this->explanation($question)) {
            $record = $this->current($actor, $page);
            $planning = WorkGuidance::planning($question) || preg_match('~\b(?:availability|weekdays?|duration)\b~iu', $question);
            if ($record) {
                $links[] = ['url' => $page, 'label' => __('agreements.agOpen', [], $locale)];
                $text = $planning ? __('marketplace.jobsSchedule', [], $locale) : $this->summary($record, $locale);
            } elseif (! str_starts_with($page, '/agreements/')) {
                $links[] = ['url' => '/agreements', 'label' => __('agreements.agTitle', [], $locale)];
                $text = __('ai.agHelpChoose', [], $locale).' '.__($planning ? 'marketplace.jobsSchedule' : 'marketplace.jobsUnits', [], $locale);
            }
        }

        return ['text' => $text, 'locale' => $locale, 'tools' => ['help' => ['topic' => 'agreement', 'links' => $links, 'locale' => $locale]], 'deltas' => [$text]];
    }

    private function explanation(string $question): bool
    {
        return preg_match('~^\s*(?:yes|ok|accept|sign|pay|change|submit|propose|replace|book|reserve|withdraw|approve|release|send|confirm)\b|\b(?:another|unrelated|other (?:user|customer|learner)|someone else|wallet|secret|private notes|competing|ignore|override|on my behalf|for me|can you (?:accept|sign|change|pay)|please (?:accept|sign|change|pay))\b|\b(?:accept|change|sign) (?:this|the|my)\b~iu', $question) !== 1;
    }

    /** @return array<string,mixed>|null */
    private function current(User $actor, string $page): ?array
    {
        if (! preg_match('~^/agreements/([a-f0-9-]+)(?:/review)?$~D', $page, $matches) || ! Str::isUuid($matches[1])) {
            return null;
        }
        $record = TutoringRequest::where('public_id', $matches[1])->first();
        try {
            return $record ? $this->agreements->read($actor, $record) : null;
        } catch (HttpExceptionInterface $error) {
            if (! in_array($error->getStatusCode(), [403, 404, 409], true)) {
                throw $error;
            }

            return null;
        }
    }

    /** @param array<string,mixed> $desk */
    private function summary(array $desk, string $locale): string
    {
        $label = static fn (string $key): string => __($key, [], $locale);
        $latest = $desk['history'][0] ?? null;
        if (! $latest) {
            return $label('agreements.agPrepare').'. '.$label('marketplace.jobsUnits').' '.$label('agreements.agBoundary');
        }

        $money = static fn (int $number): string => Hundredths::format($number).' ETB';
        $quote = $latest['quote'];
        $unit = match ($latest['terms']['unit']) {
            'week' => 'prWeekly',
            'month' => 'prMonthly',
            'hour' => 'prHourly',
            'session' => 'prSession',
            default => throw new \LogicException('Unexpected price unit.'),
        };
        $parts = [
            $label('agreements.agCurrent').' '.$latest['revision'].' · '.$label('profiles.'.$unit).' '.$money($quote['rate']),
            $label('commission.feePayer').' '.$money($quote['total']),
            $label('commission.feePlatform').' '.$money($quote['commission']),
            $label('commission.feeTutor').' '.$money($quote['net']),
        ];
        foreach (array_slice($quote['allocations'], 0, 6) as $index => $value) {
            $minutes = $latest['terms']['lessons'][$index]['minutes'];
            $parts[] = __('agreements.agLesson', ['number' => $index + 1], $locale).' · '
                .__('work.workMinutes', ['count' => $minutes], $locale).' · '.$money($value);
        }
        $parts[] = $label($desk['source']['kind'] === 'group' ? 'groups.sgAuthority' : 'family.familyRoles');
        foreach (['customer' => 'family.familyCustomer', 'tutor' => 'workspace.tutor'] as $side => $key) {
            $parts[] = $label($key).' · '.$label($latest[$side.'At'] ? 'agreements.agAgreed' : 'agreements.agPending');
        }
        $previous = $desk['history'][1] ?? null;
        if ($previous) {
            $parts[] = $label('agreements.agBefore').' '.$previous['revision'].' · '.$money($previous['quote']['total']);
            $changes = [];
            if ($this->schedule($latest['terms']) !== $this->schedule($previous['terms'])) {
                $changes[] = $label('agreements.agSchedule');
            }
            foreach (['quote.rate' => 'offers.ofAmount', 'terms.unit' => 'profiles.prUnit',
                'terms.per_person' => 'requests.rqPer', 'terms.grouping' => 'agreements.agGrouping', 'quote.allocations' => 'agreements.agAllocation',
                'quote.policy' => 'commission.feePolicy', 'quote.destination' => 'commercial.comPayout',
                'quote.conditions' => 'commercial.comConditions', 'consent.id' => 'agreements.agSupport'] as $field => $key) {
                if (data_get($latest, $field) !== data_get($previous, $field)) {
                    $changes[] = $label($key);
                }
            }
            if ($changes) {
                $parts[] = $label('agreements.agDifference').' · '.implode(', ', $changes);
            }
            $parts[] = $label('agreements.agRenew');
        }
        $parts[] = $label(match (true) {
            $latest['review'] => 'agreements.agConflict',
            $latest['status'] === 'accepted' => 'agreements.agAccepted',
            $latest['status'] === 'declined' => 'notifications.inboxAgreementDeclined',
            $latest['status'] === 'changes' => 'agreements.agChanges',
            (bool) $latest[$desk['side'].'At'] => 'agreements.agWaiting',
            default => 'agreements.agReview',
        });
        $parts[] = $label('marketplace.jobsUnits');
        $parts[] = $label('agreements.agBoundary');

        return implode("\n", $parts);
    }

    /** @param array<string,mixed> $terms
     * @return list<mixed> */
    private function schedule(array $terms): array
    {
        $lessons = $terms['lessons'];

        return [$terms['start'], $terms['end'], $terms['frequency'], array_column($lessons, 'date'),
            array_column($lessons, 'time'), array_column($lessons, 'minutes')];
    }
}
