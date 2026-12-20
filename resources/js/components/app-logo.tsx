import { Link } from '@inertiajs/react';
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
    return (
        <Link
            href={href ?? home()}
            className="brand inline-flex items-center gap-2 text-xl font-bold tracking-tight sm:text-2xl"
        >
            <img
                width={40}
                height={40}
                className="size-8 sm:size-10"
                alt=""
                src="/favicon.svg"
            />
            <span lang={lang}>
                {name ?? (
                    <>
                        Boru<span className="text-link">Tutor</span>
                    </>
                )}
            </span>
        </Link>
    );
}
