import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import Questions from '@/components/site/faq';
import { useSite } from '@/components/site/site';
import type { Section, Site } from '@/components/site/site';
import { useLanguage } from '@/hooks/use-language';

export default function Information({
    site,
    section,
}: {
    site: Site;
    section: Exclude<Section, 'home'>;
}) {
    const { fields: f, locale } = site;
    const { href, preview } = useSite();
    const { workspace } = usePage().props;
    const { t, locale: ui } = useLanguage();
    const title = {
        'how-it-works': t('siteHow'),
        faq: t('siteFaq'),
        about: t('siteAbout'),
        contact: t('siteContact'),
        volunteer: f.volunteer,
        'find-work': f.findWork,
        'courses-books': f.courses,
    }[section];
    const upcoming =
        section === 'volunteer' ||
        section === 'find-work' ||
        section === 'courses-books';
    return (
        <article className="mx-auto w-full max-w-4xl px-5 py-10 text-lg leading-relaxed sm:px-10 sm:py-16 sm:text-xl">
            <Head title={preview ? t('sitePreview') : title} />
            <Link href={href('home')} className="site-link">
                <ArrowLeft aria-hidden />
                {t('siteHome')}
            </Link>
            <h1
                lang={upcoming ? locale : ui}
                className="my-7 text-4xl leading-tight font-extrabold tracking-tight sm:text-6xl"
            >
                {title}
            </h1>
            {section === 'find-work' && (
                <h2
                    id="sell-your-service"
                    tabIndex={-1}
                    className="mb-2 text-2xl font-bold"
                >
                    {t('siteSellService')}
                </h2>
            )}
            {section === 'courses-books' &&
                workspace?.category === 'member' && (
                    <h2
                        id="my-purchases"
                        tabIndex={-1}
                        className="mb-2 text-2xl font-bold"
                    >
                        {t('sitePurchases')}
                    </h2>
                )}
            {upcoming && (
                <p className="site-eyebrow mb-3">{t('siteUpcoming')}</p>
            )}
            <div lang={locale}>
                {section === 'faq' && <Questions site={site} />}
                {section === 'about' && <p>{f.about}</p>}
                {section === 'volunteer' && <p>{f.volunteerBody}</p>}
                {section === 'find-work' && <p>{f.workBody}</p>}
                {section === 'courses-books' && <p>{f.coursesBody}</p>}
                {section === 'how-it-works' && (
                    <ol className="space-y-7">
                        {[
                            f.howAccount,
                            f.howChoose,
                            f.howAgree,
                            f.howComplete,
                        ].map((body, i) => (
                            <li
                                key={i}
                                className="flex items-start gap-4 border-t pt-5"
                            >
                                <span
                                    className="text-2xl font-bold text-link"
                                    aria-hidden
                                >
                                    {i + 1}
                                </span>
                                <div>
                                    <span
                                        lang={ui}
                                        className="text-warning mb-1 block text-base font-bold"
                                    >
                                        {t(
                                            i === 0
                                                ? 'siteReady'
                                                : 'siteUpcoming',
                                        )}
                                    </span>
                                    <p>{body}</p>
                                </div>
                            </li>
                        ))}
                    </ol>
                )}
                {section === 'contact' && (
                    <>
                        <p>{f.help}</p>
                        <h2 lang={ui} className="mt-8 mb-2 text-2xl font-bold">
                            {t('siteContactDetails')}
                        </h2>
                        <address className="grid gap-3 not-italic">
                            {f.email && (
                                <a
                                    className="text-link underline"
                                    href={'mailto:' + f.email}
                                >
                                    {f.email}
                                </a>
                            )}
                            {f.phone && (
                                <a
                                    className="text-link underline"
                                    href={'tel:' + f.phone}
                                >
                                    {f.phone}
                                </a>
                            )}
                            {!f.email && !f.phone && (
                                <p lang={ui}>{t('siteMissing')}</p>
                            )}
                        </address>
                    </>
                )}
            </div>
            <Link
                className="site-link mt-10"
                href={href(section === 'faq' ? 'contact' : 'faq')}
            >
                {t(section === 'faq' ? 'siteContact' : 'siteFaq')}{' '}
                <ArrowRight aria-hidden />
            </Link>
        </article>
    );
}
