import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FieldErrors, Section } from '@/components/profiles/fields';
import {
    EditorActions,
    RequestErrors,
} from '@/components/requests/editor-controls';
import { EndRequest, RequestStatus } from '@/components/requests/management';
import { Needs } from '@/components/requests/needs';
import { PastTerms, Preview } from '@/components/requests/review';
import { Roster } from '@/components/requests/roster';
import Schedule from '@/components/requests/schedule';
import {
    check,
    initial,
    relatedStep,
    stages,
} from '@/components/requests/terms';
import type { EditorProps, Issues, Terms } from '@/components/requests/terms';
import { useRequest } from '@/components/requests/use-request';
import { Button } from '@/components/ui/button';
import { Frame } from '@/components/workspace/presentation';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import type { CalendarDate } from '@/lib/calendar';
import { index as offers } from '@/routes/offers';
import { index } from '@/routes/requests';

function focus(id: string) {
    requestAnimationFrame(() => document.getElementById(id)?.focus());
}

export default function RequestEditor(props: EditorProps) {
    const { maxMinutes } = usePage().props.lessonLimits;
    const { options, choices, places, target, record, history } = props;
    const { t, format } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const [data, set] = useState(() => initial(props, calendar));
    const [invalidDate, setInvalidDate] = useState<CalendarDate | null>(null);
    const [step, go] = useState(0);
    const [editing, edit] = useState(
        !record || (record.status === 'draft' && record.canEdit),
    );
    const [confirmed, confirm] = useState(false);
    const [issues, setIssues] = useState<Issues>({});
    const direct = !!target || !!record?.private;
    const open = record?.status === 'open';
    const draft = record?.status === 'draft';
    const option = options.find(
        (o) => o.kind === data.kind && o.id === data.source,
    );
    const count = option?.count ?? 1;
    const errors = Object.entries(issues);
    const reviewing = step === stages.length - 1;
    const { busy, submit, locked } = useRequest(record, report);

    function report(next: Issues) {
        const destination = relatedStep(Object.keys(next)[0]);
        setIssues(next);
        if (destination !== null) go(destination);
        focus('rq-errors');
    }
    function patch(next: Partial<Terms>) {
        set((previous) => ({ ...previous, ...next }));
        setIssues({});
        confirm(false);
    }
    function change(next: number) {
        go(next);
        setIssues({});
        confirm(false);
        focus('rq-panel');
    }
    function cancel() {
        set(initial(props, calendar));
        setInvalidDate(null);
        edit(false);
        change(0);
    }
    function advance(save = false) {
        const problems = check(
            data,
            count,
            save ? stages.length - 1 : step,
            maxMinutes,
            save,
        );
        if (Object.keys(problems).length) return report(problems);
        if (save || reviewing) {
            if (save || confirmed) void submit(data, save ? 'draft' : 'open');
        } else change(step + 1);
    }

    return (
        <Frame
            title={t(
                record
                    ? editing
                        ? 'rqEdit'
                        : 'workMine'
                    : direct
                      ? 'rqDirect'
                      : 'rqCreate',
            )}
            parent={{ name: t('rqTitle'), url: index.url() }}
            tools={
                record &&
                !draft &&
                !editing &&
                record.status !== 'withdrawn' ? (
                    <Button asChild>
                        <Link
                            data-test="rq-offers"
                            href={offers.url(record.id)}
                        >
                            {t('rqOffers')}
                        </Link>
                    </Button>
                ) : undefined
            }
        >
            <div className="mx-auto grid w-full max-w-4xl min-w-0 gap-5">
                <RequestStatus record={record} target={target} />
                {editing && (
                    <div className="space-y-2" role="status" aria-atomic="true">
                        <p className="text-sm font-semibold">
                            {t('rqStep', { step: format.number(step + 1) })} ·{' '}
                            {t(stages[step])}
                        </p>
                        <div aria-hidden className="flex gap-2">
                            {stages.map((stage, i) => (
                                <span
                                    key={stage}
                                    className={
                                        'h-1.5 flex-1 rounded-full ' +
                                        (i <= step ? 'bg-primary' : 'bg-border')
                                    }
                                />
                            ))}
                        </div>
                    </div>
                )}
                <RequestErrors issues={issues} go={go} />
                <Section
                    id="rq-panel"
                    title={t(editing ? stages[step] : 'rqReview')}
                >
                    <FieldErrors
                        value={Object.fromEntries(
                            errors.map(([key, message]) => [key, t(message)]),
                        )}
                    >
                        <fieldset
                            disabled={busy}
                            className="min-w-0 space-y-5"
                            aria-labelledby="rq-panel"
                            aria-busy={busy}
                        >
                            {editing && step === 0 && (
                                <Roster
                                    {...{
                                        data,
                                        patch,
                                        options,
                                        choices,
                                        places,
                                        locked,
                                        option,
                                    }}
                                />
                            )}
                            {editing && step === 1 && (
                                <Needs {...{ data, patch, places, choices }} />
                            )}
                            {editing && step === 2 && (
                                <Schedule
                                    {...{
                                        data,
                                        patch,
                                        count,
                                        invalidDate,
                                        setInvalidDate,
                                    }}
                                />
                            )}
                            {(!editing || reviewing) && (
                                <Preview {...{ data, option, direct }} />
                            )}
                            {editing ? (
                                <EditorActions
                                    {...{
                                        step,
                                        open,
                                        direct,
                                        confirmed,
                                        confirm,
                                        cancel,
                                        advance,
                                    }}
                                    back={() => change(step - 1)}
                                />
                            ) : (
                                record?.canEdit && (
                                    <Button
                                        type="button"
                                        data-test="rq-edit"
                                        onClick={() => {
                                            edit(true);
                                            change(0);
                                        }}
                                    >
                                        {t('rqEdit')}
                                    </Button>
                                )
                            )}
                        </fieldset>
                    </FieldErrors>
                    {busy && <p role="status">{t('loading')}</p>}
                </Section>
                {(draft || (open && !editing)) && (
                    <EndRequest
                        open={open}
                        busy={busy}
                        onConfirm={(status) => void submit(data, status)}
                    />
                )}
                <PastTerms rows={history} />
            </div>
        </Frame>
    );
}
