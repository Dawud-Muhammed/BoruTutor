import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    List,
    SlidersHorizontal,
} from 'lucide-react';
import { useState } from 'react';
import { LocalizedDateInput } from '@/components/shared/calendar-preference';
import WrappingSelect from '@/components/shared/wrapping-select';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import { convertDate } from '@/lib/calendar';
import type { CalendarView, calendarWindow } from '@/lib/calendar';
import { dateText, localDate, monthNames } from '@/lib/translations';
import { Confirmation } from './decision';
import { states } from './types';

const views = {
    agenda: 'bkAgenda',
    month: 'calendarMonth',
    week: 'bkWeek',
    day: 'calendarDay',
} as const;
const filters = { all: 'all', pending: 'bkPending', ...states } as const;
const formats = {
    all: 'workTypes',
    formatOnline: 'formatOnline',
    formatInPerson: 'formatInPerson',
} as const;
export type Choices = {
    date: string;
    view: CalendarView;
    status: keyof typeof filters;
    format: keyof typeof formats;
    page: number;
};
type Props = {
    selected: Choices;
    range: ReturnType<typeof calendarWindow>;
    today: string;
    choose: (values: Partial<Choices>) => void;
};
function DatePicker({
    date,
    choose,
}: {
    date: string;
    choose: (d: string) => void;
}) {
    const { t } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const [value, set] = useState(() => localDate(date)![calendar]);
    const result = convertDate(value);
    return (
        <Confirmation
            id="date"
            label={t('bkChooseDate')}
            hint={t(calendar)}
            valid={!!result}
            onConfirm={() => result && choose(result.iso)}
        >
            <LocalizedDateInput
                id="booking-date"
                legend={t('bkChooseDate')}
                value={result?.[calendar] ?? value}
                onChange={set}
            />
        </Confirmation>
    );
}

export function Toolbar({ selected, range, today, choose }: Props) {
    const { t, format } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const { status, date, view } = selected;
    const { from, to, previous, next } = range;
    const day = localDate(date)![calendar];
    const label =
        view === 'month'
            ? monthNames(calendar, t)[day.month - 1] + ' ' + day.year
            : view === 'day'
              ? dateText(day, t)
              : format.date(from, calendar, t) +
                ' – ' +
                format.date(to, calendar, t);
    const count = Number(status !== 'all') + Number(selected.format !== 'all');
    return (
        <div className="space-y-3 rounded-xl border bg-card p-[min(3vw,1rem)] shadow-xs">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div
                    className="flex flex-wrap gap-1 rounded-lg bg-muted p-1"
                    role="group"
                    aria-label={t('bkCalendar')}
                >
                    {(Object.keys(views) as CalendarView[]).map((v) => (
                        <Button
                            key={v}
                            className="motion-select min-h-11"
                            type="button"
                            variant={view === v ? 'default' : 'ghost'}
                            data-test={'booking-' + v}
                            aria-pressed={view === v}
                            onClick={() => choose({ view: v })}
                        >
                            {v === 'agenda' ? (
                                <List aria-hidden />
                            ) : v === 'month' ? (
                                <CalendarDays aria-hidden />
                            ) : null}
                            {t(views[v])}
                        </Button>
                    ))}
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => choose({ date: today })}
                    >
                        {t('calendarToday')}
                    </Button>
                    <DatePicker
                        key={date}
                        date={date}
                        choose={(date) => choose({ date, view: 'day' })}
                    />
                </div>
            </div>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <div className="flex gap-1">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label={t('previous')}
                            className="motion-select size-11"
                            data-test="booking-previous"
                            disabled={!previous}
                            onClick={() =>
                                previous && choose({ date: previous })
                            }
                        >
                            <ChevronLeft aria-hidden />
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label={t('next')}
                            className="motion-select size-11"
                            data-test="booking-next"
                            disabled={!next}
                            onClick={() => next && choose({ date: next })}
                        >
                            <ChevronRight aria-hidden />
                        </Button>
                    </div>
                    <h2
                        id="booking-range"
                        tabIndex={-1}
                        aria-live="polite"
                        className="text-lg font-bold"
                    >
                        <span key={label} className="motion-enter inline-block">
                            {label}
                        </span>
                    </h2>
                </div>
                <details>
                    <summary className="inline-flex min-h-11 cursor-pointer items-center gap-2 font-semibold text-link">
                        <SlidersHorizontal
                            className="size-4 shrink-0"
                            aria-hidden
                        />
                        {t('filter')}
                        {count > 0 && ' (' + format.number(count) + ')'}
                    </summary>
                    <div className="grid gap-2">
                        <label className="grid gap-1">
                            {t('status')}
                            <WrappingSelect
                                name="status"
                                value={status}
                                label={t(filters[status])}
                                onChange={(e) =>
                                    choose({
                                        status: e.target
                                            .value as Choices['status'],
                                    })
                                }
                            >
                                {Object.entries(filters).map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {t(label)}
                                    </option>
                                ))}
                            </WrappingSelect>
                        </label>
                        <label className="grid gap-1">
                            {t('workType')}
                            <WrappingSelect
                                name="format"
                                value={selected.format}
                                label={t(formats[selected.format])}
                                onChange={(e) =>
                                    choose({
                                        format: e.target
                                            .value as Choices['format'],
                                    })
                                }
                            >
                                {Object.entries(formats).map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {t(label)}
                                    </option>
                                ))}
                            </WrappingSelect>
                        </label>
                    </div>
                </details>
            </div>
        </div>
    );
}
