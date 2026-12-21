import { ArrowRight } from 'lucide-react';
import { units } from '@/components/profiles/lessons';
import { roundingLabels } from '@/components/workspace/commission-breakdown';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import type { LabelKey } from '@/types/workspace';
import { card } from './summary';
import { arrangements } from './types';
import type { Revision, Snapshot } from './types';

export function Comparison({
    before,
    after,
}: {
    before: Revision;
    after: Snapshot;
}) {
    const { t, format } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const money = (value: number | null) =>
        value !== null ? format.etb(value) : '—';
    const date = (value: string) => format.date(value, calendar, t);
    const rows: { label: string; before: string; after: string }[] = [];
    function add(label: string, get: (s: Snapshot) => string) {
        const a = get(before);
        const b = get(after);
        if (a !== b) rows.push({ label, before: a, after: b });
    }
    function compare(label: LabelKey, get: (s: Snapshot) => string) {
        add(t(label), get);
    }
    compare('feePayer', (s) => money(s.quote.total));
    compare('feePlatform', (s) => money(s.quote.commission));
    compare('feeTutor', (s) => money(s.quote.net));
    compare(
        'ofAmount',
        (s) =>
            money(s.quote.rate) +
            ' · ' +
            t(units[s.terms.unit]) +
            ' · ' +
            t(s.terms.per_person ? 'workEach' : 'ofFlat'),
    );
    compare('feePolicy', (s) => {
        const policy = s.quote.policy;
        return policy
            ? [
                  policy.version,
                  format.percent(policy.rateBps / 10000),
                  t(roundingLabels[policy.rounding]),
              ].join(' · ')
            : '—';
    });
    compare('agGrouping', (s) =>
        t(s.terms.grouping === 'together' ? 'agTogether' : 'agSeparate'),
    );
    compare('workFrequency', (s) => format.number(s.terms.frequency));
    compare(
        'agSchedule',
        (s) => date(s.terms.start) + ' – ' + date(s.terms.end),
    );
    const lessons = Math.max(
        before.terms.lessons.length,
        after.terms.lessons.length,
    );
    for (let i = 0; i < lessons; i++)
        add(t('agLesson', { number: String(i + 1) }), (s) => {
            const l = s.terms.lessons[i];
            return l
                ? [
                      date(l.date),
                      l.time,
                      t('workMinutes', { count: l.minutes }),
                      money(s.quote.allocations[i]),
                  ].join(' · ')
                : '—';
        });
    compare('familyPayer', (s) => s.payer);
    compare('agApprover', (s) => s.approver);
    compare('comPayout', (s) =>
        s.quote.destination
            ? s.quote.destination.masked +
              ' · ' +
              t('ofVersion') +
              ' ' +
              s.quote.destination.version
            : '—',
    );
    compare(
        'agSupport',
        (s) =>
            s.consent?.arrangements
                ?.map((value) => t(arrangements[value]))
                .join(' · ') ??
            t(s.consent ? 'observationWithdrawn' : 'agNone'),
    );
    compare('comConditions', (s) =>
        s.quote.conditions
            ? t('ofVersion') +
              ' ' +
              s.quote.conditions.version +
              ' · ' +
              s.quote.conditions.terms
            : '—',
    );
    const delta = after.quote.total - before.quote.total;
    return (
        <section
            data-test="agreement-changes"
            className={card + ' border-link'}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="workspace-heading">
                    {t('ofChanges')} · {t('rqRevision')}{' '}
                    {format.number(before.revision)}{' '}
                    <ArrowRight className="inline size-4" aria-hidden />{' '}
                    {'revision' in after
                        ? String(after.revision)
                        : t('contentPreview')}
                </h2>
                {delta !== 0 && (
                    <p
                        className="font-bold text-destructive-foreground"
                        data-santim={delta}
                    >
                        {t('agDifference')} {delta > 0 ? '+' : ''}
                        {money(delta)}
                    </p>
                )}
            </div>
            <dl className="mt-2 divide-y">
                {rows.map((row) => (
                    <div
                        key={row.label}
                        className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,10rem),1fr))] items-start gap-2 py-2"
                    >
                        <dt className="font-medium">{row.label}</dt>
                        <dd>
                            <span className="block text-sm text-muted-foreground">
                                {t('agBefore')}
                            </span>
                            {row.before}
                        </dd>
                        <dd>
                            <span className="block text-sm text-muted-foreground">
                                {t('agAfter')}
                            </span>
                            <strong className="text-link">{row.after}</strong>
                        </dd>
                    </div>
                ))}
            </dl>
            <p className="mt-2 text-sm text-muted-foreground">{t('agRenew')}</p>
        </section>
    );
}
