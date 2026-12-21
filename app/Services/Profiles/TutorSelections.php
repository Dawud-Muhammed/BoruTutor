<?php

declare(strict_types=1);

namespace App\Services\Profiles;

use App\Queries\ProfileData;
use App\Support\Localization\FieldMessages;

final readonly class TutorSelections
{
    public function __construct(private ProfileData $profiles) {}

    /** @param array<string,mixed> $data */
    public function validate(array $data): void
    {
        $options = $this->profiles->options(true);
        foreach (ProfileData::GROUPS as $group) {
            if (array_diff($data[$group], $options[$group]) || count($data[$group]) !== count(array_unique($data[$group]))) {
                throw FieldMessages::failure($group, 'verification.vReference');
            }
        }
        if (array_diff($data['area'], [
            ...(in_array('formatInPerson', $data['format'], true) ? ['areaBahirDar'] : []),
            ...(in_array('formatOnline', $data['format'], true) ? ['areaNationwide'] : []),
        ])) {
            throw FieldMessages::failure('area', 'verification.vReference');
        }
        $seen = [];
        foreach ($data['pairs'] as $pair) {
            $code = $pair['subject'].'/'.$pair['grade'];
            if (! in_array($pair['subject'], $options['subject'], true)
                || ! in_array($pair['grade'], $options['grade'], true) || isset($seen[$code])) {
                throw FieldMessages::failure('pairs', 'verification.vReference');
            }
            $seen[$code] = true;
        }
        $windows = $data['availability'];
        usort($windows, static fn ($a, $b) => [(int) $a['day'], $a['start']] <=> [(int) $b['day'], $b['start']]);
        $end = [];
        foreach ($windows as $window) {
            $day = (int) $window['day'];
            if ($window['start'] >= $window['end'] || ($end[$day] ?? '') > $window['start']
                || ! in_array($window['format'], $data['format'], true)) {
                throw FieldMessages::failure('availability', 'verification.vPeriod');
            }
            $end[$day] = $window['end'];
        }
    }
}
