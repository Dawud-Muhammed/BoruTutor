import PreferenceDetails from './preference-details';
import { CalendarDays } from 'lucide-react';
import { Choice, TextField } from '@/components/profiles/fields';
import { units } from '@/components/profiles/lessons';
import type { Unit } from '@/components/profiles/lessons';
import { LocalizedDateInput } from '@/components/shared/calendar-preference';
import { useLanguage } from '@/hooks/use-language';
import { calendars, convertDate } from '@/lib/calendar';
import type { Calendar, CalendarDate } from '@/lib/calendar';
import { localDate } from '@/lib/translations';
import { preferred, AvailabilitySummary, LessonSummary } from './availability';
import FreeTime from './free-time';
import { changeBasis, LessonPreference } from './lesson-preference';
import { santim } from './terms';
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
    const start = data.start_date
        ? format.date(data.start_date, data.calendar, t) +
          ' · ' +
          t(data.calendar)
        : t('rqInvalid');
    const preferredDays = preferred(data);
    return (
        <div className="motion-enter @container">
            <div className="grid min-w-0 items-start gap-5 @2xl:grid-cols-[minmax(0,1fr)_16rem]">
                <div
                    className="min-w-0 space-y-4"
                    id="request-time"
                    tabIndex={-1}
                >
                    <FreeTime data={data} patch={patch} />
                    <PreferenceDetails
                        initial={
                            !!invalidDate ||
                            data.start_date < localDate(new Date())!.iso
                        }
                    >
                        <summary
                            data-test="start-choice"
                            className="cursor-pointer py-2 text-sm font-semibold text-link"
                        >
                            {t('workStart')} · {start}
                        </summary>
                        <div className="motion-enter grid min-w-0 gap-4 pt-2">
                            <StartDate
                                {...{
                                    data,
                                    patch,
                                    invalidDate,
                                    setInvalidDate,
                                }}
                            />
                        </div>
                    </PreferenceDetails>
                    <div className="space-y-4 border-t pt-4">
                        <h3 className="text-xl font-semibold">
                            {t('workBudget')}
                        </h3>
                        <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,11rem),1fr))] gap-3">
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
                                update={(unit) =>
                                    patch(changeBasis(unit as Unit, data))
                                }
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
                                    update={(v) =>
                                        patch({ per_person: v === 'each' })
                                    }
                                >
                                    <option value="flat">{t('rqFlat')}</option>
                                    <option value="each">{t('rqPer')}</option>
                                </Choice>
                            )}
                        </div>
                        <LessonPreference
                            lesson={{
                                duration: data.duration,
                                unit: data.unit,
                                frequency: data.frequency,
                                sessions: data.sessions,
                            }}
                            update={patch}
                        />
                        {data.unit !== 'hour' && (
                            <p className="text-sm text-muted-foreground">
                                {t(
                                    data.unit === 'month'
                                        ? 'ofBasis'
                                        : 'ofCoverage',
                                )}
                            </p>
                        )}
                    </div>
                </div>
                <aside
                    className="min-w-0 space-y-3 rounded-2xl border bg-muted p-4 text-sm wrap-anywhere @2xl:sticky @2xl:top-24"
                    data-test="preferred-summary"
                >
                    <div className="flex items-center gap-2 text-link">
                        <CalendarDays className="size-5 shrink-0" aria-hidden />
                        <h3 className="font-semibold">{t('rqOption')}</h3>
                    </div>
                    <div
                        className="space-y-2"
                        aria-live="polite"
                        aria-atomic="true"
                    >
                        <p className="text-base font-semibold">
                            <AvailabilitySummary availability={preferredDays} />
                        </p>
                        <p>
                            {t('workStart')} · {start}
                        </p>
                        <p className="font-semibold">
                            <LessonSummary lesson={data} />
                        </p>
                        <p>{t(data.format)}</p>
                    </div>
                    <Price data={data} count={count} />
                    <a
                        href="#request-time"
                        className="action-link inline-flex min-h-11 items-center"
                    >
                        {t('rqEdit')}
                    </a>
                </aside>
            </div>
        </div>
    );
}
