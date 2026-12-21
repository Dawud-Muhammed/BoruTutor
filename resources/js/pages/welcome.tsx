import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import HeroImage from '@/components/site/hero-image';
import Questions from '@/components/site/faq';
import TutorSearch from '@/components/site/search';
import { useSite } from '@/components/site/site';
import type { Site } from '@/components/site/site';
import TutorCard from '@/components/discovery/tutor-card';
import Card from '@/components/work/card';
import type { RequestCard } from '@/types/work';
import type { TutorSummary } from '@/types/discovery';
import { useLanguage } from '@/hooks/use-language';
import { create as createRequest } from '@/routes/requests';
import type { LabelKey } from '@/types/workspace';

type Props = {
    site: Site;
    subjects: LabelKey[];
    areas: LabelKey[];
    featured: TutorSummary[];
    work: RequestCard[];
};

export default function Welcome({
    site,
    subjects,
    areas,
    featured,
    work,
}: Props) {
    const { fields: f, locale } = site;
    const { auth, workspace } = usePage().props;
    const { href, preview } = useSite();
    const { t } = useLanguage();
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
                <HeroImage alt={f.heroAlt} />
            </section>
            <section className="featured" aria-labelledby="featured">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="featured">{t('siteFeatured')}</h2>
                    <Link href={href('tutors')} className="site-link">
                        {t('siteViewAll')} <ArrowRight aria-hidden />
                    </Link>
                </div>
                {featured.length ? (
                    <div className="tutor-grid">
                        {featured.map((tutor) => (
                            <TutorCard key={tutor.publicId} tutor={tutor} />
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
            <section
                className="featured"
                data-test="work-preview"
                aria-labelledby="work-preview"
            >
                <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h2 id="work-preview">{t('workRecent')}</h2>
                    <div className="flex flex-wrap items-center gap-x-5 gap-y-2">
                        {!preview &&
                            (!auth.user ||
                                (workspace?.category === 'member' &&
                                    workspace.ready)) && (
                                <Link
                                    className="site-link"
                                    data-test="work-create"
                                    href={
                                        auth.user
                                            ? createRequest.url()
                                            : '/register'
                                    }
                                >
                                    {t('rqCreate')}
                                </Link>
                            )}
                        <Link
                            className="site-link"
                            data-test="work-all"
                            href={href('find-work')}
                        >
                            {t('workAll')}
                            <ArrowRight aria-hidden />
                        </Link>
                    </div>
                </div>
                {work.length ? (
                    <div className="find-grid work-grid">
                        {work.map((item) => (
                            <Card key={item.publicId} item={item} />
                        ))}
                    </div>
                ) : (
                    <p className="border-y py-5 text-lg">{t('workNone')}</p>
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
                    {auth.user ? t('account') : f.signupLabel}
                </Link>
                <Link className="site-link" href={href('contact')}>
                    {t('siteContact')} <ArrowRight aria-hidden />
                </Link>
            </div>
        </div>
    );
}
