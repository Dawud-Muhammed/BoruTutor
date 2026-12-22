import { usePage } from '@inertiajs/react';
import { Check, Undo2 } from 'lucide-react';
import { TextField } from '@/components/profiles/fields';
import { weekdays } from '@/components/profiles/lessons';
import { AvailabilitySummary } from '@/components/requests/availability';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import { weekIndex } from '@/lib/calendar';
import { localDate, monthNames } from '@/lib/translations';
import { Coverage } from './coverage';
import { LessonFields } from './lesson-fields';
import { choices, period, template } from './plan';
import { card, grid } from './summary';
import type { Desk, Hours, Pattern, Terms } from './types';

const choice =
    'motion-select inline-flex min-h-11 min-w-0 items-center justify-center gap-1.5 rounded-lg border px-3 py-2 text-sm font-medium hover:bg-muted aria-pressed:border-link aria-pressed:bg-secondary aria-pressed:text-link';
const modes = {
    single: 'agSingle',
    repeat: 'agRepeat',
    custom: 'agCustom',
} as const;

function Times({
    value,
    name,
    change,
}: {
    value: Hours;
    name: string;
    change: (range: Hours) => void;
}) {
    const { t } = useLanguage();
    return (
        <div className={grid}>
            {(['from', 'to'] as const).map((key) => (
                <TextField
                    key={key}
                    type="time"
                    name={name + '.' + key}
                    label={t(key === 'from' ? 'prStart' : 'prEnd')}
                    value={value[key]}
                    update={(v) => change({ ...value, [key]: v })}
                />
            ))}
        </div>
    );
}

function Week({
    pattern,
    update,
}: {
    pattern: Pattern;
    update: (part: Partial<Pattern>) => void;
}) {
    const { t } = useLanguage();
    const { days, times, exclude } = pattern;
    function toggle(day: number) {
        update(
            days.includes(day)
                ? {
                      days: days.filter((n) => n !== day),
                      times: times.filter((time) => time.day !== day),
                      exclude: exclude.filter(
                          (date) => weekIndex(date) + 1 !== day,
                      ),
                  }
                : { days: [...days, day].sort((a, b) => a - b) },
        );
    }
    return (
        <>
            <fieldset className="min-w-0">
                <legend className="mb-2 text-sm font-medium">
                    {t('agPickDays')}
                </legend>
                <div className="flex flex-wrap gap-2">
                    {weekdays.map((key, i) => (
                        <button
                            key={key}
                            data-test={'plan-day-' + (i + 1)}
                            className={choice}
                            type="button"
                            aria-pressed={days.includes(i + 1)}
                            onClick={() => toggle(i + 1)}
                        >
                            {days.includes(i + 1) && (
                                <Check
                                    aria-hidden
                                    className="size-4 shrink-0"
                                />
                            )}
                            {t(key)}
                        </button>
                    ))}
                </div>
            </fieldset>
            {days.length > 0 && (
                <details className="text-sm">
                    <summary className="min-h-11 cursor-pointer py-3 font-medium text-link">
                        {t('agDifferent')}
                    </summary>
                    {days.map((day) => {
                        const override = times.find((time) => time.day === day);
                        const others = times.filter((time) => time.day !== day);
                        return (
                            <div key={day} className="space-y-1">
                                <label className="flex min-h-11 items-center gap-2">
                                    <input
                                        className="size-5 shrink-0 accent-primary"
                                        type="checkbox"
                                        checked={!!override}
                                        onChange={() =>
                                            update({
                                                times: override
                                                    ? others
                                                    : [
                                                          ...others,
                                                          {
                                                              day,
                                                              from: pattern.from,
                                                              to: pattern.to,
                                                          },
                                                      ],
                                            })
                                        }
                                    />
                                    {t(weekdays[day - 1])}
                                </label>
                                {override && (
                                    <Times
                                        name={
                                            'pattern.times.' +
                                            times.indexOf(override)
                                        }
                                        value={override}
                                        change={(range) =>
                                            update({
                                                times: times.map((time) =>
                                                    time.day === day
                                                        ? { day, ...range }
                                                        : time,
                                                ),
                                            })
                                        }
                                    />
                                )}
                            </div>
                        );
                    })}
                </details>
            )}
        </>
    );
}
function Exceptions({
    dates,
    pattern,
    update,
}: {
    dates: string[];
    pattern: Pattern;
    update: (part: Partial<Pattern>) => void;
}) {
    const { t, format } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const months = monthNames(calendar, t);
    const { exclude } = pattern;
    return (
        <fieldset className="min-w-0">
            <legend className="mb-2 text-sm font-medium">
                {t('agSkipDates')}
            </legend>
            <div
                role="region"
                aria-label={t('agSchedule')}
                className="grid max-h-72 grid-cols-[repeat(auto-fit,minmax(min(100%,8rem),1fr))] gap-2 overflow-y-auto p-1"
            >
                {dates.map((iso) => {
                    const skipped = exclude.includes(iso);
                    const date = localDate(iso)![calendar];
                    const Icon = skipped ? Undo2 : Check;
                    return (
                        <button
                            type="button"
                            key={iso}
                            data-test={'plan-date-' + iso}
                            aria-pressed={!skipped}
                            aria-label={t(skipped ? 'agRestore' : 'agSkip', {
                                date: format.date(iso, calendar, t),
                            })}
                            onClick={() =>
                                update({
                                    exclude: skipped
                                        ? exclude.filter((x) => x !== iso)
                                        : [...exclude, iso].sort(),
                                })
                            }
                            className={choice + ' justify-start text-start'}
                        >
                            <Icon className="size-4 shrink-0" aria-hidden />
                            <span>
                                <span
                                    className={
                                        skipped
                                            ? 'line-through'
                                            : 'font-semibold'
                                    }
                                >
                                    {format.number(date.day)}{' '}
                                    {months[date.month - 1]}
                                </span>
                                <span className="block text-xs">
                                    {t(weekdays[weekIndex(iso)])}
                                </span>
                            </span>
                        </button>
                    );
                })}
            </div>
        </fieldset>
    );
}

type Props = {
    terms: Terms;
    plan?: Terms;
    desk: Desk;
    patch: (part: Partial<Terms>) => void;
};
export function PatternFields({ terms, plan, desk, patch }: Props) {
    const { t } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const { maxLessons } = usePage().props.lessonLimits;
    const { pattern, start, end, unit } = terms;
    const kind = pattern?.kind ?? 'custom';
    const dates = choices(start, end, pattern?.days ?? [], maxLessons);
    function select(mode: keyof typeof modes) {
        if (mode === kind) return;
        if (mode === 'custom') {
            patch({ ...plan, pattern: undefined });
            return;
        }
        const first = terms.lessons[0];
        const next = template(mode, first);
        if (pattern) {
            next.from = pattern.from;
            next.to = pattern.to;
        }
        next.split = mode === 'repeat' && !desk.history.length;
        const range =
            mode === 'repeat'
                ? period(start, unit, calendar)
                : { start, end: start };
        patch({ ...range, pattern: next });
    }
    function update(part: Partial<Pattern>) {
        if (pattern) patch({ pattern: { ...pattern, ...part } });
    }
    return (
        <>
            <section
                className={card + ' space-y-3'}
                id="pr-pattern"
                tabIndex={-1}
            >
                <h2 className="workspace-heading">{t('agSchedule')}</h2>
                <div className="flex flex-wrap gap-2">
                    {(Object.keys(modes) as (keyof typeof modes)[]).map(
                        (mode) => (
                            <button
                                type="button"
                                key={mode}
                                data-test={'plan-' + mode}
                                className={choice}
                                aria-pressed={mode === kind}
                                onClick={() => select(mode)}
                            >
                                {t(modes[mode])}
                            </button>
                        ),
                    )}
                </div>
                <details className="text-sm">
                    <summary className="min-h-11 cursor-pointer py-3 font-semibold text-link">
                        {t('agSource')}
                    </summary>
                    <p>
                        {t('ofSchedule')} · <bdi>{desk.source.schedule}</bdi>
                    </p>
                    <p>
                        {t('agPreferences')} ·{' '}
                        <AvailabilitySummary
                            availability={desk.source.availability}
                            compact
                        />
                    </p>
                </details>
                {pattern && (
                    <div className="motion-enter space-y-3">
                        <Coverage
                            terms={terms}
                            change={(range) =>
                                patch({
                                    ...range,
                                    pattern: {
                                        ...pattern,
                                        exclude: pattern.exclude.filter(
                                            (iso) =>
                                                iso >= range.start &&
                                                iso <= range.end,
                                        ),
                                    },
                                })
                            }
                        />
                        <Times value={pattern} name="pattern" change={update} />
                        <p className="text-sm text-muted-foreground">
                            {t('rqZone')}
                        </p>
                        {kind === 'repeat' && (
                            <>
                                {unit === 'session' && (
                                    <p className="text-sm font-medium">
                                        {t('agFixed')}
                                    </p>
                                )}
                                <Week pattern={pattern} update={update} />
                                {dates.length > 0 && (
                                    <Exceptions
                                        dates={dates}
                                        pattern={pattern}
                                        update={update}
                                    />
                                )}
                                {!desk.voluntary &&
                                    ['week', 'month'].includes(unit) &&
                                    dates.length - pattern.exclude.length >
                                        1 && (
                                        <label className="flex min-h-11 items-start gap-3 rounded-lg bg-muted p-3 text-sm">
                                            <input
                                                className="size-5 shrink-0 accent-primary"
                                                data-test="plan-split"
                                                type="checkbox"
                                                checked={pattern.split}
                                                onChange={(e) =>
                                                    update({
                                                        split: e.target.checked,
                                                    })
                                                }
                                            />
                                            {t('agSplit')}
                                        </label>
                                    )}
                            </>
                        )}
                    </div>
                )}
            </section>
            {!pattern && (
                <LessonFields
                    terms={terms}
                    patch={patch}
                    free={desk.voluntary}
                    zone={desk.source.timezone}
                />
            )}
        </>
    );
}
