import { Form } from '@inertiajs/react';
import InputError from '@/components/input-error';
import SubmitButton from '@/components/shared/submit-button';
import { Timestamp } from '@/components/shared/timestamp';
import { Frame, queueName } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { check, reviews } from '@/routes/staff';
import type { Review } from '@/types/workspace';

export default function RecordDetail({ record }: { record: Review }) {
    const { t } = useLanguage();
    return (
        <Frame
            title={record.name}
            parent={{ url: reviews.url(), name: t('reviews') }}
        >
            <section className="section">
                <h2 className="workspace-heading">
                    {t('record')} #{record.id}
                </h2>
                <dl className="space-y-3">
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            {t('queue')}
                        </dt>
                        <dd>
                            <bdi>{queueName(t, record.queue.name)}</bdi>
                        </dd>
                    </div>
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            {t('eventReviewChecked')}
                        </dt>
                        <dd>
                            {record.checked ? (
                                <Timestamp value={record.checked} />
                            ) : (
                                t('none')
                            )}
                        </dd>
                    </div>
                </dl>
                {record.canCheck && (
                    <Form
                        action={check(record.id)}
                        disableWhileProcessing
                        className="space-y-3 border-t pt-5"
                    >
                        {({ errors }) => (
                            <>
                                <p
                                    id="check-hint"
                                    className="text-sm text-muted-foreground"
                                >
                                    {t('checkHint')}
                                </p>
                                {Object.entries(errors).map(
                                    ([field, message]) => (
                                        <InputError
                                            key={field}
                                            field={field}
                                            message={message}
                                        />
                                    ),
                                )}
                                <SubmitButton
                                    aria-describedby="check-hint"
                                    data-test="check-record"
                                >
                                    {t('checkRecord')}
                                </SubmitButton>
                            </>
                        )}
                    </Form>
                )}
            </section>
        </Frame>
    );
}
