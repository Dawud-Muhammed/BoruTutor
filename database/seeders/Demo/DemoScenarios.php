<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Enums\AccountCategory;
use DomainException;

final class DemoScenarios
{
    public const COMMUNITY = [
        'guardian' => 'Almaz Example',
        'second-guardian' => 'Berhanu Sample',
        'hana' => 'Hana Sample',
        'liya' => 'Liya Example',
        'abel' => 'Abel Sample',
        'sami' => 'Sami Example',
        'ruth' => 'Ruth Sample',
        'kebede' => 'Kebede Example',
    ];

    /** Dependencies appear before the profiles that need them. */
    public const NAMES = [
        'owner' => 'Hirut Sample',
        'staff' => 'Mekdes Example',
        'basic-reviewer' => 'Kebede Sample',
        'tutor-reviewer' => 'Saba Example',
        'other-reviewer' => 'Tesfaye Sample',
        'revoked-staff' => 'Yared Example',
        'member' => 'Feven Sample',
        'no-profile' => 'Tewodros Example',
        'basic-draft' => 'Meron Sample',
        'basic-pending' => 'Yonatan Example',
        'basic-approved' => 'Aster Sample',
        'basic-rejected' => 'Fikir Example',
        'aspiring' => 'Birtukan Sample',
        'tutor-draft' => 'Nardos Example',
        'tutor-pending' => 'Amanuel Sample',
        'online' => 'Rahel Example',
        'in-person' => 'Eyob Sample',
        'hybrid' => 'Selam Example',
        'tutor-private' => 'Kalkidan Sample',
        'tutor-rejected' => 'Amare Example',
        'tutor-resubmitted' => 'Mihret Sample',
        'tutor-revoked' => 'Dawit Example',
        ...self::COMMUNITY,
        ...DemoDiscovery::TUTORS,
        ...DemoDiscovery::EXCLUDED,
    ];

    public static function category(string $key): AccountCategory
    {
        return match ($key) {
            'owner' => AccountCategory::Owner,
            'staff', 'basic-reviewer', 'tutor-reviewer', 'other-reviewer', 'revoked-staff' => AccountCategory::Staff,
            default => AccountCategory::Member,
        };
    }

    /**
     * @param  list<string>  $selection
     * @return list<string>
     */
    public static function keys(array $selection, bool $remove): array
    {
        if (array_diff($selection, array_keys(self::NAMES)) || ($remove && ! $selection)) {
            throw new DomainException('Choose named scenarios with --scenario. Use --list for the catalogue.');
        }
        if (! $selection) {
            return array_keys(self::NAMES);
        }
        if (! $remove) {
            if (array_intersect($selection, array_keys(self::COMMUNITY))) {
                array_push($selection, 'hybrid', 'basic-pending', ...array_keys(self::COMMUNITY));
            }
            if (array_intersect($selection, ['basic-approved', 'basic-pending', 'basic-rejected'])) {
                $selection[] = 'basic-reviewer';
            }
            if (array_intersect($selection, ['tutor-pending', 'online', 'in-person', 'hybrid', 'tutor-private',
                'tutor-rejected', 'tutor-resubmitted', 'tutor-revoked', ...array_keys(DemoDiscovery::TUTORS), ...array_keys(DemoDiscovery::EXCLUDED)])) {
                $selection[] = 'tutor-reviewer';
            }
            if (array_intersect($selection, ['basic-reviewer', 'tutor-reviewer', 'other-reviewer', 'revoked-staff'])) {
                $selection[] = 'owner';
            }
        }

        return array_values(array_intersect(array_keys(self::NAMES), $selection));
    }
}
