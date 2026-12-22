import { ChevronDown } from 'lucide-react';
import { units, weekdays } from '@/components/profiles/lessons';
import { Timestamp } from '@/components/shared/timestamp';
import { localDate } from '@/lib/translations';
import { useLanguage } from '@/hooks/use-language';
import type { DiscoveryProps, SearchFilters } from '@/types/discovery';
import type { LabelKey } from '@/types/workspace';
import type { Edit } from './use-search';

type Props = Pick<DiscoveryProps, 'choices'> & {
    draft: SearchFilters;
    edit: Edit;
    showMore: boolean;
};

type Option = readonly [string, LabelKey];

export function Choice({
    name,
    label,
    empty,
    options,
    value,
    onChange,
}: {
    name: string;
    empty?: LabelKey | null;
    label: LabelKey;
    options: Option[];
    value?: string;
    onChange: (next: string) => void;
}) {
    const { t } = useLanguage();
    const selected = options.find(([code]) => code === value);
    return (
        <label className="find-choice">
            <span>{t(label)}</span>
            <span className="find-select">
                <span aria-hidden>
                    {t(selected?.[1] ?? empty ?? 'findAny')}
                </span>
                <ChevronDown aria-hidden />
                <select
                    id={'find-' + name}
                    data-test={'find-' + name}
                    value={value ?? ''}
                    onChange={(e) => onChange(e.target.value)}
                >
                    {name !== 'sort' && empty !== null && (
                        <option value="">{t(empty ?? 'findAny')}</option>
                    )}
                    {options.map(([code, key]) => (
                        <option value={code} key={code}>
                            {t(key)}
                        </option>
                    ))}
                </select>
            </span>
        </label>
    );
}

export function FilterFields({ draft, edit, choices, showMore }: Props) {
    const { t } = useLanguage();
    const supports = draft.support ?? [];
    const pairs = (keys: LabelKey[]) => keys.map((key) => [key, key] as const);
    const formats: Option[] = [
        ['', 'findAny'],
        ['formatOnline', 'siteOnline'],
        ['formatInPerson', 'findInPerson'],
    ];
    return (
        <>
            <fieldset>
                <legend>{t('prFormats')}</legend>
                <div className="find-radio">
                    {formats.map(([key, label]) => (
                        <label key={key}>
                            <input
                                type="radio"
                                name="format"
                                value={key}
                                checked={(draft.format ?? '') === key}
                                data-test={'find-format-' + (key || 'any')}
                                onChange={() => edit({ format: key })}
                            />
                            <span>{t(label)}</span>
                        </label>
                    ))}
                </div>
            </fieldset>
            <fieldset className="find-price-range">
                <legend>{t('findPrice')}</legend>
                <Choice
                    name="unit"
                    label="prUnit"
                    value={draft.unit}
                    options={Object.entries(units)}
                    onChange={(unit) => edit({ unit })}
                />
                <div className="find-pair">
                    {(['min', 'max'] as const).map((name) => (
                        <label key={name}>
                            {t(name === 'min' ? 'findMinimum' : 'findMaximum')}
                            <input
                                className="find-input"
                                type="text"
                                inputMode="decimal"
                                autoComplete="off"
                                id={'find-' + name}
                                data-test={'find-' + name}
                                value={draft[name] ?? ''}
                                onChange={(e) =>
                                    edit({ [name]: e.target.value })
                                }
                            />
                        </label>
                    ))}
                </div>
            </fieldset>
            <Choice
                name="grade"
                label="familyGrade"
                value={draft.grade}
                options={pairs(choices.grade)}
                onChange={(grade) => edit({ grade })}
            />
            <Choice
                name="language"
                label="prLanguages"
                value={draft.language}
                options={pairs(choices.teaching_language)}
                onChange={(language) => edit({ language })}
            />
            <label className="find-check">
                <input
                    type="checkbox"
                    data-test="find-volunteer"
                    checked={!!draft.volunteer}
                    onChange={(e) => edit({ volunteer: e.target.checked })}
                />
                <span>{t('findVolunteer')}</span>
            </label>
            <details data-test="find-more" open={showMore || undefined}>
                <summary>{t('findMore')}</summary>
                <div className="find-options">
                    <Choice
                        name="method"
                        label="prMethods"
                        value={draft.method}
                        options={pairs(choices.method)}
                        onChange={(method) => edit({ method })}
                    />
                    <fieldset>
                        <legend>{t('prAvailability')}</legend>
                        <Choice
                            name="day"
                            label="prDay"
                            value={String(draft.day ?? '')}
                            options={weekdays.map((key, i) => [
                                String(i + 1),
                                key,
                            ])}
                            onChange={(day) =>
                                edit({
                                    day: day ? Number(day) : undefined,
                                    date: undefined,
                                })
                            }
                        />
                        <label className="block">
                            {t('findDate')}
                            <input
                                type="date"
                                id="find-date"
                                data-test="find-date"
                                className="find-input"
                                min={localDate(new Date())?.iso}
                                value={draft.date ?? ''}
                                onChange={(e) =>
                                    edit({
                                        day: undefined,
                                        date: e.target.value || undefined,
                                    })
                                }
                            />
                        </label>
                        {draft.date && localDate(draft.date) && (
                            <Timestamp value={draft.date} dateOnly />
                        )}
                        <div className="find-pair">
                            {(['start', 'end'] as const).map((name) => (
                                <label key={name}>
                                    {t(name === 'start' ? 'prStart' : 'prEnd')}
                                    <input
                                        className="find-input"
                                        type="time"
                                        id={'find-' + name}
                                        data-test={'find-' + name}
                                        value={draft[name] ?? ''}
                                        onChange={(e) =>
                                            edit({ [name]: e.target.value })
                                        }
                                    />
                                </label>
                            ))}
                        </div>
                        <p className="mt-2 text-sm text-muted-foreground">
                            {draft.date
                                ? t('findDated') + ' · Africa/Addis_Ababa'
                                : t('findRecurring')}
                        </p>
                    </fieldset>
                    <fieldset>
                        <legend>{t('findSupport')}</legend>
                        {choices.accommodation.map((key) => (
                            <label key={key} className="find-check">
                                <input
                                    type="checkbox"
                                    data-test={'find-support-' + key}
                                    id={'find-' + key}
                                    checked={supports.includes(key)}
                                    onChange={(e) =>
                                        edit({
                                            support: e.target.checked
                                                ? [...supports, key]
                                                : supports.filter(
                                                      (v) => v !== key,
                                                  ),
                                        })
                                    }
                                />
                                <span>{t(key)}</span>
                            </label>
                        ))}
                    </fieldset>
                </div>
            </details>
        </>
    );
}
