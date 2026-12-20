import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { HTMLAttributes } from 'react';
import { useLanguage } from '@/hooks/use-language';
import { cn } from '@/lib/utils';

// Each Inertia form keeps its own errors. Pin the matching translations when
// an error appears so another form's response cannot replace them.
export function FieldError({
    message,
    field,
}: {
    message: string;
    field?: string;
}) {
    const { locale } = useLanguage();
    const { errorTranslations } = usePage().props;
    const [variants] = useState(() =>
        field ? errorTranslations[field] : undefined,
    );
    return variants?.[locale] ?? message;
}

export default function InputError({
    message,
    field,
    className = '',
    ...props
}: HTMLAttributes<HTMLParagraphElement> & {
    message?: string;
    field?: string;
}) {
    return message ? (
        <p
            role="alert"
            {...props}
            className={cn('text-sm text-destructive-foreground', className)}
        >
            <FieldError key={message} message={message} field={field} />
        </p>
    ) : null;
}
