import { useContext, useState } from 'react';
import { FieldErrors, TextField } from '@/components/profiles/fields';
import { LocalizedDateInput } from '@/components/shared/calendar-preference';
import { Timestamp } from '@/components/shared/timestamp';
import WrappingSelect from '@/components/shared/wrapping-select';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import { convertDate, daysInMonth } from '@/lib/calendar';
import type { CalendarDate } from '@/lib/calendar';
import { localDate, monthNames } from '@/lib/translations';
import { period } from './plan';
import { grid } from './summary';
import type { Terms } from './types';

export function DateEntry({
    name,
    label,
    value,
    change,
}: {
    name: string;
    label: string;
    value: string;
    change: (v: string) => void;
}) {
    const {
        preferences: { calendar },
    } = useAppearance();
    const [invalid, set] = useState<CalendarDate>();
    const errors = useContext(FieldErrors);
    const date =
        localDate(value)?.[calendar] ??
        invalid ??
        localDate(new Date())?.[calendar];
    if (!date) return null;
    return (
        <details className="min-w-0">
            <summary
                id={'pr-' + name}
                className="min-h-11 cursor-pointer rounded-lg border border-input p-3 text-sm hover:bg-muted"
            >
                <strong>{label}</strong>{' '}
                {value && (
                    <span className="text-link">
                        <Timestamp value={value} dateOnly />
                    </span>
                )}
            </summary>
            {errors?.[name] && (
                <p className="text-sm text-destructive-foreground">
                    {errors[name]}
                </p>
            )}
            <LocalizedDateInput
                id={'date-' + name}
                legend={label}
                value={date}
                onChange={(entry) => {
                    const result = convertDate(entry);
                    set(result ? undefined : entry);
                    change(result?.iso ?? '');
                }}
            />
        </details>
    );
}

type Range = Pick<Terms, 'start' | 'end'>;
type MonthProps = { start: string; change: (value: Range) => void };
function Month({ start, change }: MonthProps) {
    const { t } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const [invalid, setInvalid] = useState<CalendarDate>();
    const date =
        localDate(start)?.[calendar] ??
        invalid ??
        localDate(new Date())![calendar];
    const months = monthNames(calendar, t);
    function update(next: CalendarDate) {
        const from = convertDate({ ...next, day: 1 });
        const to = convertDate({ ...next, day: daysInMonth(next) });
        setInvalid(from && to ? undefined : next);
        change({ start: from?.iso ?? '', end: to?.iso ?? '' });
    }
    return (
        <div className={grid}>
            <label className="grid min-w-0 content-start gap-2 text-sm font-medium">
                {t('calendarMonth')}
                <WrappingSelect
                    name="plan-month"
                    id="plan-month"
                    label={months[date.month - 1]}
                    value={date.month}
                    onChange={(e) =>
                        update({ ...date, month: Number(e.target.value) })
                    }
                >
                    {months.map((month, i) => (
                        <option key={i} value={i + 1}>
                            {month}
                        </option>
                    ))}
                </WrappingSelect>
            </label>
            <TextField
                name="plan-year"
                label={t('calendarYear')}
                type="number"
                inputMode="numeric"
                min={1}
                max={9999}
                value={date.year ? String(date.year) : ''}
                update={(v) => update({ ...date, year: Number(v) })}
                hint={invalid ? t('calendarYearError') : undefined}
            />
        </div>
    );
}

export function Coverage({
    terms,
    change,
}: {
    terms: Terms;
    change: (value: Range) => void;
}) {
    const { t } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const [range, setRange] = useState(false);
    const { start, end, unit } = terms;
    if (terms.pattern?.kind === 'single')
        return (
            <DateEntry
                name="start"
                value={start}
                label={t('bkChooseDate')}
                change={(date) => change({ start: date, end: date })}
            />
        );
    const whole = period(start, unit, calendar);
    const monthly = unit === 'month';
    const showMonth =
        monthly &&
        !range &&
        (!start || (start === whole.start && end === whole.end));
    return (
        <div className="space-y-2">
            {showMonth ? (
                <Month key={calendar} start={start} change={change} />
            ) : (
                <div className={grid}>
                    <DateEntry
                        name="start"
                        value={start}
                        label={t('prFrom')}
                        change={(date) =>
                            change(
                                unit === 'week'
                                    ? period(date, unit, calendar)
                                    : { start: date, end },
                            )
                        }
                    />
                    <DateEntry
                        name="end"
                        value={end}
                        label={t('prTo')}
                        change={(date) => change({ start, end: date })}
                    />
                </div>
            )}
            {monthly && (
                <Button
                    type="button"
                    variant="link"
                    className="min-h-11 px-0"
                    disabled={!start}
                    onClick={() => {
                        if (!showMonth) change(whole);
                        setRange(showMonth);
                    }}
                >
                    {t(showMonth ? 'agRange' : 'agFullMonth')}
                </Button>
            )}
        </div>
    );
}
