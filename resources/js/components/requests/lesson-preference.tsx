import PreferenceDetails from './preference-details';
import { usePage } from '@inertiajs/react';
import { useContext, useState } from 'react';
import { FieldErrors } from '@/components/profiles/fields';
import type { Unit } from '@/components/profiles/lessons';
import { useLanguage } from '@/hooks/use-language';

import { useLessonLength } from './availability';

const presets = [30, 45, 60, 90, 120];
type Lesson = {
    unit: Unit;
    frequency: number;
    sessions: number;
    duration: number;
};

export function changeBasis(
    unit: Unit,
    current: Pick<Lesson, 'frequency' | 'sessions'>,
) {
    const frequency = unit === 'session' ? 1 : current.frequency;
    const sessions =
        unit === 'session' || unit === 'week' ? frequency : current.sessions;
    return { unit, frequency, sessions };
}

export function LessonPreference({
    lesson,
    update,
    prefix = 'pr-',
}: {
    lesson: Lesson;
    update: (value: Lesson) => void;
    prefix?: string;
}) {
    const { t, format } = useLanguage();
    const length = useLessonLength();
    const { maxMinutes } = usePage().props.lessonLimits;
    const { duration, frequency, sessions, unit } = lesson;
    const [custom, setCustom] = useState(!presets.includes(duration));
    const errors = useContext(FieldErrors);
    function number(
        name: 'frequency' | 'sessions',
        label: string,
        max: number,
    ) {
        const id = prefix + name;
        const error = errors?.[name];
        return (
            <div className="grid min-w-0 gap-1">
                <label className="text-sm font-medium" htmlFor={id}>
                    {label}
                </label>
                <input
                    className="workspace-input"
                    id={id}
                    name={name}
                    value={lesson[name] || ''}
                    inputMode="numeric"
                    maxLength={String(max).length}
                    aria-invalid={!!error}
                    aria-describedby={error ? id + '-error' : undefined}
                    onChange={(event) => {
                        if (!/^\d*$/.test(event.target.value)) return;
                        const value = Number(event.target.value);
                        update({
                            ...lesson,
                            [name]: value,
                            ...(name === 'frequency' && unit === 'week'
                                ? { sessions: value }
                                : {}),
                        });
                    }}
                />
                {error && (
                    <span
                        id={id + '-error'}
                        className="text-sm text-destructive-foreground"
                    >
                        {error}
                    </span>
                )}
            </div>
        );
    }
    return (
        <div className="min-w-0 space-y-3">
            <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,11rem),1fr))] items-start gap-3">
                <label className="grid min-w-0 gap-1 text-sm font-medium">
                    {t('rqLength')}
                    <select
                        className="workspace-input"
                        name="length"
                        value={custom ? 'custom' : duration}
                        onChange={(event) => {
                            const next = event.target.value;
                            setCustom(next === 'custom');
                            if (next !== 'custom')
                                update({ ...lesson, duration: Number(next) });
                        }}
                    >
                        {presets
                            .filter((n) => n <= maxMinutes)
                            .map((n) => (
                                <option key={n} value={n}>
                                    {length(n)}
                                </option>
                            ))}
                        <option value="custom">{t('rqCustom')}</option>
                    </select>
                </label>
                {custom && (
                    <fieldset className="grid min-w-0 grid-cols-[repeat(auto-fit,minmax(min(100%,5rem),1fr))] gap-2">
                        <legend className="sr-only">{t('rqLength')}</legend>
                        {(['hours', 'minutes'] as const).map((unit) => {
                            const hours = unit === 'hours';
                            const max = hours
                                ? Math.floor(maxMinutes / 60)
                                : 59;
                            return (
                                <label
                                    key={unit}
                                    className="grid min-w-0 gap-1 text-sm font-medium"
                                >
                                    {t(hours ? 'rqHours' : 'rqMinutes')}
                                    <select
                                        className="workspace-input"
                                        name={unit}
                                        id={
                                            prefix +
                                            (hours ? 'duration' : 'minutes')
                                        }
                                        aria-invalid={!!errors?.duration}
                                        aria-describedby={
                                            errors?.duration
                                                ? prefix + 'duration-error'
                                                : undefined
                                        }
                                        value={
                                            hours
                                                ? Math.floor(duration / 60)
                                                : duration % 60
                                        }
                                        onChange={({ target }) =>
                                            update({
                                                ...lesson,
                                                duration: hours
                                                    ? Number(target.value) *
                                                          60 +
                                                      (duration % 60)
                                                    : Math.floor(
                                                          duration / 60,
                                                      ) *
                                                          60 +
                                                      Number(target.value),
                                            })
                                        }
                                    >
                                        {Array.from(
                                            { length: max + 1 },
                                            (_, n) => (
                                                <option key={n} value={n}>
                                                    {format.number(n)}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                </label>
                            );
                        })}
                        {errors?.duration && (
                            <span
                                id={prefix + 'duration-error'}
                                className="col-span-full text-sm text-destructive-foreground"
                            >
                                {errors.duration}
                            </span>
                        )}
                    </fieldset>
                )}
            </div>
            {unit !== 'session' && (
                <PreferenceDetails
                    initial={sessions !== 1 || frequency !== 1}
                    invalid={!!errors?.frequency || !!errors?.sessions}
                >
                    <summary
                        data-test="lesson-counts"
                        className="cursor-pointer py-2 text-sm font-semibold text-link"
                    >
                        {sessions === 1
                            ? t('rqLesson')
                            : t('workSessions') + ' ' + format.number(sessions)}
                        {' · '}
                        {t('rqRepeat')}
                    </summary>
                    <div className="motion-enter grid grid-cols-[repeat(auto-fit,minmax(min(100%,11rem),1fr))] gap-3 py-2">
                        {number('frequency', t('workFrequency'), 7)}
                        {unit !== 'week' &&
                            number('sessions', t('workSessions'), 32767)}
                    </div>
                </PreferenceDetails>
            )}
        </div>
    );
}
