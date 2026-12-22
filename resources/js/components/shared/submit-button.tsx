import { useFormContext } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

export default function SubmitButton({
    children,
    processingLabel,
    disabled,
    ...props
}: ComponentProps<typeof Button> & { processingLabel?: string }) {
    const processing = useFormContext()?.processing;
    return (
        <Button
            type="submit"
            {...props}
            disabled={processing || disabled}
            aria-busy={processing}
        >
            <span className="grid min-w-0 place-items-center">
                <span
                    className="col-start-1 row-start-1 inline-flex min-w-0 items-center justify-center gap-2"
                    style={{ opacity: processing ? 0 : 1 }}
                    aria-hidden={processing && !!processingLabel}
                >
                    {children}
                </span>
                {(processing || processingLabel) && (
                    <span
                        className="col-start-1 row-start-1 inline-flex min-w-0 items-center gap-2"
                        style={{
                            visibility: processing ? 'visible' : 'hidden',
                        }}
                    >
                        <Spinner />
                        {processingLabel}
                    </span>
                )}
            </span>
        </Button>
    );
}
