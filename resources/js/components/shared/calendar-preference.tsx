import { CalendarDays, ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { CalendarSwitcher } from '@/components/shared/display-controls';
import WrappingSelect from '@/components/shared/wrapping-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import { adjacentMonth, convertDate, daysInMonth } from '@/lib/calendar';
import type { CalendarDate } from '@/lib/calendar';
import { dateText, localDate, monthNames } from '@/lib/translations';

function today() {
    const result = localDate(new Date());
    if (!result) throw new RangeError('Unsupported local year');
    return result;
}

export function LocalizedDateInput({
    legend,
    id,
    value,
    onChange,
}: {
    id: string;
    legend?: string;
    value: CalendarDate;
    onChange: (date: CalendarDate) => void;
}) {
    const { t } = useLanguage();
    const { calendar, day, month, year } = value;
    const months = monthNames(calendar, t);
    const last = daysInMonth(value);
    const date = convertDate(value);
    const other = calendar === 'ethiopian' ? 'gregorian' : 'ethiopian';
    const invalidDay =
        last > 0 && (!Number.isInteger(day) || day < 1 || day > last);
    const invalidYear = !last || (!date && !invalidDay);
    const previous = adjacentMonth(value, -1);
    const next = adjacentMonth(value, 1);
    const errorId = id + '-error';

    return (
        <fieldset className="grid min-w-0 gap-4 border-t pt-4">
            <legend className="pr-2 font-semibold">
                {legend ?? t('calendarExample')}
            </legend>
            <div className="grid min-w-0 [grid-template-columns:repeat(auto-fit,minmax(min(100%,11rem),1fr))] gap-3">
                <div className="grid min-w-0 content-end gap-2">
                    <Label htmlFor={id + '-year'}>{t('calendarYear')}</Label>
                    <Input
                        id={id + '-year'}
                        type="number"
                        inputMode="numeric"
                        min={1}
                        max={9999}
                        required
                        value={Number.isFinite(year) ? year : ''}
                        aria-invalid={invalidYear}
                        aria-describedby={invalidYear ? errorId : undefined}
                        onChange={(e) =>
                            onChange({ ...value, year: e.target.valueAsNumber })
                        }
                    />
                </div>
                <div className="grid min-w-0 content-end gap-2">
                    <Label htmlFor={id + '-month'}>{t('calendarMonth')}</Label>
                    <WrappingSelect
                        id={id + '-month'}
                        label={months[month - 1]}
                        value={month}
                        onChange={(e) =>
                            onChange({
                                ...value,
                                month: Number(e.target.value),
                            })
                        }
                    >
                        {months.map((label, i) => (
                            <option key={i + 1} value={i + 1}>
                                {label}
                            </option>
                        ))}
                    </WrappingSelect>
                </div>
                <div className="grid min-w-0 content-end gap-2">
                    <Label htmlFor={id + '-day'}>{t('calendarDay')}</Label>
                    <Input
                        id={id + '-day'}
                        type="number"
                        inputMode="numeric"
                        min={1}
                        max={last || undefined}
                        required
                        value={Number.isFinite(day) ? day : ''}
                        aria-invalid={invalidDay}
                        aria-describedby={invalidDay ? errorId : undefined}
                        onChange={(e) =>
                            onChange({ ...value, day: e.target.valueAsNumber })
                        }
                    />
                </div>
            </div>
            {!date && (
                <p
                    role="alert"
                    id={errorId}
                    className="text-sm font-semibold text-destructive-foreground"
                >
                    <a
                        className="underline"
                        href={'#' + id + (invalidYear ? '-year' : '-day')}
                    >
                        {invalidYear
                            ? t('calendarYearError')
                            : t('calendarDayError', { last: String(last) })}
                    </a>
                </p>
            )}
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    aria-label={t('calendarPrevious')}
                    title={t('calendarPrevious')}
                    disabled={!previous}
                    onClick={() => previous && onChange(previous)}
                >
                    <ChevronLeft aria-hidden />
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    aria-label={t('calendarNext')}
                    title={t('calendarNext')}
                    disabled={!next}
                    onClick={() => next && onChange(next)}
                >
                    <ChevronRight aria-hidden />
                </Button>
                <Button
                    type="button"
                    variant="secondary"
                    onClick={() => onChange(today()[calendar])}
                >
                    <CalendarDays aria-hidden />
                    {t('calendarToday')}
                </Button>
            </div>
            <output
                htmlFor={[id + '-year', id + '-month', id + '-day'].join(' ')}
                data-testid="equivalent-date"
                aria-atomic="true"
                className="grid min-w-0 gap-1 rounded-lg bg-muted p-4 empty:hidden"
            >
                {date && (
                    <>
                        <span className="text-sm text-muted-foreground">
                            {t('calendarEquivalent', { name: t(other) })}
                        </span>
                        <time
                            dateTime={date.iso}
                            className="text-lg font-semibold text-link"
                        >
                            {dateText(date[other], t)}
                        </time>
                    </>
                )}
            </output>
        </fieldset>
    );
}

export default function CalendarPreference() {
    const { t } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const [entry, setEntry] = useState(() => today()[calendar]);
    const value =
        entry.calendar === calendar
            ? entry
            : (convertDate(entry) ?? today())[calendar];

    return (
        <section className="section">
            <Heading
                title={t('calendarHeading')}
                description={t('calendarHint')}
            />
            <CalendarSwitcher />
            <LocalizedDateInput
                id="calendar"
                value={value}
                onChange={setEntry}
            />
        </section>
    );
}
