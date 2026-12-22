import { X } from 'lucide-react';
import { units, weekdays } from '@/components/profiles/lessons';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import type { SearchFilters } from '@/types/discovery';
import type { LabelKey } from '@/types/workspace';
import { updateFilters } from './use-search';

type Chip = { key: string; label: string; patch: SearchFilters };

export function useChips(filters: SearchFilters) {
    const { t, format } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const chips: Chip[] = [];
    if (filters.q)
        chips.push({ key: 'q', label: filters.q, patch: { q: undefined } });
    for (const name of [
        'subject',
        'area',
        'format',
        'grade',
        'language',
        'method',
    ] as const) {
        const key = filters[name];
        if (key)
            chips.push({
                key: name,
                label: t(key as LabelKey),
                patch: { [name]: undefined },
            });
    }
    if (filters.lat != null)
        chips.push({
            key: 'device',
            label: t('findLocation'),
            patch: { lat: undefined, lng: undefined },
        });
    if (filters.unit && filters.unit in units)
        chips.push({
            key: 'unit',
            label: t(units[filters.unit as keyof typeof units]),
            patch: { unit: undefined, min: undefined, max: undefined },
        });
    for (const name of ['min', 'max', 'start', 'end'] as const) {
        if (!filters[name]) continue;
        const title = {
            min: 'findMinimum',
            max: 'findMaximum',
            start: 'prStart',
            end: 'prEnd',
        } as const;
        chips.push({
            key: name,
            label: t(title[name]) + ' ' + filters[name],
            patch:
                name === 'start'
                    ? { start: undefined, end: undefined, date: undefined }
                    : name === 'end'
                      ? { end: undefined, date: undefined }
                      : { [name]: undefined },
        });
    }
    if (filters.date)
        chips.push({
            key: 'date',
            label: format.date(filters.date, calendar, t),
            patch: { date: undefined },
        });
    if (filters.day)
        chips.push({
            key: 'day',
            label: t(weekdays[filters.day - 1]),
            patch: { day: undefined },
        });
    if (filters.volunteer)
        chips.push({
            key: 'volunteer',
            label: t('findVolunteer'),
            patch: { volunteer: false },
        });
    for (const key of filters.support ?? [])
        chips.push({
            key,
            label: t(key as LabelKey),
            patch: { support: filters.support?.filter((k) => k !== key) },
        });
    return chips;
}

export function ActiveFilters({
    chips,
    applied,
    search,
}: {
    chips: Chip[];
    applied: SearchFilters;
    search: (filters: SearchFilters) => void;
}) {
    const { t } = useLanguage();
    if (!chips.length) return null;
    return (
        <div className="find-chips">
            {chips.map(({ key, label, patch }) => (
                <button
                    type="button"
                    key={key}
                    aria-label={t('findClear') + ' · ' + label}
                    onClick={() => search(updateFilters(applied, patch))}
                >
                    <span dir="auto">{label}</span>
                    <X aria-hidden />
                </button>
            ))}
            <button
                type="button"
                className="action-link"
                onClick={() => search({})}
            >
                {t('findReset')}
            </button>
        </div>
    );
}
