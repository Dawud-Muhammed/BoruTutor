import { Link, usePage } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { index as saved } from '@/routes/bookmarks';
import { index } from '@/routes/discovery';
import { show } from '@/routes/tutors';

// Remember just the previous in-app listing in this page's memory. A direct
// visit, refresh or change of account gets a fresh directory link instead.
let previous:
    | { forId: string; viewer?: number; path: string; fromSaved: boolean }
    | undefined;

export function ProfileLink({
    publicId,
    ...props
}: Omit<ComponentProps<typeof Link>, 'href' | 'onStart'> & {
    publicId: string;
}) {
    const {
        props: { auth },
        url,
    } = usePage();
    return (
        <Link
            {...props}
            href={show.url(publicId)}
            onStart={() => {
                const path = url.split('?')[0];
                previous =
                    path === saved.url() || path === index.url()
                        ? {
                              forId: publicId,
                              viewer: auth.user?.id,
                              path: url,
                              fromSaved: path === saved.url(),
                          }
                        : undefined;
            }}
        />
    );
}

export function useListingLink(id?: string | null) {
    const { auth } = usePage().props;
    return previous &&
        previous.forId === id &&
        previous.viewer === auth.user?.id
        ? previous
        : { path: index.url(), fromSaved: false };
}
