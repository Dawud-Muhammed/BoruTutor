import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useState } from 'react';
import Questions from '@/components/site/faq';
import TutorSearch from '@/components/site/search';
import { useSite } from '@/components/site/site';
import type { Site } from '@/components/site/site';
import TutorCard from '@/components/site/tutor-card';
import type { TutorSummary } from '@/components/site/tutor-card';
import { useLanguage } from '@/hooks/use-language';
import type { LabelKey } from '@/types/workspace';

type Props = {
    site: Site;
    subjects: LabelKey[];
    areas: LabelKey[];
    directory?: { tutors: TutorSummary[]; url?: string };
};

export default function Welcome({ site, subjects, areas, directory }: Props) {
    const { fields: f, locale } = site;
    const { auth } = usePage().props;
    const { href, preview } = useSite();
    const { t } = useLanguage();
    const [failed, setFailed] = useState(false);
    const cards = directory?.tutors;
    return (
        <div className="site-width">
            <Head title={preview ? t('sitePreview') : f.name} />
            <section className="site-hero" aria-labelledby="headline">
                <div className="hero-content">
                    <p className="site-eyebrow" lang={locale}>
                        {f.eyebrow}
                    </p>
                    <h1 id="headline" lang={locale}>
                        <span data-test="hero-headline">{f.headline}</span>{' '}
                        <span className="text-link">{f.emphasis}</span>
                    </h1>
                    <p className="site-description" lang={locale}>
                        {f.description}
                    </p>
                    <TutorSearch subjects={subjects} areas={areas} />
                </div>
                {!failed && (
                    <div className="student" aria-hidden="true">
                        <img
                            alt=""
                            src="/images/student-768.webp"
                            srcSet="/images/student-480.webp 480w, /images/student-768.webp 768w, /images/student-1374.webp 1374w"
                            sizes="(min-width: 1560px) 682px, (min-width: 800px) 44vw, 90vw"
                            fetchPriority="high"
                            width={1374}
                            height={1145}
                            onError={() => setFailed(true)}
                        />
                    </div>
                )}
            </section>
            <section className="featured" aria-labelledby="featured">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="featured">{t('siteFeatured')}</h2>
                    {cards?.length && directory?.url ? (
                        <Link href={directory.url} className="site-link">
                            {t('siteViewAll')} <ArrowRight aria-hidden />
                        </Link>
                    ) : null}
                </div>
                {cards?.length ? (
                    <div className="tutor-grid">
                        {cards.map((tutor) => (
                            <TutorCard key={tutor.portrait} tutor={tutor} />
                        ))}
                    </div>
                ) : (
                    <div className="mt-4 flex flex-wrap items-center justify-between gap-3 border-y py-5 text-lg">
                        <p data-test="empty-directory">{t('siteEmpty')}</p>
                        <Link className="site-link" href={href('how-it-works')}>
                            {t('siteHow')} <ArrowRight aria-hidden />
                        </Link>
                    </div>
                )}
            </section>
            <section className="site-services" aria-label={t('siteHow')}>
                {(
                    [
                        ['formatOnline', 'online'],
                        ['formatInPerson', 'inPerson'],
                        ['siteInclusion', 'inclusion'],
                    ] as const
                ).map(([title, key]) => (
                    <div key={key}>
                        <h2 id={key} tabIndex={-1}>
                            {t(title)}
                        </h2>
                        <p lang={locale}>{f[key]}</p>
                    </div>
                ))}
            </section>
            <section className="site-questions">
                <div>
                    <h2>{t('siteFaq')}</h2>
                    <Link className="site-link my-4" href={href('faq')}>
                        {t('siteMore')} <ArrowRight aria-hidden />
                    </Link>
                </div>
                <Questions site={site} brief />
            </section>
            <div className="flex flex-wrap items-center justify-center gap-5 pb-14">
                <Link
                    className="site-action rounded-xl bg-primary px-6 py-3 font-semibold text-primary-foreground"
                    href={auth.user ? '/dashboard' : '/register'}
                >
                    {t(auth.user ? 'account' : 'create')}
                </Link>
                <Link className="site-link" href={href('contact')}>
                    {t('siteContact')} <ArrowRight aria-hidden />
                </Link>
            </div>
        </div>
    );
}
