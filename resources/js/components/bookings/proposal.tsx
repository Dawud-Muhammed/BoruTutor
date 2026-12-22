import { useState } from 'react';
import { grid } from '@/components/agreements/summary';
import { LocalizedDateInput } from '@/components/shared/calendar-preference';
import { Timestamp } from '@/components/shared/timestamp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import { convertDate, plannedSlot } from '@/lib/calendar';
import { localDate } from '@/lib/translations';
import { DateLabel, When } from './appointment';
import { Reason } from './cancellation';
import { Confirmation } from './decision';
import type { Controls, Detail, Session, Slot } from './types';

export function Comparison({ before, after }: { before: Slot; after: Slot }) {
    const { t } = useLanguage();
    return (
        <div className={grid}>
            {(
                [
                    ['bkCurrent', before],
                    ['bkProposed', after],
                ] as const
            ).map(([label, slot]) => (
                <div
                    key={label}
                    className="space-y-1 rounded-lg border bg-card p-[min(3vw,0.75rem)]"
                >
                    <p className="text-sm font-semibold text-muted-foreground">
                        {t(label)}
                    </p>
                    <When slot={slot} />
                </div>
            ))}
        </div>
    );
}

export function Proposal({
    data,
    lesson,
    controls,
}: {
    data: Detail;
    lesson: Session;
    controls: Controls;
}) {
    const { t, format } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const [entry, select] = useState(
        () => localDate(lesson.startsAt)![calendar],
    );
    const [time, setTime] = useState(() => format.time(lesson.startsAt));
    const [reason, setReason] = useState('');
    const converted = convertDate(entry);
    const date = converted?.iso ?? '';
    const name = 'booking-date-' + lesson.session;
    const [open, toggle] = useState(false);
    const duration =
        (Date.parse(lesson.endsAt) - Date.parse(lesson.startsAt)) / 60000;
    const validTime = /^([01]\d|2[0-3]):[0-5]\d$/.test(time);
    const slot = date && validTime ? plannedSlot(date, time, duration) : null;
    const proposed =
        slot &&
        date >= data.start &&
        date <= data.end &&
        localDate(slot.startsAt) &&
        localDate(slot.endsAt)
            ? slot
            : null;
    const changed =
        proposed &&
        Date.parse(proposed.startsAt) !== Date.parse(lesson.startsAt);
    return (
        <div className="space-y-3">
            <Button
                type="button"
                data-test={'booking-propose-' + lesson.session}
                aria-expanded={open}
                onClick={() => toggle(!open)}
                disabled={controls.busy}
            >
                {t(open ? 'close' : 'bkPropose')}
            </Button>
            {open && (
                <fieldset
                    className="min-w-0 space-y-4 rounded-lg bg-muted p-[min(3vw,1rem)]"
                    disabled={controls.busy}
                >
                    <legend className="sr-only">{t('bkPropose')}</legend>
                    <p>{t('bkKeep')}</p>
                    {!!lesson.alternatives?.length && (
                        <div className="space-y-2">
                            <strong>{t('bkOpenings')}</strong>
                            <div className="flex flex-wrap gap-2">
                                {lesson.alternatives.map((option) => (
                                    <Button
                                        key={option.date + option.time}
                                        type="button"
                                        variant="outline"
                                        data-test="booking-alternative"
                                        onClick={() => {
                                            select(
                                                localDate(option.date)![
                                                    calendar
                                                ],
                                            );
                                            setTime(option.time);
                                        }}
                                    >
                                        <span>
                                            <DateLabel value={option.date} /> ·{' '}
                                            {option.time}
                                        </span>
                                    </Button>
                                ))}
                            </div>
                        </div>
                    )}
                    <p className="text-sm font-medium">
                        {t('coverage')} ·{' '}
                        <Timestamp dateOnly value={data.start} /> –{' '}
                        <Timestamp dateOnly value={data.end} />
                    </p>
                    <LocalizedDateInput
                        id={name}
                        legend={t('bkChooseDate')}
                        value={converted?.[calendar] ?? entry}
                        onChange={select}
                    />
                    {slot && !proposed && (
                        <p
                            role="alert"
                            className="font-medium text-destructive-foreground"
                        >
                            <a href={'#' + name + '-day'} className="underline">
                                {t('comCoverage')}
                            </a>
                        </p>
                    )}
                    <label className="grid gap-2 font-semibold">
                        {t('prStart')} · {data.timezone}
                        <Input
                            className="max-w-xs bg-card"
                            id={'booking-time-' + lesson.session}
                            name="time"
                            inputMode="text"
                            placeholder="14:00"
                            maxLength={5}
                            value={time}
                            aria-invalid={!validTime}
                            aria-describedby={
                                !validTime ? name + '-time-error' : undefined
                            }
                            onChange={(e) => setTime(e.target.value)}
                        />
                    </label>
                    {!validTime && (
                        <p
                            id={name + '-time-error'}
                            className="font-medium text-destructive-foreground"
                        >
                            {t('prStart')} · 00:00 – 23:59
                        </p>
                    )}
                    <Reason
                        id={'booking-reason-' + lesson.session}
                        value={reason}
                        update={setReason}
                    />
                    <Confirmation
                        label={t('bkPropose')}
                        hint={t('bkKeep')}
                        id="submit-change"
                        disabled={!changed || controls.busy}
                        primary
                        onConfirm={() =>
                            controls.save({
                                operation: 'propose',
                                session: lesson.session,
                                date,
                                time,
                                reason: reason.trim() || undefined,
                            })
                        }
                    >
                        <p>
                            {data.title} · {data.timezone}
                        </p>
                        {proposed && (
                            <Comparison before={lesson} after={proposed} />
                        )}
                        {reason && <p dir="auto">{reason}</p>}
                    </Confirmation>
                </fieldset>
            )}
        </div>
    );
}
