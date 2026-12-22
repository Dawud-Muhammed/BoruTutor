import { useRef } from 'react';
import { Choices, TextField } from '@/components/profiles/fields';
import { weekdays } from '@/components/profiles/lessons';
import { useLanguage } from '@/hooks/use-language';
import { preferred } from './availability';
import type { DayWindow } from './availability';
import { labels } from './terms';
import type { Fields, Terms } from './terms';

type Timing = Pick<Terms, 'days' | 'start' | 'end' | 'availability'>;

function separate(times: DayWindow[]): Timing {
    const first = times[0];
    return {
        days: times.map(({ day }) => day),
        start: first.start,
        end: first.end,
        availability: times.length > 1 ? { flexible: false, times } : undefined,
    };
}

export default function FreeTime({ data, patch }: Fields) {
    const { t } = useLanguage();
    const { days, start, end, availability } = data;
    const previous = useRef<Timing>({
        days: [1],
        start: '16:00',
        end: '18:00',
        availability: undefined,
    });
    const current = preferred(data);
    const individual = !!availability && !current.flexible;
    function changeDays(days: number[]) {
        if (individual && days.length)
            patch(
                separate(
                    days.map(
                        (day) =>
                            current.windows.find((w) => w.day === day) ?? {
                                day,
                                start,
                                end,
                            },
                    ),
                ),
            );
        else patch({ days, availability: undefined });
    }
    return (
        <section className="min-w-0 space-y-2">
            <h3 className="text-xl font-semibold">{t('rqWhen')}</h3>
            <p className="text-sm text-muted-foreground">
                {t('rqAlternatives')}
            </p>
            <label className="flex min-h-11 cursor-pointer items-center gap-2 font-medium">
                <input
                    type="checkbox"
                    name="flexible"
                    checked={current.flexible}
                    className="size-5 shrink-0 accent-primary"
                    onChange={({ target }) => {
                        if (target.checked) {
                            previous.current = {
                                days,
                                start,
                                end,
                                availability,
                            };
                            patch({
                                days: [1, 2, 3, 4, 5, 6, 7],
                                start: '00:00',
                                end: '23:59',
                                availability: { flexible: true, times: [] },
                            });
                        } else patch(previous.current);
                    }}
                />
                {t('rqFlexible')}
            </label>
            {!current.flexible && (
                <>
                    <Choices
                        name="days"
                        label={t('rqOption')}
                        options={[...weekdays]}
                        selected={days.map((day) => weekdays[day - 1])}
                        change={(next) =>
                            changeDays(
                                weekdays.flatMap((day, i) =>
                                    next.includes(day) ? [i + 1] : [],
                                ),
                            )
                        }
                    />
                    {days.length > 1 && (
                        <label className="flex min-h-11 cursor-pointer items-center gap-2 text-sm font-medium">
                            <input
                                type="checkbox"
                                name="separate"
                                checked={individual}
                                className="size-5 shrink-0 accent-primary"
                                onChange={({ target }) =>
                                    patch(
                                        target.checked
                                            ? separate(current.windows)
                                            : { availability: undefined },
                                    )
                                }
                            />
                            {t('rqSeparate')}
                        </label>
                    )}
                    <div
                        id="pr-availability"
                        tabIndex={-1}
                        className="min-w-0 space-y-3"
                    >
                        {(individual
                            ? current.windows
                            : [{ day: 0, start, end }]
                        ).map((range) => (
                            <fieldset
                                key={range.day}
                                className="motion-enter min-w-0 space-y-1"
                            >
                                <legend className="text-sm font-semibold">
                                    {range.day > 0 &&
                                        t(weekdays[range.day - 1]) + ' · '}
                                    {t('rqZone')}
                                </legend>
                                <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,10rem),1fr))] gap-3">
                                    {(['start', 'end'] as const).map(
                                        (field) => (
                                            <TextField
                                                key={field}
                                                type="time"
                                                name={
                                                    range.day > 0
                                                        ? field +
                                                          '-' +
                                                          range.day
                                                        : field
                                                }
                                                label={t(labels[field])}
                                                value={range[field]}
                                                update={(value) =>
                                                    patch(
                                                        individual
                                                            ? separate(
                                                                  current.windows.map(
                                                                      (w) =>
                                                                          w.day ===
                                                                          range.day
                                                                              ? {
                                                                                    ...w,
                                                                                    [field]:
                                                                                        value,
                                                                                }
                                                                              : w,
                                                                  ),
                                                              )
                                                            : {
                                                                  [field]:
                                                                      value,
                                                              },
                                                    )
                                                }
                                            />
                                        ),
                                    )}
                                </div>
                            </fieldset>
                        ))}
                    </div>
                </>
            )}
        </section>
    );
}
