import { usePage } from '@inertiajs/react';
import { Choice, Choices, TextField } from '@/components/profiles/fields';
import { units, weekdays } from '@/components/profiles/lessons';
import type { Unit } from '@/components/profiles/lessons';
import { LocalizedDateInput } from '@/components/shared/calendar-preference';
import { useLanguage } from '@/hooks/use-language';
import { calendars, convertDate } from '@/lib/calendar';
import type { Calendar, CalendarDate } from '@/lib/calendar';
import { localDate } from '@/lib/translations';
import { labels, santim } from './terms';
import type { Fields, Terms } from './terms';

export function Price({ data, count }: { data: Terms; count: number }) {
    const { t, format } = useLanguage();
    const rate = santim(data.amount);
    const total = rate * (data.per_person ? count : 1);
    if (!rate || !Number.isSafeInteger(total)) return null;
    return (
        <output
            className="block rounded-lg bg-secondary p-3 text-sm font-semibold wrap-anywhere"
            aria-atomic="true"
        >
            {t('workBudget')} · {t(units[data.unit])}
            {count > 1 && <> · {t(data.per_person ? 'rqPer' : 'rqFlat')}</>}
            <span className="block pt-1 text-lg">
                {data.per_person && (
                    <>
                        {format.etb(rate)} × {format.number(count)} ={' '}
                    </>
                )}
                {format.etb(total)}
            </span>
        </output>
    );
}

type DateFields = Fields & {
    invalidDate: CalendarDate | null;
    setInvalidDate: (value: CalendarDate | null) => void;
};
function StartDate({ data, patch, invalidDate, setInvalidDate }: DateFields) {
    const { t } = useLanguage();
    const value = invalidDate ?? localDate(data.start_date)![data.calendar];
    function change(date: CalendarDate) {
        const converted = convertDate(date);
        setInvalidDate(converted ? null : date);
        patch({
            calendar: date.calendar,
            start_date: converted?.iso ?? '',
        });
    }
    return (
        <>
            <Choice
                name="calendar"
                value={value.calendar}
                label={t('calendarPreference')}
                update={(c) =>
                    change(
                        convertDate(value)?.[c as Calendar] ?? {
                            ...value,
                            calendar: c as Calendar,
                        },
                    )
                }
            >
                {calendars.map((c) => (
                    <option key={c} value={c}>
                        {t(c)}
                    </option>
                ))}
            </Choice>
            <LocalizedDateInput
                id="pr-start_date"
                legend={t('workStart')}
                value={value}
                onChange={change}
            />
        </>
    );
}

export default function Schedule({
    data,
    patch,
    count,
    invalidDate,
    setInvalidDate,
}: DateFields & { count: number }) {
    const { t, format } = useLanguage();
    const { maxMinutes } = usePage().props.lessonLimits;
    function coverage(unit: Unit, frequency: number) {
        patch({
            unit,
            frequency: unit === 'session' ? 1 : frequency,
            sessions:
                unit === 'session'
                    ? 1
                    : unit === 'week'
                      ? frequency
                      : unit === 'month'
                        ? Math.min(
                              Math.max(data.sessions, frequency),
                              frequency * 5,
                          )
                        : Math.max(data.sessions, frequency),
        });
    }
    return (
        <>
            <div className="grid gap-4 sm:grid-cols-2">
                <TextField
                    name="amount"
                    inputMode="decimal"
                    maxLength={16}
                    label={t('prRate')}
                    value={data.amount ?? ''}
                    update={(amount) => patch({ amount })}
                />
                <Choice
                    name="unit"
                    label={t('workBasis')}
                    value={data.unit}
                    update={(unit) => coverage(unit as Unit, data.frequency)}
                >
                    {Object.entries(units).map(([unit, key]) => (
                        <option key={unit} value={unit}>
                            {t(key)}
                        </option>
                    ))}
                </Choice>
                {count > 1 && (
                    <Choice
                        name="per_person"
                        label={t('workLearners')}
                        value={data.per_person ? 'each' : 'flat'}
                        update={(v) => patch({ per_person: v === 'each' })}
                    >
                        <option value="flat">{t('rqFlat')}</option>
                        <option value="each">{t('rqPer')}</option>
                    </Choice>
                )}
            </div>
            <Price data={data} count={count} />
            <div>
                <h3 className="font-semibold">{t('workSchedule')}</h3>
                <p className="text-sm text-muted-foreground">
                    {t('prGeneral')}
                </p>
            </div>
            <Choices
                name="days"
                label={t('prAvailability')}
                options={[...weekdays]}
                selected={data.days.map((d) => weekdays[d - 1])}
                change={(days) =>
                    patch({
                        days: weekdays.flatMap((day, i) =>
                            days.includes(day) ? [i + 1] : [],
                        ),
                    })
                }
            />
            <div className="grid gap-4 sm:grid-cols-2">
                {(['start', 'end'] as const).map((name) => (
                    <TextField
                        key={name}
                        name={name}
                        label={t(labels[name])}
                        value={data[name]}
                        type="time"
                        update={(value) => patch({ [name]: value })}
                    />
                ))}
            </div>
            <div className="grid gap-4 sm:grid-cols-3">
                {(['duration', 'frequency', 'sessions'] as const).map(
                    (name) => (
                        <TextField
                            key={name}
                            name={name}
                            label={t(labels[name])}
                            hint={
                                name === 'duration'
                                    ? format.number(1) +
                                      '–' +
                                      format.number(maxMinutes)
                                    : undefined
                            }
                            readOnly={
                                name !== 'duration' &&
                                (data.unit === 'session' ||
                                    (data.unit === 'week' &&
                                        name === 'sessions'))
                            }
                            value={String(data[name] || '')}
                            inputMode="numeric"
                            maxLength={5}
                            update={(value) => {
                                if (!/^\d*$/.test(value)) return;
                                if (
                                    name === 'frequency' &&
                                    data.unit === 'week'
                                )
                                    coverage('week', Number(value));
                                else patch({ [name]: Number(value) });
                            }}
                        />
                    ),
                )}
            </div>
            {data.unit !== 'hour' && (
                <p className="text-sm text-muted-foreground">
                    {t(data.unit === 'month' ? 'ofBasis' : 'ofCoverage')}
                </p>
            )}
            <StartDate {...{ data, patch, invalidDate, setInvalidDate }} />
        </>
    );
}
