import PreferenceDetails from '@/components/requests/preference-details';
import { FieldErrors } from '@/components/profiles/fields';
import {
    changeBasis,
    LessonPreference,
} from '@/components/requests/lesson-preference';
import { AvailabilitySummary } from '@/components/requests/availability';
import { useEffect, useId, useRef, useState } from 'react';
import { units } from '@/components/profiles/lessons';
import type { Unit } from '@/components/profiles/lessons';
import WritingHelp from '@/components/requests/writing-help';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import type { LabelKey } from '@/types/workspace';
import { Quote } from './terms';
import type { Desk, Proposal, Terms } from './types';
import type { Controls } from './use-desk';

export const inputClass =
    'mt-1 block w-full min-w-0 rounded-lg border border-input bg-background px-3 py-2 text-base font-normal text-foreground';
const grid =
    'grid grid-cols-[repeat(auto-fit,minmax(min(100%,12rem),1fr))] gap-3';

function defaults(desk: Desk, proposal?: Proposal): Terms {
    const source = desk.request;
    const prior = proposal?.current.terms;
    const advertised =
        proposal?.profile?.accommodation ?? desk.profile?.support ?? [];
    const additional =
        prior?.support.filter((code) => advertised.includes(code)) ?? [];
    const rate = String(
        desk.profile?.rate_santim || source.amount_santim,
    ).padStart(3, '0');
    const unit = prior?.unit ?? desk.profile?.unit ?? source.unit;
    const frequency =
        unit === 'session' ? 1 : (prior?.frequency ?? source.frequency);
    return {
        format: source.format,
        support: [...new Set([...source.support, ...additional])],
        per_person:
            source.learner_count > 1 &&
            (prior?.per_person ?? source.per_person),
        amount: prior?.amount ?? rate.slice(0, -2) + '.' + rate.slice(-2),
        unit,
        minutes: prior?.minutes ?? source.duration,
        frequency,
        sessions:
            unit === 'session' || unit === 'week'
                ? frequency
                : (prior?.sessions ?? source.sessions),
        schedule: prior?.schedule ?? '',
        approach: prior?.approach ?? '',
        message: prior?.message ?? '',
        clarification: prior?.clarification ?? '',
    };
}
export function OfferEditor({
    controls,
    proposal,
}: {
    controls: Controls;
    proposal?: Proposal;
}) {
    const { t } = useLanguage();
    const { desk, clear, submit, busy, fault } = controls;
    const [open, toggle] = useState(false);
    const [terms, set] = useState(() => defaults(desk, proposal));
    const [preview, review] = useState<number>();
    const heading = useRef<HTMLHeadingElement>(null);
    const id = useId();
    const button = desk.customer
        ? 'ofCounter'
        : proposal
          ? 'ofRevise'
          : 'ofPropose';
    const title = preview !== undefined ? 'sitePreview' : button;
    const payload = {
        operation: 'offer',
        proposal: proposal?.id ?? null,
        version: proposal?.version ?? 0,
        ...terms,
    };
    useEffect(() => {
        if (open) heading.current?.focus();
    }, [open, preview]);
    if (!open)
        return (
            <Button
                type="button"
                variant={proposal ? 'outline' : 'default'}
                data-test={
                    desk.customer ? 'counter' : proposal ? 'revise' : 'propose'
                }
                onClick={() => {
                    clear();
                    toggle(true);
                }}
                disabled={busy}
            >
                {t(button)}
            </Button>
        );

    function attrs(name: keyof Terms) {
        return {
            name,
            'aria-invalid': !!fault?.fields?.[name],
            'aria-describedby': fault?.fields?.[name] ? id + name : undefined,
            className: inputClass,
        };
    }
    function issue(name: keyof Terms) {
        const error = fault?.fields?.[name];
        return error ? (
            <span
                id={id + name}
                className="text-sm font-medium text-destructive-foreground"
            >
                {t(error)}
            </span>
        ) : null;
    }
    const textFields: [
        'message' | 'approach' | 'schedule' | 'clarification',
        LabelKey,
        number,
    ][] = [
        ['message', 'ofMessage', 500],
        ['approach', 'ofApproach', 300],
        ['schedule', 'ofSchedule', 180],
        ['clarification', 'ofClarify', 300],
    ];
    return (
        <section className="w-full min-w-0 space-y-3 rounded-xl border bg-card p-3 wrap-anywhere sm:p-4">
            <h3 tabIndex={-1} ref={heading} className="font-semibold">
                {t(title)}
            </h3>
            {preview !== undefined ? (
                <>
                    <Quote
                        terms={terms}
                        total={preview}
                        count={desk.request.learner_count}
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            disabled={busy}
                            variant="outline"
                            onClick={() => review(undefined)}
                        >
                            {t('rqBack')}
                        </Button>
                        <Button
                            type="button"
                            disabled={busy}
                            data-test="offer-send"
                            onClick={() => submit(payload)}
                        >
                            {t(desk.customer ? 'ofSendCounter' : 'workSend')}
                        </Button>
                    </div>
                </>
            ) : (
                <form
                    className="space-y-4 text-sm font-medium"
                    onSubmit={async (event) => {
                        event.preventDefault();
                        const response = await submit(payload, true);
                        if (response) review(response.total);
                    }}
                >
                    <fieldset disabled={busy} className="min-w-0 space-y-4">
                        <p>
                            {t('workType')} · {t(terms.format)}
                        </p>
                        {(
                            proposal?.profile?.accommodation ??
                            desk.profile?.support ??
                            []
                        ).length > 0 && (
                            <fieldset className="min-w-0">
                                <legend>{t('siteInclusion')}</legend>
                                <div className="flex flex-wrap gap-x-4">
                                    {(
                                        proposal?.profile?.accommodation ??
                                        desk.profile?.support ??
                                        []
                                    ).map((code) => (
                                        <label
                                            key={code}
                                            className="flex min-h-11 items-center gap-2"
                                        >
                                            <input
                                                type="checkbox"
                                                className="size-5"
                                                name="support"
                                                value={code}
                                                checked={terms.support.includes(
                                                    code,
                                                )}
                                                disabled={desk.request.support.includes(
                                                    code,
                                                )}
                                                onChange={(e) =>
                                                    set({
                                                        ...terms,
                                                        support: e.target
                                                            .checked
                                                            ? [
                                                                  ...terms.support,
                                                                  code,
                                                              ]
                                                            : terms.support.filter(
                                                                  (s) =>
                                                                      s !==
                                                                      code,
                                                              ),
                                                    })
                                                }
                                            />
                                            {t(code)}
                                        </label>
                                    ))}
                                </div>
                                {issue('support')}
                            </fieldset>
                        )}
                        <div className={grid}>
                            <label>
                                {t('ofAmount')}
                                <input
                                    {...attrs('amount')}
                                    inputMode="decimal"
                                    maxLength={16}
                                    value={terms.amount}
                                    onChange={(e) =>
                                        set({
                                            ...terms,
                                            amount: e.target.value,
                                        })
                                    }
                                />
                                {issue('amount')}
                            </label>
                            <label>
                                {t('prUnit')}
                                <select
                                    {...attrs('unit')}
                                    value={terms.unit}
                                    onChange={(e) =>
                                        set({
                                            ...terms,
                                            ...changeBasis(
                                                e.target.value as Unit,
                                                terms,
                                            ),
                                        })
                                    }
                                >
                                    {(Object.keys(units) as Unit[]).map((u) => (
                                        <option value={u} key={u}>
                                            {t(units[u])}
                                        </option>
                                    ))}
                                </select>
                                {issue('unit')}
                            </label>
                        </div>
                        <FieldErrors
                            value={Object.fromEntries(
                                Object.entries(fault?.fields ?? {}).map(
                                    ([name, key]) => [
                                        name === 'minutes' ? 'duration' : name,
                                        t(key),
                                    ],
                                ),
                            )}
                        >
                            <LessonPreference
                                prefix={id}
                                lesson={{
                                    unit: terms.unit,
                                    duration: terms.minutes,
                                    frequency: terms.frequency,
                                    sessions: terms.sessions,
                                }}
                                update={({ duration, frequency, sessions }) =>
                                    set({
                                        ...terms,
                                        minutes: duration,
                                        frequency,
                                        sessions,
                                    })
                                }
                            />
                        </FieldErrors>
                        {desk.request.learner_count > 1 && (
                            <label className="flex min-h-11 items-center gap-2">
                                <input
                                    type="checkbox"
                                    name="per_person"
                                    className="size-5"
                                    checked={terms.per_person}
                                    onChange={(e) =>
                                        set({
                                            ...terms,
                                            per_person: e.target.checked,
                                        })
                                    }
                                />
                                {t('rqPer')} ·{' '}
                                {t(terms.per_person ? 'workEach' : 'ofFlat')}
                            </label>
                        )}
                        <p className="font-normal text-muted-foreground">
                            {t(
                                terms.unit === 'week' ||
                                    terms.unit === 'session'
                                    ? 'ofCoverage'
                                    : 'ofBasis',
                            )}
                        </p>
                        <p>{t('rqPrivacy')}</p>
                        {textFields.map(([name, label, max]) => {
                            const field = (
                                <div key={name} className="space-y-2">
                                    {name === 'schedule' &&
                                        !desk.customer &&
                                        !desk.request.availability.flexible && (
                                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-muted p-3">
                                                <AvailabilitySummary
                                                    availability={
                                                        desk.request
                                                            .availability
                                                    }
                                                />
                                                {!terms.schedule && (
                                                    <Button
                                                        variant="outline"
                                                        type="button"
                                                        data-test="offer-times"
                                                        onClick={() =>
                                                            set({
                                                                ...terms,
                                                                schedule:
                                                                    t(
                                                                        'ofMatch',
                                                                    ),
                                                            })
                                                        }
                                                    >
                                                        {t('ofUseTimes')}
                                                    </Button>
                                                )}
                                            </div>
                                        )}
                                    <label>
                                        {t(label)}
                                        <textarea
                                            {...attrs(name)}
                                            rows={2}
                                            value={terms[name] ?? ''}
                                            maxLength={max}
                                            onChange={(e) =>
                                                set({
                                                    ...terms,
                                                    [name]: e.target.value,
                                                })
                                            }
                                        />
                                        {issue(name)}
                                    </label>
                                    {name === 'message' && !desk.customer && (
                                        <WritingHelp
                                            kind="proposal"
                                            value={terms.message}
                                            apply={(message) =>
                                                set((old) => ({
                                                    ...old,
                                                    message,
                                                }))
                                            }
                                        />
                                    )}
                                </div>
                            );
                            if (name !== 'clarification') return field;
                            return (
                                <PreferenceDetails
                                    key={name}
                                    initial={!!terms.clarification}
                                    invalid={!!fault?.fields?.clarification}
                                >
                                    <summary className="cursor-pointer py-2 font-semibold text-link">
                                        {t(label)}
                                    </summary>
                                    {field}
                                </PreferenceDetails>
                            );
                        })}
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={busy}
                                onClick={() => {
                                    clear();
                                    toggle(false);
                                }}
                            >
                                {t('cancel')}
                            </Button>
                            <Button
                                type="submit"
                                disabled={busy}
                                data-test="offer-preview"
                            >
                                {t('contentPreview')}
                            </Button>
                        </div>
                    </fieldset>
                </form>
            )}
        </section>
    );
}
