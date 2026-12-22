import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { useSettingsLinks } from '@/hooks/use-settings-links';
import { useLanguage } from '@/hooks/use-language';
import { cn } from '@/lib/utils';

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { t } = useLanguage();
    const currentPath = usePage().url.split(/[?#]/)[0];
    const links = useSettingsLinks();
    return (
        <div className="settings-page page-width max-w-5xl py-8 sm:py-12">
            <h1 className="page-title mb-6">{t('settings')}</h1>
            <div className="grid grid-cols-1 items-start gap-5">
                <nav
                    aria-label={t('settingsNavigation')}
                    className="workspace-surface flex min-w-0 flex-wrap gap-1 p-1.5 lg:hidden"
                >
                    {links.map(({ title, href }) => (
                        <Link
                            key={href.url}
                            href={href}
                            aria-current={
                                currentPath === href.url ? 'page' : undefined
                            }
                            className={cn(
                                'motion-select rounded-md px-3 py-3 text-sm font-semibold md:px-4 md:text-base',
                                currentPath === href.url
                                    ? 'bg-secondary text-secondary-foreground'
                                    : 'text-muted-foreground hover:bg-card',
                            )}
                        >
                            {title}
                        </Link>
                    ))}
                </nav>
                <div className="grid min-w-0 grid-cols-1 gap-6">{children}</div>
            </div>
        </div>
    );
}
