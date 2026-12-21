import { units, weekdays } from '@/components/profiles/lessons';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import { People } from './roster';
import { Price } from './schedule';
import { santim } from './terms';
import type { Option, Revision, Terms } from './terms';

export function Preview({
    data,
    option,
    direct,
}: {
    data: Terms;
    option?: Option;
    direct: boolean;
}) {
    const { t, format } = useLanguage();
    const pairs =
        data.subject && data.grade
            ? [{ subject: data.subject, grade: data.grade }]
            : (option?.pairs ?? []);
    const count = option?.count ?? 1;
    const group = data.kind === 'group';
    return (
        <>
            <article
                data-test="rq-preview"
                className="min-w-0 space-y-4 wrap-anywhere"
            >
                <div className="space-y-2">
                    <p className="text-sm font-semibold text-link">
                        {t(direct ? 'rqPrivate' : 'rqVisible')}
                    </p>
                    <h3 className="text-xl font-bold">
                        <bdi>{data.title}</bdi>
                    </h3>
                    <p className="text-sm">
                        {t('workPosted')} ·{' '}
                        {t(
                            data.kind === 'self' || group
                                ? 'student'
                                : 'guardian',
                        )}{' '}
                        ·{' '}
                        {t(
                            group
                                ? 'workGroup'
                                : data.kind === 'family'
                                  ? 'workFamily'
                                  : 'workSingle',
                        )}{' '}
                        · {t('workLearners')} {format.number(count)}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {[
                            ...new Set(
                                pairs.map(
                                    (p) => t(p.subject) + ' · ' + t(p.grade),
                                ),
                            ),
                        ].map((pair) => (
                            <span
                                key={pair}
                                className="rounded-md bg-muted px-3 py-1 text-sm font-semibold"
                            >
                                {pair}
                            </span>
                        ))}
                    </div>
                </div>
                <p className="whitespace-pre-line">
                    <bdi>{data.brief}</bdi>
                </p>
                <div>
                    <h4 className="font-semibold">{t('rqObjective')}</h4>
                    <p className="whitespace-pre-line">
                        <bdi>{data.objective}</bdi>
                    </p>
                </div>
                <div className="space-y-1 text-sm">
                    <p>
                        {t(data.language)} · {t(data.method)} · {t(data.format)}{' '}
                        · {t(data.area ?? 'areaNationwide')}
                    </p>
                    {!!data.support.length && (
                        <p>
                            {t('findSupport')} ·{' '}
                            {data.support.map((code) => t(code)).join(' · ')}
                        </p>
                    )}
                </div>
                <div className="space-y-1 text-sm">
                    <h4 className="font-semibold">{t('workSchedule')}</h4>
                    <p>
                        {t('workStart')} ·{' '}
                        {format.date(data.start_date, data.calendar, t)} (
                        {t(data.calendar)})
                    </p>
                    <p>
                        {data.days
                            .map((day) => t(weekdays[day - 1]))
                            .join(' · ')}{' '}
                        · {data.start}–{data.end}
                    </p>
                    <p>
                        {t('workSessions')} {format.number(data.sessions)} ×{' '}
                        {t('workMinutes', { count: data.duration })} ·{' '}
                        {t('workFrequency')} {format.number(data.frequency)}
                    </p>
                </div>
                <Price data={data} count={count} />
            </article>
            <People data={data} option={option} />
        </>
    );
}

export function PastTerms({ rows }: { rows: Revision[] }) {
    const { t, format } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    if (!rows.length) return null;
    return (
        <details className="min-w-0 rounded-xl border bg-card p-4 text-sm wrap-anywhere">
            <summary className="cursor-pointer font-semibold text-link">
                {t('prHistory')} · {format.number(rows.length)}
            </summary>
            <ol className="mt-3 divide-y">
                {rows.map((r) => (
                    <li key={r.revision} className="space-y-1 py-3">
                        <p className="font-semibold">
                            {t('rqRevision')} {format.number(r.revision)} ·{' '}
                            <bdi>{r.title}</bdi>
                        </p>
                        <p>
                            {t(r.format)} ·{' '}
                            {format.date(r.startDate, calendar, t)} ·{' '}
                            {format.number(r.sessions)} ×{' '}
                            {t('workMinutes', { count: r.duration })} ·{' '}
                            {t('workFrequency')} {format.number(r.frequency)}
                        </p>
                        {r.amount && (
                            <p>
                                {format.etb(santim(r.amount))} ·{' '}
                                {t(units[r.unit])}
                            </p>
                        )}
                    </li>
                ))}
            </ol>
        </details>
    );
}
