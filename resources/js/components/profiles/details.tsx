import { BookOpen, CalendarDays, GraduationCap, MapPin } from 'lucide-react';
import { Timestamp } from '@/components/shared/timestamp';
import { useLanguage } from '@/hooks/use-language';
import type { PublicTutor, Snapshot, Teaching } from '@/types/profiles';
import type { LabelKey } from '@/types/workspace';
import { gradesBySubject, units, weekdays } from './lessons';

export function Rate({ data }: { data: Teaching }) {
    const { t, format } = useLanguage();
    if (!data.unit || !data.rate) return null;
    // The server serializes exact, two-decimal ETB. Keep the integer santim intact.
    return (
        <bdi className="font-bold tabular-nums">
            {format.etb(Number(data.rate.replace('.', '')))} ·{' '}
            {t(units[data.unit])}
        </bdi>
    );
}

function Tags({ values }: { values: LabelKey[] }) {
    const { t } = useLanguage();
    return (
        <ul className="flex flex-wrap gap-2">
            {values.map((code) => (
                <li
                    key={code}
                    className="rounded-md bg-secondary px-3 py-1.5 text-sm font-medium text-link"
                >
                    {t(code)}
                </li>
            ))}
        </ul>
    );
}

export function Areas({ data }: { data: Teaching }) {
    const { t } = useLanguage();
    return (
        <div className="flex items-start gap-2 text-muted-foreground">
            <MapPin className="mt-0.5 size-5 shrink-0" aria-hidden />
            {data.area.map((code) => t(code)).join(' · ')}
        </div>
    );
}

export type Opening = {
    date: string;
    start: string;
    end: string;
    finish: string;
    format: LabelKey;
};
export function TutorDetails({
    data,
    openings,
}: {
    data: PublicTutor | Snapshot;
    openings?: Opening[];
}) {
    const { t } = useLanguage();
    return (
        <div className="grid min-w-0 items-start gap-6 lg:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)]">
            <div className="min-w-0 space-y-6">
                <section className="space-y-4 border-t pt-6">
                    <h2 className="workspace-heading flex items-center gap-2">
                        <GraduationCap
                            aria-hidden
                            className="shrink-0 text-link"
                        />
                        {t('qualifications')}
                    </h2>
                    <ul className="space-y-4">
                        {data.qualifications.map((item, i) => (
                            <li
                                key={i}
                                className="space-y-1 border-s-2 border-link ps-4"
                            >
                                <strong dir="auto">{item.title}</strong>
                                <p>
                                    <bdi>{item.institution}</bdi>
                                    {item.field && (
                                        <>
                                            {' '}
                                            · <bdi>{item.field}</bdi>
                                        </>
                                    )}
                                </p>
                                {item.completed_on && (
                                    <p className="text-sm text-muted-foreground">
                                        <Timestamp
                                            value={item.completed_on}
                                            dateOnly
                                        />
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
                {!!data.experience.length && (
                    <section className="space-y-4 border-t pt-6">
                        <h2 className="workspace-heading">
                            {t('prExperience')}
                        </h2>
                        {data.experience.map((item, i) => (
                            <div key={i} className="space-y-2">
                                <h3 className="font-semibold" dir="auto">
                                    {item.title}
                                </h3>
                                {item.starts_on && (
                                    <p className="text-sm text-muted-foreground">
                                        <Timestamp
                                            value={item.starts_on}
                                            dateOnly
                                        />
                                        {item.ends_on && (
                                            <>
                                                {' '}
                                                –{' '}
                                                <Timestamp
                                                    value={item.ends_on}
                                                    dateOnly
                                                />
                                            </>
                                        )}
                                    </p>
                                )}
                                {item.description && (
                                    <p
                                        className="whitespace-pre-wrap"
                                        dir="auto"
                                    >
                                        {item.description}
                                    </p>
                                )}
                            </div>
                        ))}
                    </section>
                )}
                <section className="space-y-4 border-t pt-6">
                    <h2 className="workspace-heading flex items-center gap-2">
                        <BookOpen aria-hidden className="shrink-0 text-link" />
                        {t('prSubjects')}
                    </h2>
                    <dl className="divide-y">
                        {Array.from(
                            gradesBySubject(data.pairs),
                            ([subject, values]) => (
                                <div
                                    key={subject}
                                    className="flex flex-wrap items-center gap-3 py-3"
                                >
                                    <dt className="min-w-0 flex-1 basis-36 font-semibold">
                                        {t(subject)}
                                    </dt>
                                    <dd className="min-w-0 flex-2 basis-48">
                                        <Tags values={values} />
                                    </dd>
                                </div>
                            ),
                        )}
                    </dl>
                </section>
            </div>
            <div className="min-w-0 space-y-5">
                <section className="space-y-4 rounded-xl border bg-card p-4 sm:p-6">
                    <h2 className="workspace-heading">{t('prFormats')}</h2>
                    <Tags values={data.format} />
                    {(
                        [
                            ['prLanguages', data.teaching_language],
                            ['prMethods', data.method],
                            ['siteInclusion', data.accommodation],
                        ] as const
                    ).map(
                        ([key, values]) =>
                            values.length > 0 && (
                                <div key={key} className="space-y-2">
                                    <h3 className="font-semibold">{t(key)}</h3>
                                    <Tags values={values} />
                                </div>
                            ),
                    )}
                </section>
                <section className="space-y-3 rounded-xl border bg-card p-4 sm:p-6">
                    <h2 className="workspace-heading flex items-center gap-2">
                        <CalendarDays
                            aria-hidden
                            className="shrink-0 text-link"
                        />
                        {t('prAvailability')}
                    </h2>
                    {!!openings?.length && (
                        <div className="space-y-2 rounded-lg bg-secondary p-3 text-sm">
                            <h3 className="font-semibold">
                                {t('findOpenings')}
                            </h3>
                            <p>Africa/Addis_Ababa</p>
                            <ul className="space-y-2">
                                {openings.map((opening) => (
                                    <li key={opening.date + opening.start}>
                                        <strong>
                                            <Timestamp
                                                value={opening.date}
                                                dateOnly
                                            />
                                        </strong>
                                        <div>
                                            {opening.start} –{' '}
                                            {opening.finish !==
                                                opening.date && (
                                                <Timestamp
                                                    value={opening.finish}
                                                    dateOnly
                                                />
                                            )}{' '}
                                            {opening.end} · {t(opening.format)}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                    <p className="text-sm text-muted-foreground">
                        {data.timezone} · {t('prGeneral')}
                    </p>
                    <ul className="divide-y text-sm">
                        {data.availability.map((slot, i) => (
                            <li
                                key={i}
                                className="flex flex-wrap justify-between gap-x-3 gap-y-1 py-3"
                            >
                                <strong>{t(weekdays[slot.day - 1])}</strong>
                                <bdi className="tabular-nums">
                                    {slot.start} – {slot.end}
                                </bdi>
                                <span className="w-full text-muted-foreground">
                                    {t(slot.format)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </div>
    );
}
