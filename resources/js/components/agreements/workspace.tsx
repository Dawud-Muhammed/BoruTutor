import { Conditions, Missing, Participants } from './details';
import { PencilLine } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import { Timestamp } from '@/components/shared/timestamp';
import { Button } from '@/components/ui/button';
import { Status } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { Acceptance } from './acceptance';
import { Comparison } from './comparison';
import { Editor } from './editor';
import { card, Price, Schedule } from './summary';
import { Sharing, Support } from './support';
import { states } from './types';
import type { Controls, Desk, Revision } from './types';

function Alerts({ desk, version }: { desk: Desk; version: Revision }) {
    const { t } = useLanguage();
    const destination =
        version.quote.destination?.version !==
        desk.commercial.destination?.version;
    const consent = version.consent?.id !== desk.consent?.id;
    const changed =
        version.status === 'awaiting' &&
        (version.quote.conditions?.version !==
            desk.commercial.conditions?.version ||
            version.quote.policy?.version !== desk.commercial.policy?.version);
    return (
        <div
            role="status"
            data-test="agreement-blocked"
            className="space-y-2 rounded-lg border p-3 font-medium text-destructive-foreground"
        >
            {destination && <p>{t('comReview')}</p>}
            {consent && <p>{t('agConsentChanged')}</p>}
            {changed && <p>{t('agTermsChanged')}</p>}
            {!changed && !destination && !consent && <p>{t('agRevisit')}</p>}
            <Missing desk={desk} commercial={desk.commercial} />
        </div>
    );
}

export function Workspace({ controls }: { controls: Controls }) {
    const { desk, publicId, busy } = controls;
    const { t, format } = useLanguage();
    const [editing, edit] = useState(false);
    const [position, select] = useState(0);
    const ref = useRef<HTMLDivElement>(null);
    const { history, source } = desk;
    const version = history[position];
    const prior = history[position + 1];
    const current = position === 0;
    const restoreFocus = useRef(false);
    useLayoutEffect(() => {
        if (restoreFocus.current) ref.current?.focus();
        restoreFocus.current = false;
    }, [position, editing]);

    function view(index: number) {
        if (index === position && !editing) return ref.current?.focus();
        restoreFocus.current = true;
        select(index);
        edit(false);
    }
    if (editing) return <Editor controls={controls} cancel={() => view(0)} />;
    const state = version
        ? states[version.status]
        : desk.draft
          ? 'prDraft'
          : 'agPrepare';
    const action = desk.draft
        ? 'agResume'
        : !version
          ? 'agPrepare'
          : version.status === 'accepted'
            ? 'agReplace'
            : 'agPropose';
    const editor = (
        <Button
            variant={version ? 'outline' : 'default'}
            data-test="agreement-edit"
            className="w-full"
            disabled={busy}
            onClick={() => edit(true)}
        >
            <PencilLine aria-hidden /> {t(action)}
        </Button>
    );
    return (
        <div
            className="space-y-4"
            data-test="agreement"
            data-revision={version?.revision ?? 0}
            data-status={version?.status ?? 'prepare'}
        >
            <div
                className="flex flex-wrap items-center gap-x-4 gap-y-2"
                ref={ref}
                tabIndex={-1}
            >
                <span className="rounded-md bg-secondary px-3 py-1 font-semibold text-link">
                    {t(state)}
                </span>
                <span className="text-sm font-medium">
                    #{publicId.slice(0, 8)}
                    {version && (
                        <>
                            {' '}
                            · {t('rqRevision')}{' '}
                            {format.number(version.revision)} ·{' '}
                            <bdi>{version[version.author]}</bdi> ·{' '}
                            <Timestamp value={version.created} />
                        </>
                    )}
                </span>
                <a
                    className="action-link inline-flex min-h-11 flex-wrap items-center gap-x-2 text-sm lg:hidden"
                    href="#agreement-decision"
                >
                    {version ? (
                        <>
                            {t('feePayer')} · {format.etb(version.quote.total)}{' '}
                            · {t('agAcceptance')}
                        </>
                    ) : (
                        t(action)
                    )}
                </a>
                {!current && (
                    <Button size="sm" onClick={() => view(0)}>
                        {t('agCurrent')}
                    </Button>
                )}
            </div>
            {desk.active > 0 && desk.active !== desk.revision && (
                <p className="rounded-lg border p-3">
                    {t('agReplacement')}{' '}
                    <button
                        className="action-link"
                        onClick={() =>
                            view(
                                history.findIndex(
                                    (h) => h.revision === desk.active,
                                ),
                            )
                        }
                    >
                        {t('agAccepted')} · {t('rqRevision')}{' '}
                        {format.number(desk.active)}
                    </button>
                </p>
            )}
            {version?.review &&
                (current || version.revision === desk.active) && (
                    <Alerts desk={desk} version={version} />
                )}
            <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)]">
                <div className="min-w-0 space-y-4">
                    {prior && <Comparison before={prior} after={version} />}
                    <Participants
                        desk={desk}
                        publicId={publicId}
                        parties={version ?? source}
                    />
                    {version && (
                        <Schedule
                            terms={version.terms}
                            quote={version.quote}
                            zone={source.timezone}
                        />
                    )}
                    {current ? (
                        <Sharing controls={controls} />
                    ) : (
                        <section className={card}>
                            <h2 className="workspace-heading">
                                {t('agSupport')}
                            </h2>
                            <Support consent={version.consent} />
                        </section>
                    )}
                    <Conditions
                        commercial={version?.quote ?? desk.commercial}
                    />
                </div>
                <div className="min-w-0 space-y-4">
                    <div
                        id="agreement-decision"
                        tabIndex={-1}
                        className={card + ' space-y-4'}
                    >
                        {version ? (
                            <>
                                <Price
                                    terms={version.terms}
                                    quote={version.quote}
                                    count={source.learners.length}
                                    approver={version.approver}
                                />
                                <Acceptance
                                    controls={controls}
                                    version={version}
                                    current={current}
                                />
                            </>
                        ) : (
                            <>
                                <h2 className="workspace-heading">
                                    {t('ofChosen')} · <bdi>{source.tutor}</bdi>
                                </h2>
                                <p>{t('ofPending')}</p>
                                <Missing
                                    commercial={desk.commercial}
                                    desk={desk}
                                />
                            </>
                        )}
                        {current && editor}
                    </div>
                    {history.length > 0 && (
                        <section
                            className={card + ' space-y-2'}
                            data-test="agreement-history"
                        >
                            <h2 className="workspace-heading">
                                {t('agHistory')}
                            </h2>
                            <ol className="divide-y">
                                {history.map((item, i) => (
                                    <li key={item.revision}>
                                        <button
                                            type="button"
                                            className="grid w-full gap-1 py-3 text-start aria-current:bg-muted"
                                            data-test={
                                                'history-' + item.revision
                                            }
                                            aria-current={
                                                position === i
                                                    ? true
                                                    : undefined
                                            }
                                            onClick={() => view(i)}
                                        >
                                            <span className="font-semibold text-link">
                                                {t('rqRevision')}{' '}
                                                {format.number(item.revision)} ·{' '}
                                                {format.etb(item.quote.total)}
                                            </span>
                                            <span>
                                                <Status
                                                    value={states[item.status]}
                                                />
                                            </span>
                                            <span className="text-sm text-muted-foreground">
                                                <bdi>{item[item.author]}</bdi> ·{' '}
                                                <Timestamp
                                                    value={item.created}
                                                />
                                            </span>
                                        </button>
                                    </li>
                                ))}
                            </ol>
                        </section>
                    )}
                </div>
            </div>
        </div>
    );
}
