import { usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useContext, useState } from 'react';
import { FieldErrors, TextField } from '@/components/profiles/fields';
import { LocalizedDateInput } from '@/components/shared/calendar-preference';
import { Timestamp } from '@/components/shared/timestamp';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import { shift, convertDate, daysInMonth } from '@/lib/calendar';
import type { CalendarDate } from '@/lib/calendar';
import { localDate } from '@/lib/translations';
import { manual } from './plan';
import { card, grid } from './summary';
import type { Lesson, Terms } from './types';

function DateEntry({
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
                className="cursor-pointer rounded-md border border-input p-2 text-sm"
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

type Props = {
    terms: Terms;
    free: boolean;
    patch: (terms: Partial<Terms>) => void;
    zone: string;
};
export function LessonFields({ terms, free, patch, zone }: Props) {
    const { t } = useLanguage();
    const { maxMinutes, maxLessons } = usePage().props.lessonLimits;
    const {
        preferences: { calendar },
    } = useAppearance();
    const month = terms.unit === 'month' && localDate(terms.start)?.[calendar];
    const monthEnd =
        month && convertDate({ ...month, day: daysInMonth(month) })?.iso;
    const { lessons } = terms;
    const errors = useContext(FieldErrors);
    function edit(index: number, change: Partial<Lesson>) {
        patch({
            lessons: lessons.map((lesson, i) =>
                i === index ? { ...lesson, ...change } : lesson,
            ),
        });
    }
    function resize(next: Lesson[], end: string) {
        patch({
            lessons: next,
            end,
            frequency:
                terms.unit === 'week'
                    ? next.length
                    : Math.min(terms.frequency, next.length),
            grouping: next.length === 1 ? 'together' : terms.grouping,
        });
    }
    const last = lessons[lessons.length - 1];
    function add() {
        if (!last.date || last.date >= '9999-12-31') return;
        const date = shift(last.date, 1);
        resize(
            [...lessons, { date, time: last.time, minutes: last.minutes }],
            date > terms.end ? date : terms.end,
        );
    }
    return (
        <section id="pr-lessons" tabIndex={-1} className={card + ' space-y-4'}>
            <h2 className="workspace-heading">
                {t('agSchedule')} · {lessons.length}
            </h2>
            <p className="text-sm text-muted-foreground">{zone}</p>
            {manual(terms, free) && (
                <p className="text-sm text-muted-foreground">
                    {t('agAllocationHint')}
                </p>
            )}
            {errors?.lessons && (
                <p role="alert" className="text-sm text-destructive-foreground">
                    {errors.lessons}
                </p>
            )}
            <DateEntry
                name="start"
                label={t('prFrom')}
                value={terms.start}
                change={(start) => patch({ start })}
            />
            <DateEntry
                name="end"
                label={t('prTo')}
                value={terms.end}
                change={(end) => patch({ end })}
            />
            {monthEnd && (
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => patch({ end: monthEnd })}
                >
                    {t('agMonthEnd')} · <Timestamp value={monthEnd} dateOnly />
                </Button>
            )}
            <TextField
                name="frequency"
                label={t('workFrequency')}
                min={1}
                max={lessons.length}
                type="number"
                inputMode="numeric"
                value={String(terms.frequency || '')}
                readOnly={terms.unit === 'week'}
                update={(n) => patch({ frequency: Number(n) })}
            />
            {lessons.map((lesson, i) => {
                const id = 'lessons.' + i + '.';
                return (
                    <fieldset
                        key={i}
                        className="min-w-0 space-y-3 border-t pt-3"
                    >
                        <legend className="pr-3 font-semibold">
                            {t('agLesson', { number: String(i + 1) })}
                        </legend>
                        <DateEntry
                            name={id + 'date'}
                            label={t('agLesson', { number: String(i + 1) })}
                            value={lesson.date}
                            change={(date) => edit(i, { date })}
                        />
                        <div className={grid}>
                            <TextField
                                name={id + 'time'}
                                label={t('prStart') + ' (16:00)'}
                                value={lesson.time}
                                maxLength={5}
                                update={(time) => edit(i, { time })}
                            />
                            <TextField
                                name={id + 'minutes'}
                                label={t('ofDuration')}
                                min={1}
                                max={maxMinutes}
                                type="number"
                                inputMode="numeric"
                                value={String(lesson.minutes || '')}
                                update={(n) => edit(i, { minutes: Number(n) })}
                            />
                            {manual(terms, free) && (
                                <TextField
                                    name={id + 'allocation'}
                                    label={t('agAllocation')}
                                    inputMode="decimal"
                                    maxLength={16}
                                    value={lesson.allocation ?? ''}
                                    update={(allocation) =>
                                        edit(i, { allocation })
                                    }
                                />
                            )}
                        </div>
                        {lessons.length > 1 && (
                            <Button
                                variant="outline"
                                type="button"
                                onClick={() =>
                                    resize(
                                        lessons.filter(
                                            (_, index) => index !== i,
                                        ),
                                        terms.end,
                                    )
                                }
                            >
                                {t('prRemove')} ·{' '}
                                {t('agLesson', { number: String(i + 1) })}
                            </Button>
                        )}
                    </fieldset>
                );
            })}
            {terms.unit !== 'session' && lessons.length < maxLessons && (
                <Button
                    variant="outline"
                    type="button"
                    data-test="agreement-add"
                    disabled={!last.date || last.date >= '9999-12-31'}
                    onClick={add}
                >
                    <Plus aria-hidden />
                    {t('agAdd')}
                </Button>
            )}
        </section>
    );
}
