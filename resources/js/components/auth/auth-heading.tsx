import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';

export default function AuthHeading({
    title,
    description,
}: {
    title: string;
    description: ReactNode;
}) {
    return (
        <header className="mb-7 space-y-2">
            <Head title={title} />
            <h1 className="page-title">{title}</h1>
            <p className="leading-relaxed text-muted-foreground">
                {description}
            </p>
        </header>
    );
}
