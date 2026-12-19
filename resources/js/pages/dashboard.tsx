import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useSettingsLinks } from '@/hooks/use-settings-links';
import { useLanguage } from '@/hooks/use-language';

export default function Dashboard() {
    const { t } = useLanguage();
    const { auth } = usePage().props;
    const links = useSettingsLinks();
    return (
        <div className="page-width py-10 sm:py-16">
            <Head title={t('account')} />
            <p className="mb-2 text-sm font-semibold text-link">
                {t('account')}
            </p>
            <h1 className="page-title">{auth.user?.name}</h1>
            <div className="mt-7 grid gap-5 md:grid-cols-3">
                {links.map(({ title, href, icon: Icon, hint }) => (
                    <Link
                        key={href.url}
                        className="group section transition-colors hover:border-link"
                        href={href}
                    >
                        <div className="flex items-center justify-between">
                            <span className="rounded-lg bg-secondary p-3 text-link">
                                <Icon />
                            </span>
                            <ArrowRight className="size-5 text-muted-foreground group-hover:text-link" />
                        </div>
                        <div>
                            <h2 className="text-xl font-semibold">{title}</h2>
                            <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                                {hint}
                            </p>
                        </div>
                    </Link>
                ))}
            </div>
        </div>
    );
}
