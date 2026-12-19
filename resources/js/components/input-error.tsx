import type { HTMLAttributes } from 'react';
import { useLanguage } from '@/hooks/use-language';
import { cn } from '@/lib/utils';

export default function InputError({
    message,
    className = '',
    ...props
}: HTMLAttributes<HTMLParagraphElement> & { message?: string }) {
    const { translateError } = useLanguage();
    return message ? (
        <p
            role="alert"
            {...props}
            className={cn('text-sm text-destructive-foreground', className)}
        >
            {translateError(message)}
        </p>
    ) : null;
}
