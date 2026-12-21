import { Link, router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import LanguageSwitcher from '@/components/shared/language-switcher';
import { AccessibilityButton } from '@/components/shared/display-controls';
import { useLanguage } from '@/hooks/use-language';
import { useSite } from './site';

export function SiteStatus() {
    const { site, preview } = useSite();
    const { locale, savedLocale, t } = useLanguage();
    const { locale: rendered } = usePage().props;
    // Offline labels can switch immediately. Wait for a successful preference
    // write before asking the server for the corresponding publication.
    useEffect(() => {
        if (preview || !savedLocale || savedLocale === rendered) return;
        const refresh = () =>
            router.reload({ only: ['site', 'locale', 'messages'] });
        if (navigator.onLine) refresh();
        else window.addEventListener('online', refresh, { once: true });
        return () => window.removeEventListener('online', refresh);
    }, [savedLocale, rendered, preview]);
    if (!site) return null;
    if (preview)
        return (
            <div className="bg-secondary px-5 py-3 text-center font-semibold">
                {t('sitePreview')} · {site.locale.toUpperCase()} · #
                {site.revision} ·{' '}
                <Link
                    className="action-link"
                    href={'/owner/content?locale=' + site.locale}
                >
                    {t('publicContent')}
                </Link>
            </div>
        );
    return (
        site.locale !== locale && (
            <div
                role="status"
                data-test="site-fallback"
                className="bg-secondary px-4 py-2 text-center"
            >
                {locale === rendered
                    ? t('siteFallback')
                    : locale === savedLocale
                      ? t('loading')
                      : t('offline')}
            </div>
        )
    );
}

export function SiteFooter() {
    const { site, href, preview } = useSite();
    const { auth, workspace } = usePage().props;
    const { t } = useLanguage();
    if (!site) return null;
    const { fields: f, locale } = site;
    return (
        <footer className="mt-auto border-t bg-muted">
            <div className="site-width flex flex-wrap items-start justify-between gap-x-10 gap-y-5 pt-10 pb-24 wrap-anywhere">
                <div lang={locale} className="max-w-sm min-w-0">
                    <strong className="text-lg">
                        © {new Date().getFullYear()} {f.name}
                    </strong>
                    <p className="mt-1 text-muted-foreground">{f.footer}</p>
                </div>
                <nav
                    aria-label={t('siteExplore')}
                    className="grid max-w-full min-w-0 gap-1"
                >
                    <a
                        className="action-link py-1"
                        href={href('home') + '#online'}
                    >
                        {t('formatOnline')}
                    </a>
                    <a
                        className="action-link py-1"
                        href={href('home') + '#inPerson'}
                    >
                        {t('formatInPerson')}
                    </a>
                    <Link
                        className="action-link py-1"
                        href={href('find-work') + '#sell-your-service'}
                    >
                        {t('siteSellService')}
                    </Link>
                    {workspace?.category === 'member' && (
                        <Link
                            className="action-link py-1"
                            href={href('courses-books') + '#my-purchases'}
                        >
                            {t('sitePurchases')}
                        </Link>
                    )}
                </nav>
                <nav
                    aria-label={t('siteHelp')}
                    className="grid max-w-full min-w-0 gap-1"
                >
                    {(
                        [
                            ['how-it-works', 'siteHow'],
                            ['faq', 'siteFaq'],
                            ['about', 'siteAbout'],
                            ['contact', 'siteContact'],
                        ] as const
                    ).map(([page, key]) => (
                        <Link
                            key={page}
                            className="action-link py-1"
                            href={href(page)}
                        >
                            {t(key)}
                        </Link>
                    ))}
                    {f.email && (
                        <a className="underline" href={'mailto:' + f.email}>
                            {f.email}
                        </a>
                    )}
                    {f.phone && (
                        <a className="underline" href={'tel:' + f.phone}>
                            {f.phone}
                        </a>
                    )}
                </nav>
                <div className="grid max-w-full min-w-0 justify-items-start gap-1">
                    <Link
                        className="action-link px-3 py-1"
                        href={auth.user ? '/dashboard' : '/login'}
                    >
                        {t(auth.user ? 'account' : 'signIn')}
                    </Link>
                    {!preview && <LanguageSwitcher />}
                    <AccessibilityButton expanded />
                </div>
            </div>
        </footer>
    );
}
