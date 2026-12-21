import { Link } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useLanguage } from '@/hooks/use-language';
import {
    DropdownMenu,
    DropdownMenuTrigger,
    DropdownMenuContent,
    DropdownMenuItem,
} from '@/components/ui/dropdown-menu';
import { useSite } from './site';

export default function Navigation({ close }: { close?: () => void }) {
    const { site, section, href } = useSite();
    const { t } = useLanguage();
    if (!site) return null;
    const labels = site.fields;
    const discover = [
        ['tutors', labels.findTutor],
        ['how-it-works', t('siteHow')],
        ['faq', t('siteFaq')],
    ] as const;
    const items = [
        ['find-work', labels.findWork],
        ['courses-books', labels.courses],
        ['volunteer', labels.volunteer],
    ] as const;
    return (
        <div className={close ? 'site-drawer' : 'site-nav'}>
            {close ? (
                discover.map(([page, title]) => (
                    <Link
                        key={page}
                        onClick={close}
                        href={href(page)}
                        aria-current={section === page ? 'page' : undefined}
                    >
                        {page === 'tutors' ? (
                            <span lang={site.locale}>{title}</span>
                        ) : (
                            title
                        )}
                    </Link>
                ))
            ) : (
                <DropdownMenu>
                    <DropdownMenuTrigger
                        aria-current={section === 'tutors' ? 'page' : undefined}
                        className="inline-flex items-center justify-center gap-1"
                        lang={site.locale}
                    >
                        {labels.findTutor}
                        <ChevronDown className="size-4 shrink-0" aria-hidden />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start" collisionPadding={10}>
                        {discover.map(([page, title]) => (
                            <DropdownMenuItem
                                key={page}
                                asChild
                                className="min-h-11"
                            >
                                <Link
                                    href={href(page)}
                                    lang={
                                        page === 'tutors'
                                            ? site.locale
                                            : undefined
                                    }
                                    aria-current={
                                        section === page ? 'page' : undefined
                                    }
                                >
                                    {title}
                                </Link>
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            )}
            {items.map(([page, title]) => (
                <Link
                    key={page}
                    lang={site.locale}
                    href={href(page)}
                    onClick={close}
                    aria-current={section === page ? 'page' : undefined}
                >
                    {title}
                </Link>
            ))}
        </div>
    );
}
