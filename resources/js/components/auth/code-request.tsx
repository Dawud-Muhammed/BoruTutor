import { Form } from '@inertiajs/react';
import type { UrlMethodPair } from '@inertiajs/core';
import { useRef } from 'react';
import type { PropsWithChildren } from 'react';
import InputError from '@/components/input-error';

type Props = PropsWithChildren<{
    action: UrlMethodPair;
    resend?: boolean;
    onSuccess?: () => void;
}>;

export default function CodeRequest({
    children,
    action,
    resend = false,
    onSuccess,
}: Props) {
    const operation = useRef<string | null>(null);
    // Keep the identifier for a transport retry until the user edits the request.
    const requestId = () => (operation.current ??= crypto.randomUUID());
    const reset = () => {
        operation.current = null;
    };
    return (
        <Form
            action={action}
            noValidate
            disableWhileProcessing
            className={resend ? '' : 'form-stack'}
            transform={(data) => ({ ...data, operation_id: requestId() })}
            onInput={reset}
            onError={reset}
            onSuccess={() => {
                reset();
                onSuccess?.();
            }}
            options={{ preserveScroll: resend }}
        >
            {({ errors }) => (
                <>
                    {children}
                    <InputError
                        field={
                            errors.operation_id
                                ? 'operation_id'
                                : errors.mobile
                                  ? 'mobile'
                                  : 'code'
                        }
                        message={
                            errors.operation_id ??
                            (resend
                                ? (errors.mobile ?? errors.code)
                                : undefined)
                        }
                    />
                </>
            )}
        </Form>
    );
}
