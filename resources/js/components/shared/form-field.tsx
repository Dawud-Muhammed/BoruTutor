import { useFormContext } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import PasswordStrength, {
    passwordFeedback,
} from '@/components/shared/password-strength';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useLanguage } from '@/hooks/use-language';

type Props = ComponentProps<'input'> & {
    name: string;
    label: string;
    hint?: ReactNode;
};

export function FormField({
    name,
    id = name,
    label,
    hint,
    required = true,
    type = 'text',
    ...props
}: Props) {
    const error = useFormContext<Record<string, string>>()?.errors[name];
    const descriptions = [hint && id + '-hint', error && id + '-error']
        .filter(Boolean)
        .join(' ');
    const input = {
        id,
        name,
        required,
        'aria-invalid': Boolean(error),
        'aria-describedby': descriptions || undefined,
        ...props,
    };
    return (
        <div className="grid min-w-0 gap-2">
            <Label htmlFor={id}>{label}</Label>
            {type === 'password' ? (
                <PasswordInput {...input} />
            ) : (
                <Input type={type} {...input} />
            )}
            {hint && (
                <div
                    id={id + '-hint'}
                    className="text-sm text-muted-foreground"
                >
                    {hint}
                </div>
            )}
            <InputError field={name} id={id + '-error'} message={error} />
        </div>
    );
}

export function MobileField({
    login = false,
    label,
}: {
    login?: boolean;
    label?: string;
}) {
    const { t } = useLanguage();
    return (
        <FormField
            type="tel"
            name="mobile"
            label={label ?? t('mobile')}
            inputMode="tel"
            autoComplete={login ? 'username' : 'tel'}
            placeholder="09XX XXX XXX"
            maxLength={32}
            hint={login ? undefined : t('mobileHint')}
        />
    );
}

export function PasswordFields({
    passwordRules,
    register = false,
}: {
    passwordRules: string;
    register?: boolean;
}) {
    const { t } = useLanguage();
    const form = useFormContext();
    const password = useRef<HTMLInputElement>(null);
    const confirmation = useRef<HTMLInputElement>(null);
    const [feedback, setFeedback] = useState(() => passwordFeedback('', ''));

    function updateFeedback() {
        if (form?.errors.password) form.clearErrors('password');
        setFeedback(
            passwordFeedback(
                password.current?.value ?? '',
                confirmation.current?.value ?? '',
            ),
        );
    }

    useEffect(() => {
        const element = password.current?.form;
        const reset = () => setFeedback(passwordFeedback('', ''));
        element?.addEventListener('reset', reset);
        return () => element?.removeEventListener('reset', reset);
    }, []);

    return (
        <>
            <FormField
                type="password"
                name="password"
                ref={password}
                onChange={updateFeedback}
                autoComplete="new-password"
                passwordrules={passwordRules}
                label={register ? t('password') : t('newPassword')}
                hint={<PasswordStrength {...feedback} />}
            />
            <FormField
                type="password"
                name="password_confirmation"
                ref={confirmation}
                onChange={updateFeedback}
                autoComplete="new-password"
                passwordrules={passwordRules}
                label={t('confirmPassword')}
                aria-invalid={feedback.match === false}
                hint={
                    feedback.match !== null && (
                        <span
                            role="status"
                            className={
                                feedback.match
                                    ? 'text-link'
                                    : 'text-destructive-foreground'
                            }
                        >
                            {t(
                                feedback.match
                                    ? 'passwordMatch'
                                    : 'passwordMismatch',
                            )}
                        </span>
                    )
                }
            />
        </>
    );
}
