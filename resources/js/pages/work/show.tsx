import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { weekdays } from '@/components/profiles/lessons';
import Translation from '@/components/profiles/translation';
import {
    arrangements,
    Byline,
    Budget,
    Proposals,
    NextStep,
} from '@/components/work/card';
import { useReturnUrl } from '@/components/work/work-link';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import type { WorkDetail } from '@/types/work';

export default function Details({
    item,
    canApply,
}: {
    item: WorkDetail;
    canApply: boolean;
}) {
    const { t, format } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const back = useReturnUrl(item.publicId);
    const details = [
        [
            t('workLearners'),
            t(arrangements[item.kind]) + ' · ' + format.number(item.count),
        ],
        [
            t('workType'),
            [t(item.format), ...(item.area ? [t(item.area)] : [])].join(' · '),
        ],
        [t('workLanguage'), t(item.language)],
        [t('prMethods'), t(item.method)],
        [
            t('workStart'),
            format.date(item.date, calendar, t) + ' (' + t(calendar) + ')',
        ],
        [
            t('workSchedule'),
            item.days.map((day) => t(weekdays[day - 1])).join(', ') +
                ' · ' +
                item.start +
                '–' +
                item.end,
        ],
        [t('workFrequency'), format.number(item.frequency)],
        [
            t('workSessions'),
            format.number(item.sessions) +
                ' × ' +
                t('workMinutes', { count: item.duration }),
        ],
    ];
    if (item.objective !== item.brief)
        details.unshift([t('rqObjective'), item.objective]);
    if (item.support.length)
        details.push([
            t('findSupport'),
            item.support.map((key) => t(key)).join(', '),
        ]);
    return (
        <div
            className="site-width find-page work-detail-page"
            data-test="work-show"
        >
            <Head title={item.title} />
            <Link className="site-link" href={back} data-test="work-back">
                <ArrowLeft aria-hidden />
                {t('workBack')}
            </Link>
            <article className="work-detail mt-4 rounded-2xl border bg-card p-[min(4vw,2rem)]">
                <Byline item={item} />
                <h1 dir="auto">{item.title}</h1>
                <ul className="my-4 flex flex-wrap gap-2">
                    {item.pairs.map(({ subject, grade }) => (
                        <li
                            key={subject + grade}
                            className="rounded-lg bg-secondary px-3 py-1 font-semibold"
                        >
                            {t(subject)} · {t(grade)}
                        </li>
                    ))}
                </ul>
                <p className="mb-6 max-w-prose text-xl leading-relaxed">
                    <Translation
                        profile={item.publicId}
                        revision={item.version}
                        field="brief"
                        text={item.brief}
                    />
                </p>
                <dl className="work-facts text-lg">
                    {details.map(([label, value]) => (
                        <div key={label}>
                            <dt className="font-medium text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="font-semibold">{value}</dd>
                        </div>
                    ))}
                </dl>
                <footer className="mt-6 flex flex-wrap items-center justify-between gap-4 border-t pt-4 text-lg">
                    <div>
                        <h2 className="font-semibold">{t('workBudget')}</h2>
                        <Budget item={item} />
                        <div className="work-applications">
                            <Proposals item={item} />
                        </div>
                    </div>
                    <NextStep item={item} canApply={canApply} detail />
                </footer>
            </article>
        </div>
    );
}
