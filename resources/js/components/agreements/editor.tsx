import { Conditions, Missing, Participants } from './details';
import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { FieldErrors } from '@/components/profiles/fields';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import { preview } from '@/routes/agreements';
import { Comparison } from './comparison';
import { PatternFields } from './pattern-fields';
import { Overview } from './overview';
import { useAppearance } from '@/hooks/use-appearance';
import { initial, payload, period } from './plan';
import { PriceFields } from './price-fields';
import { Price, Schedule, card } from './summary';
import { Support } from './support';
import { post } from './transport';
import type { Fault } from './transport';
import type { Controls, Quote, Terms } from './types';

type Estimate = {
    plan?: Terms;
    quote?: Quote;
    available?: boolean;
    fault?: Fault;
    terms: Terms;
};
function useEstimate(
    publicId: string,
    revision: number,
    terms: Terms,
    free: boolean,
) {
    const scope = String(usePage().props.auth.user?.id);
    const [last, set] = useState<Estimate>();
    const [attempt, bump] = useState(0);
    useEffect(() => {
        const abort = new AbortController();
        const timer = setTimeout(async () => {
            const body = {
                operation: 'preview',
                revision,
                ...payload(terms, free),
            };
            const result = await post<{
                terms: Terms;
                quote?: Quote;
                available?: boolean;
            }>(preview.url(publicId), scope, body, abort.signal);
            if (!abort.signal.aborted)
                set({
                    terms,
                    plan: result.data?.terms,
                    quote: result.data?.quote,
                    available: result.data?.available,
                    fault: result.fault,
                });
        }, 350);
        return () => {
            clearTimeout(timer);
            abort.abort();
        };
    }, [publicId, scope, revision, terms, free, attempt]);
    return {
        estimate: last?.terms === terms ? last : undefined,
        retry: () => bump((n) => n + 1),
    };
}

type Props = { controls: Controls; cancel: () => void };
export function Editor({ controls, cancel }: Props) {
    const { desk, publicId, save, busy } = controls;
    const { t, format } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const [terms, set] = useState(() => initial(desk));
    const [reviewing, review] = useState(false);
    const heading = useRef<HTMLHeadingElement>(null);
    const { estimate, retry } = useEstimate(
        publicId,
        desk.revision,
        terms,
        desk.voluntary,
    );
    const { quote, fault, plan } = estimate ?? {};
    const shown = plan ?? terms;
    const errors = Object.fromEntries(
        Object.entries(fault?.fields ?? {}).map(([name, key]) => [
            name,
            t(key),
        ]),
    );
    const consent = desk.consent?.id ?? 0;
    const source = desk.source;
    const prior = desk.history[0];
    const count = source.learners.length;

    useEffect(() => {
        heading.current?.focus();
    }, [reviewing]);
    function patch(part: Partial<Terms>) {
        const next = { ...terms, ...part };
        if (
            part.unit &&
            part.unit !== terms.unit &&
            terms.pattern?.kind === 'repeat'
        ) {
            Object.assign(next, period(terms.start, part.unit, calendar));
            next.pattern = { ...terms.pattern, exclude: [] };
        }
        set(next);
    }
    function submit() {
        if (!quote || quote.missing.length) return;
        save({
            operation: 'submit',
            consent,
            ...payload(terms, desk.voluntary),
            active: desk.active,
            policy: quote.policy?.version ?? 0,
            conditions: quote.conditions?.version ?? 0,
            destination: quote.destination?.version ?? 0,
        });
    }
    if (
        fault &&
        ['expired', 'workUnavailable', 'agConflict'].includes(fault.error)
    ) {
        return (
            <div className={card} role="alert" data-test="agreement-failed">
                <p>{t(fault.error)}</p>
                <Button onClick={() => location.reload()}>{t('retry')}</Button>
            </div>
        );
    }
    const summary = quote && (
        <>
            {!reviewing && (
                <div className="mb-4 space-y-2 border-b pb-3">
                    <Overview terms={shown} />
                    <p className="text-sm text-muted-foreground">
                        {t(source.format)} · {t('rqZone')}
                    </p>
                    {!prior && shown.lessons.length !== source.sessions && (
                        <p className="text-sm font-medium">
                            {t('workSessions')} · {t('agSource')}{' '}
                            {format.number(source.sessions)} → {t('agAfter')}{' '}
                            {format.number(shown.lessons.length)}
                        </p>
                    )}
                </div>
            )}
            {estimate?.available === false && (
                <p
                    role="status"
                    className="rounded-lg border border-link p-3 font-medium"
                >
                    {t('agTimeUnavailable')}
                </p>
            )}
            <Price
                terms={shown}
                quote={quote}
                count={count}
                approver={source.approver}
            />
        </>
    );
    return (
        <div data-test="agreement-editor" className="space-y-4">
            <h2 className="workspace-heading" ref={heading} tabIndex={-1}>
                {t(reviewing ? 'contentPreview' : 'prDraft')}
            </h2>
            {!reviewing && (
                <a
                    href="#plan-actions"
                    className="action-link flex min-h-11 flex-wrap items-center justify-between gap-2 rounded-lg bg-secondary p-3 text-sm lg:hidden"
                >
                    <span>
                        {t('agSchedule')} ·{' '}
                        {plan ? format.number(plan.lessons.length) : '—'} ·{' '}
                        {quote ? format.etb(quote.total) : '—'}
                    </span>
                    <strong>{t('agReview')}</strong>
                </a>
            )}
            {reviewing && quote ? (
                <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)]">
                    <div className="min-w-0 space-y-4">
                        {prior && (
                            <Comparison
                                before={prior}
                                after={{
                                    ...source,
                                    quote,
                                    terms: shown,
                                    consent: desk.consent,
                                }}
                            />
                        )}
                        <Participants
                            desk={desk}
                            publicId={publicId}
                            parties={source}
                        />
                        <Schedule
                            terms={shown}
                            quote={quote}
                            zone={source.timezone}
                        />
                        <section className={card}>
                            <h2 className="workspace-heading">
                                {t('agSupport')}
                            </h2>
                            <Support consent={desk.consent} />
                        </section>
                        <Conditions commercial={quote} />
                    </div>
                    <div className={card + ' space-y-4'}>
                        {summary}
                        <p className="text-sm">{t('agRenew')}</p>
                        {desk.active > 0 && <p>{t('agReplacement')}</p>}
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={busy}
                                onClick={() => review(false)}
                            >
                                {t('rqBack')}
                            </Button>
                            <Button
                                type="button"
                                data-test="agreement-submit"
                                disabled={busy}
                                onClick={submit}
                            >
                                {t('agSend')}
                            </Button>
                        </div>
                    </div>
                </div>
            ) : (
                <FieldErrors.Provider value={errors}>
                    <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)]">
                        <fieldset className="min-w-0 space-y-4" disabled={busy}>
                            <PatternFields
                                desk={desk}
                                terms={terms}
                                patch={patch}
                                plan={plan}
                            />
                            <PriceFields
                                terms={terms}
                                patch={patch}
                                desk={desk}
                            />
                        </fieldset>
                        <section
                            className={card + ' space-y-4 lg:sticky lg:top-4'}
                        >
                            {!estimate && <p role="status">{t('loading')}</p>}
                            {plan && !quote && (
                                <div className="space-y-3" role="status">
                                    <Overview terms={plan} />
                                    <p className="font-semibold">
                                        {t('agChooseSplit')}
                                    </p>
                                </div>
                            )}
                            {fault && (
                                <div
                                    role="alert"
                                    data-test="agreement-error"
                                    className="space-y-2 text-sm text-destructive-foreground"
                                >
                                    <p className="font-semibold">
                                        {t(fault.error)}
                                    </p>
                                    {fault.fields ? (
                                        <ul>
                                            {Object.entries(errors).map(
                                                ([field, message]) => (
                                                    <li key={field}>
                                                        <a
                                                            className="underline"
                                                            href={
                                                                '#pr-' + field
                                                            }
                                                        >
                                                            {message}
                                                        </a>
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    ) : (
                                        <Button
                                            variant="outline"
                                            onClick={
                                                fault.error === 'offline'
                                                    ? retry
                                                    : () => location.reload()
                                            }
                                        >
                                            {t('retry')}
                                        </Button>
                                    )}
                                </div>
                            )}
                            <div aria-live="polite" aria-atomic="true">
                                {summary}
                            </div>
                            <Missing
                                commercial={quote ?? desk.commercial}
                                desk={desk}
                            />
                            <div
                                id="plan-actions"
                                tabIndex={-1}
                                className="flex flex-wrap gap-2"
                            >
                                <Button
                                    type="button"
                                    onClick={() => review(true)}
                                    disabled={
                                        busy ||
                                        !quote ||
                                        quote.missing.length > 0
                                    }
                                    data-test="agreement-preview"
                                >
                                    {t('agReview')}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    data-test="agreement-draft"
                                    disabled={busy || !quote}
                                    onClick={() =>
                                        save({
                                            operation: 'draft',
                                            consent,
                                            ...payload(terms, desk.voluntary),
                                        })
                                    }
                                >
                                    {t('rqSave')}
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    disabled={busy}
                                    onClick={cancel}
                                >
                                    {t('cancel')}
                                </Button>
                            </div>
                        </section>
                    </div>
                </FieldErrors.Provider>
            )}
        </div>
    );
}
