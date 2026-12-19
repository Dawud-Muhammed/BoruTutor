import { useFormContext } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

export default function SubmitButton({
    children,
    disabled,
    ...props
}: ComponentProps<typeof Button>) {
    const processing = useFormContext()?.processing;
    return (
        <Button
            type="submit"
            {...props}
            disabled={processing || disabled}
            aria-busy={processing}
        >
            {processing && <Spinner />}
            {children}
        </Button>
    );
}
