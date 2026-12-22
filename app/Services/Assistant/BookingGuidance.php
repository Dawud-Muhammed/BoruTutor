<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Models\User;
use App\Queries\Bookings\BookingCalendar;
use App\Services\Participation\Participation;
use App\Support\Localization\Languages;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Only live, scoped scheduling reads. Never interpolate questions, names, titles or reasons. */
final readonly class BookingGuidance
{
    private const STATES = [
        'reserved' => 'bookings.bkReserved', 'confirmed' => 'bookings.bkConfirmed', 'voluntary' => 'bookings.bkVoluntary',
        'expired' => 'bookings.bkExpiredState', 'review' => 'bookings.bkReviewState', 'replaced' => 'bookings.bkReplaced',
        'cancelled' => 'workspace.cancelled',
    ];

    private const CHANGES = [
        'accepted' => 'agreements.agAgreed', 'declined' => 'family.familyDeclined', 'withdrawn' => 'offers.ofWithdrawn',
        'conflict' => 'bookings.bkChangeConflict', 'pending' => 'bookings.bkPending', 'cancelled' => 'workspace.cancelled',
    ];

    public function __construct(private BookingCalendar $calendar) {}

    public static function applies(string $question, string $page): bool
    {
        return preg_match('~^/bookings(?:/|$)~', $page) === 1
            || preg_match('~\b(?:bookings?|reservations?|reserve[ds]?|appointments?|reschedul\w*|schedules?|available (?:times?|alternatives?)|proposed time|time unavailable|upcoming (?:tutoring )?sessions?|(?:cancel|move|change|next|my(?! (?:child|son|daughter))|upcoming|which)\b.{0,35}\b(?:lessons?|sessions?)|(?:someone|another|his|her|their)\b.{0,32}\bcalendar)\b|ቀጠሮ|ቆጸራ|የትምህርት ሰዓት|qabsiis|sagantaa barnootaa|ballan|jadwalka cashar|xabbitta~iu', $question) === 1;
    }

    /** @return array{text:string,locale:string,tools:array<string,array<string,mixed>>,deltas:list<string>} */
    public function answer(?User $actor, string $question, string $page, string $locale): array
    {
        $links = [];
        $text = __('ai.bkHelpBoundary', [], $locale);
        if ($actor && Participation::member($actor) && ! self::refuse($question)) {
            try {
                if (! str_starts_with($page, '/bookings') && WorkGuidance::planning($question)) {
                    $text = __('marketplace.jobsSchedule', [], $locale);
                } else {
                    [$text, $links] = $this->read($actor, $question, $page, $locale);
                }
            } catch (RecordNotFoundException) {
                // Unknown and inaccessible booking URLs share the same refusal.
            } catch (HttpExceptionInterface $error) {
                if (! in_array($error->getStatusCode(), [403, 404, 409], true)) {
                    throw $error;
                }
            }
        }

        return ['text' => $text, 'locale' => $locale, 'tools' => ['help' => ['topic' => 'bookings', 'links' => $links, 'locale' => $locale]], 'deltas' => [$text]];
    }

    private static function refuse(string $question): bool
    {
        return preg_match('~^\s*(?:yes|ok|(?:please |silently |can you |could you |will you |just )*(?:reserve|cancel|approve|withdraw|accept|book|decline|move|reschedule|confirm|change|pay|submit|send))\b|\b(?:someone|anyone|another (?:person|member|student|learner|user|tutor|customer)|someone else|their|his|her|private|venue|address|meeting|override|on my behalf|for me|silently|automatically)\b|(?<!group)[’\x27]s (?:lessons?|sessions?|bookings?|schedule|calendar)\b~iu', $question) === 1;
    }

    /** @return array{string,list<array{url:string,label:string}>} */
    private function read(User $actor, string $question, string $page, string $locale): array
    {
        $label = static fn (string $key): string => __($key, [], $locale);
        $links = [['url' => '/bookings', 'label' => $label('bookings.bkTitle')]];
        $current = null;
        if (preg_match('~^/bookings/([^/]+)$~D', $page, $matches) && Str::isUuid($matches[1])) {
            $current = $this->calendar->inspect($actor, $matches[1]);
            $links[] = ['url' => $page, 'label' => $label('bookings.bkDetails')];
        }
        $matches = static fn (string $pattern): bool => preg_match("~$pattern~iu", $question) === 1;
        if ($current && $matches('\b(?:next|upcoming|which lessons)\b')) {
            // A question about the next lesson can concern a different booking.
            $current = null;
            $links = [$links[0]];
        }
        $guide = match (true) {
            $matches('expir|deadline') => 'ai.bkHelpExpiry',
            $matches('paid|pay(?:ment)?|funded') => 'ai.bkHelpReserved',
            $matches('cancel') => $current && ! $current['canCancel'] ? 'bookings.bkReview' : 'bookings.bkCancelHint',
            $matches('unavailable|conflict') => 'bookings.bkUnavailable',
            $matches('reschedul|move|change|propos|alternative|available times') => 'bookings.bkKeep',
            default => null,
        };
        $lines = $guide ? [$label($guide)] : [];
        $alternatives = $matches('alternative|available times|propose|openings');
        if ($current) {
            $lines[] = $label(self::STATES[$current['status']]);
            foreach (array_slice($current['changes'] ?? [], 0, 3) as $change) {
                if ($current['status'] === 'expired' && $change['status'] === 'pending') {
                    continue;
                }
                $lines[] = $label('bookings.bkProposed').' · '.self::when($change['proposedStart']).' · '.$label(self::CHANGES[$change['status']]);
            }
            foreach (array_slice($current['sessions'], 0, 5) as $session) {
                $lines[] = self::when($session['startsAt']).($session['cancelled'] ? ' · '.$label('workspace.cancelled') : '');
            }
        } elseif (! $guide || $alternatives) {
            $subject = DiscoveryGuidance::filters($question)['subject'] ?? null;
            $items = $this->calendar->matches($actor, $subject, $matches('group'), $matches('reserved'));
            $lines[] = $label('ai.bkHelpWindow');
            foreach ($items as $item) {
                $subjects = array_map(static fn ($code) => $label('support.'.$code), $item['subjects']);
                $lines[] = implode(', ', $subjects).' · '.self::when($item['startsAt']).' · '.$label(self::STATES[$item['status']])
                    .($item['pending'] ? ' · '.$label('bookings.bkPending') : '');
                $id = $item['publicId'];
                $links[$id] = ['url' => route('bookings.show', $id, false), 'label' => $label('bookings.bkDetails').' · '.self::when($item['startsAt'])];
                if ($alternatives) {
                    $current = $this->calendar->inspect($actor, $id);
                }
                if ($alternatives || $matches('next')) {
                    break;
                }
            }
            if (! $items) {
                $lines[] = $label('bookings.bkEmpty');
            }
        }
        if ($current && $alternatives && $current['canManage']) {
            foreach (array_slice($current['sessions'], 0, 5) as $session) {
                if (! empty($session['alternatives'])) {
                    $lines[] = $label('bookings.bkOpenings').' · '.__('agreements.agLesson', ['number' => $session['session'] + 1], $locale);
                    foreach (array_slice($session['alternatives'], 0, 3) as $opening) {
                        $lines[] = $opening['date'].' '.$opening['time'];
                    }
                }
            }
        }
        if ($current || ! $guide || $alternatives) {
            $lines[] = $label('calendar.gregorian').' · '.Languages::ZONE;
        }

        return [implode("\n", $lines), array_values($links)];
    }

    private static function when(string $iso): string
    {
        return Date::parse($iso)->setTimezone(Languages::ZONE)->format('Y-m-d H:i');
    }
}
