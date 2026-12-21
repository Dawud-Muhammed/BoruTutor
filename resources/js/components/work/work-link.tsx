import { Link, usePage } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { work } from '@/routes/site';
import { show, saved } from '@/routes/work';

let previous: { id: string; viewer?: number; url: string } | undefined;

export function WorkLink({
    id,
    ...props
}: Omit<ComponentProps<typeof Link>, 'href' | 'onStart'> & { id: string }) {
    const {
        props: { auth },
        url,
    } = usePage();
    return (
        <Link
            {...props}
            href={show.url(id)}
            onStart={() => {
                const path = url.split('?')[0];
                previous =
                    path === work.url() || path === saved.url()
                        ? { id, viewer: auth.user?.id, url }
                        : undefined;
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
