import { Link } from '@inertiajs/react';
import { useBranding } from '@/hooks/use-branding';
import { home } from '@/routes';

export default function AppLogo({
    name,
    lang,
    href,
}: {
    name?: string;
    lang?: string;
    href?: string;
}) {
    const branding = useBranding();
    const display = name ?? branding.name;
    return (
        <Link
            href={href ?? home()}
            className="brand inline-flex items-center gap-2 text-xl font-bold tracking-tight sm:text-2xl"
        >
            <img
                width={40}
                height={40}
                className="size-8 sm:size-10"
                alt={branding.logoAlt}
                lang={branding.locale}
                src={branding.logo}
                onError={(event) => {
                    if (
                        event.currentTarget.getAttribute('src') !==
                        '/favicon.svg'
                    )
                        event.currentTarget.src = '/favicon.svg';
                }}
            />
            <span
                lang={lang ?? branding.locale}
                className="min-w-0 wrap-anywhere"
            >
                {name || display !== 'BoruTutor' ? (
                    display
                ) : (
                    <>
                        Boru<span className="text-link">Tutor</span>
                    </>
                )}
            </span>
        </Link>
    );
}
