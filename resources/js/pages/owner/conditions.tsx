import { Form, Link, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import SubmitButton from '@/components/shared/submit-button';
import { Timestamp } from '@/components/shared/timestamp';
import { Label } from '@/components/ui/label';
import { Frame, Pagination } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { commission } from '@/routes/owner';
import { store } from '@/routes/owner/conditions';
import type { Page } from '@/types/workspace';

type Props = {
    version: number;
    history: Page<{ id: number; terms: string; time: string }>;
};

export default function Conditions({ version, history }: Props) {
    const { t, format } = useLanguage();
    const { auth } = usePage().props;
    const active = history.data.find((row) => row.id === version);
    return (
        <Frame
            title={t('comConditions')}
            hint={t('comSafeguards')}
            tools={
                <Link className="action-link" href={commission.url()}>
                    {t('commission')}
                </Link>
            }
        >
            {history.page === 1 && (
                <Form
                    key={version}
                    action={store()}
                    headers={{ 'X-Profile-Scope': String(auth.user?.id) }}
                    transform={(data) => ({
                        terms: data.terms,
                        version,
                        confirmed: data.confirmed === 'on',
                    })}
                    className="form-stack max-w-3xl"
                    disableWhileProcessing
                    noValidate
                >
                    {({ errors }) => (
                        <>
                            <Label htmlFor="terms">
                                {t('feeNew')} · {format.number(version + 1)}
                            </Label>
                            <p
                                id="terms-hint"
                                className="text-sm text-muted-foreground"
                            >
                                {t('comInvalidTerms')} {t('comPreserve')}
                            </p>
                            <textarea
                                name="terms"
                                id="terms"
                                className="workspace-input resize-y py-3"
                                maxLength={1500}
                                rows={6}
                                required
                                aria-describedby={
                                    errors.terms
                                        ? 'terms-hint terms-error'
                                        : 'terms-hint'
                                }
                                aria-invalid={!!errors.terms}
                                defaultValue={active?.terms}
                            />
                            <InputError
                                field="terms"
                                id="terms-error"
                                message={errors.terms}
                            />
                            <label className="flex min-h-11 items-start gap-3">
                                <input
                                    type="checkbox"
                                    name="confirmed"
                                    className="size-5 shrink-0 accent-primary"
                                    aria-invalid={!!errors.confirmed}
                                    aria-describedby={
                                        errors.confirmed
                                            ? 'confirmation-error'
                                            : undefined
                                    }
                                    required
                                />
                                {t('comConfirm')}
                            </label>
                            <InputError
                                field="confirmed"
                                id="confirmation-error"
                                message={errors.confirmed}
                            />
                            <SubmitButton>{t('contentPublish')}</SubmitButton>
                        </>
                    )}
                </Form>
            )}
            {history.total > 0 ? (
                <section className="space-y-3">
                    <h2 className="workspace-heading">{t('feeHistory')}</h2>
                    {history.data.map((row) => (
                        <article
                            key={row.id}
                            className="space-y-2 rounded-xl border bg-card p-4"
                        >
                            <h3 className="font-semibold">
                                {t('revision')} {format.number(row.id)}
                                {row.id === version && ' · ' + t('active')}
                            </h3>
                            <Timestamp value={row.time} />
                            <p className="wrap-anywhere whitespace-pre-wrap">
                                {row.terms}
                            </p>
                        </article>
                    ))}
                    <Pagination items={history} />
                </section>
            ) : (
                <p role="status">{t('comNoConditions')}</p>
            )}
        </Frame>
    );
}
