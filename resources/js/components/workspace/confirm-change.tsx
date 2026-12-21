import { Form } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import SubmitButton from '@/components/shared/submit-button';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { pageErrors, SelectField } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';

type Props = {
    url: string;
    title: string;
    hint: string;
    test: string;
    payload: Record<
        string,
        number | string | boolean | string[] | Record<string, number> | null
    >;
    preview: ReactNode;
    danger?: boolean;
    disabled?: boolean;
    inlineErrors?: string[];
    children?: ReactNode;
    cancel?: () => void;
    onSaved?: () => void;
};

export default function ConfirmChange({
    url,
    title,
    hint,
    test,
    payload,
    preview,
    danger,
    disabled,
    inlineErrors = [],
    children,
    cancel,
    onSaved,
}: Props) {
    const { t } = useLanguage();
    const [open, setOpen] = useState(false);
    const trigger = useRef<HTMLButtonElement>(null);
    const error = useRef(false);
    const formId = useId();
    return (
        <Form
            id={formId}
            action={url}
            method="post"
            className={children ? 'form-stack' : undefined}
            transform={(data) => ({ ...data, ...payload })}
            options={{ preserveScroll: true }}
            onInvalidCapture={(event) => {
                const field = event.target;
                if (
                    field instanceof HTMLInputElement ||
                    field instanceof HTMLTextAreaElement ||
                    field instanceof HTMLSelectElement
                )
                    field.setCustomValidity(t('invalidField'));
            }}
            onInputCapture={(event) => {
                const field = event.target;
                if (
                    field instanceof HTMLInputElement ||
                    field instanceof HTMLTextAreaElement ||
                    field instanceof HTMLSelectElement
                )
                    field.setCustomValidity('');
            }}
            onSubmitCapture={(event) => {
                if (disabled) {
                    event.preventDefault();
                    event.stopPropagation();
                    return;
                }
                if (!open) {
                    event.preventDefault();
                    event.stopPropagation();
                    error.current = false;
                    setOpen(true);
                }
            }}
            onSuccess={() => {
                setOpen(false);
                onSaved?.();
            }}
            onError={() => {
                error.current = true;
                setOpen(false);
            }}
        >
            {({ errors, processing }) => (
                <>
                    {children}
                    {Object.entries(errors)
                        .filter(
                            ([field]) =>
                                !inlineErrors.includes(field) &&
                                !pageErrors.includes(field),
                        )
                        .map(([field, message]) => (
                            <InputError
                                key={field}
                                field={field}
                                message={message}
                            />
                        ))}
                    <div className="flex flex-wrap gap-3">
                        <SubmitButton
                            data-test={test}
                            ref={trigger}
                            disabled={disabled}
                            variant={children ? 'default' : 'outline'}
                            className={
                                danger
                                    ? 'text-destructive-foreground'
                                    : undefined
                            }
                        >
                            {children ? t('reviewChanges') : title}
                        </SubmitButton>
                        {cancel && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={cancel}
                            >
                                {t('cancel')}
                            </Button>
                        )}
                    </div>
                    <Dialog
                        open={open}
                        onOpenChange={(next) => {
                            if (!processing) setOpen(next);
                        }}
                    >
                        <DialogContent
                            onCloseAutoFocus={(event) => {
                                event.preventDefault();
                                const invalid =
                                    error.current &&
                                    document
                                        .getElementById(formId)
                                        ?.querySelector<HTMLElement>(
                                            '[aria-invalid="true"]',
                                        );
                                (invalid || trigger.current)?.focus();
                            }}
                        >
                            <DialogTitle>{title}</DialogTitle>
                            <DialogDescription>{hint}</DialogDescription>
                            <div className="space-y-3 rounded-lg bg-muted p-4 text-sm">
                                {preview}
                            </div>
                            <SelectField
                                label={t('reason')}
                                name="reason"
                                form={formId}
                                defaultValue=""
                                required
                            >
                                <option value="" disabled>
                                    {t('reason')}
                                </option>
                                {(
                                    [
                                        'team',
                                        'coverage',
                                        'security',
                                        'correction',
                                        'other',
                                    ] as const
                                ).map((reason) => (
                                    <option key={reason} value={reason}>
                                        {t(reason)}
                                    </option>
                                ))}
                            </SelectField>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        {t('cancel')}
                                    </Button>
                                </DialogClose>
                                <SubmitButton
                                    form={formId}
                                    data-test="confirm-access"
                                    variant={danger ? 'destructive' : 'default'}
                                >
                                    {t('confirm')}
                                </SubmitButton>
                            </DialogFooter>
                        </DialogContent>
                    </Dialog>
                </>
            )}
        </Form>
    );
}
