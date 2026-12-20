import { Form, Head, usePage } from '@inertiajs/react';
import { LockKeyhole } from 'lucide-react';
import Heading from '@/components/heading';
import { FieldError } from '@/components/input-error';
import SubmitButton from '@/components/shared/submit-button';
import { useLanguage } from '@/hooks/use-language';
import { update } from '@/routes/support';
import type { LabelKey } from '@/types/workspace';

type Props = {
    choices: LabelKey[];
    options: { code: LabelKey; active: boolean }[];
};

export default function Support({ choices, options }: Props) {
    const { t } = useLanguage();
    const { auth } = usePage().props;
    return (
        <section className="section">
            <Head title={t('supportTitle')} />
            <Heading title={t('supportTitle')} description={t('supportHint')} />
            <p
                id="support-help"
                className="flex items-start gap-3 rounded-lg bg-secondary p-4 text-sm leading-relaxed text-secondary-foreground"
            >
                <LockKeyhole className="mt-0.5 size-5 shrink-0" aria-hidden />
                {t('supportPrivacy')}
            </p>
            <Form
                action={update()}
                headers={{ 'X-Preference-Scope': String(auth.user?.id) }}
                transform={(data) => ({
                    accommodations: data.accommodations ?? [],
                })}
                options={{ preserveScroll: true }}
                className="form-stack"
                disableWhileProcessing
            >
                {({ errors }) => (
                    <>
                        <fieldset
                            id="support-choices"
                            tabIndex={-1}
                            aria-describedby="support-help"
                        >
                            <legend className="mb-3 font-semibold">
                                {t('supportOptions')}
                            </legend>
                            {errors.accommodations && (
                                <p
                                    role="alert"
                                    id="support-error"
                                    className="mb-3 text-sm text-destructive-foreground"
                                >
                                    <a
                                        className="font-semibold underline"
                                        href="#support-choices"
                                    >
                                        <FieldError
                                            key={errors.accommodations}
                                            field="accommodations"
                                            message={errors.accommodations}
                                        />
                                    </a>
                                </p>
                            )}
                            <div className="grid gap-3 sm:grid-cols-2">
                                {options.map(({ code, active }) => (
                                    <label
                                        key={code}
                                        className="flex min-h-14 cursor-pointer items-center gap-3 rounded-lg border border-input p-3 font-medium has-checked:border-primary has-checked:bg-secondary has-checked:text-secondary-foreground"
                                    >
                                        <input
                                            className="size-5 shrink-0 accent-primary"
                                            name="accommodations[]"
                                            type="checkbox"
                                            autoComplete="off"
                                            value={code}
                                            defaultChecked={choices.includes(
                                                code,
                                            )}
                                            aria-invalid={
                                                !!errors.accommodations
                                            }
                                            aria-describedby={
                                                errors.accommodations
                                                    ? 'support-error'
                                                    : undefined
                                            }
                                        />
                                        <span>
                                            {t(code)}
                                            {!active &&
                                                ' (' + t('unavailable') + ')'}
                                        </span>
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        {options.length ? (
                            <SubmitButton className="justify-self-start">
                                {t('save')}
                            </SubmitButton>
                        ) : (
                            <p role="status">{t('unavailable')}</p>
                        )}
                    </>
                )}
            </Form>
        </section>
    );
}
