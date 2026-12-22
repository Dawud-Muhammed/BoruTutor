import { Link, usePage } from '@inertiajs/react';
import { rememberResult } from '@/hooks/use-result-focus';
import type { ComponentProps } from 'react';
import { work } from '@/routes/site';
import { show, saved } from '@/routes/work';

let previous: { id: string; viewer?: number; url: string } | undefined;

export function WorkLink({
    id,
    'data-test': kind = 'work-detail',
    ...props
}: Omit<ComponentProps<typeof Link>, 'href' | 'onStart'> & {
    'data-test'?: string;
    id: string;
}) {
    const {
        props: { auth },
        url,
    } = usePage();
    return (
        <Link
            {...props}
            data-test={kind}
            href={show.url(id)}
            onStart={() => {
                const path = url.split('?')[0];
                previous =
                    path === work.url() || path === saved.url()
                        ? { id, viewer: auth.user?.id, url }
                        : undefined;
                if (previous)
                    rememberResult(url, auth.user?.id, show.url(id), kind);
            }}
        />
    );
}

export function useReturnUrl(id: string) {
    const { auth } = usePage().props;
    return previous?.id === id && previous.viewer === auth.user?.id
        ? previous.url
        : work.url();
}
