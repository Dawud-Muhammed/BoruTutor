import { Button } from '@/components/ui/button';
import { Link } from '@inertiajs/react';
import { review, index } from '@/routes/bookings';
import { CircleCheck, Clock3 } from 'lucide-react';
import { Timestamp } from '@/components/shared/timestamp';
import { useLanguage } from '@/hooks/use-language';
import { Decision } from './decision';
import { Conditions } from './details';
import { Line, Price, Schedule } from './summary';
import { Support } from './support';
import type { Controls, Revision } from './types';

export function Acceptance({
    controls,
    version,
    current,
}: {
    controls: Controls;
    version: Revision;
    current: boolean;
}) {
    const { t, format } = useLanguage();
    const { desk } = controls;
    const pending = current && version.status === 'awaiting' && !version.review;
    const accepted =
        desk.side === 'tutor' ? version.tutorAt : version.customerAt;
    const decision = { version: String(version.revision) };
    return (
        <section className="space-y-3 border-t pt-3" data-test="acceptance">
            <h2 className="text-lg font-bold">{t('agAcceptance')}</h2>
            {(['customer', 'tutor'] as const).map((role) => {
                const date =
                    role === 'customer' ? version.customerAt : version.tutorAt;
                const Icon = date ? CircleCheck : Clock3;
                return (
                    <div
                        className="flex gap-2 text-sm"
                        key={role}
                        data-test={'status-' + role}
                        data-accepted={!!date}
                    >
                        <Icon
                            className={
                                'size-5 shrink-0 ' +
                                (date
                                    ? 'text-success'
                                    : 'text-muted-foreground')
                            }
                            aria-hidden
                        />
                        <div>
                            <p className="font-semibold">
                                <bdi>{version[role]}</bdi> ·{' '}
                                {t(
                                    role === 'tutor'
                                        ? 'tutor'
                                        : 'familyCustomer',
                                )}
                            </p>
                            <p>
                                {date ? (
                                    <>
                                        {t('agAgreed')} ·{' '}
                                        <Timestamp value={date} />
                                    </>
                                ) : pending ? (
                                    t('agPending')
                                ) : (
                                    '—'
                                )}
                            </p>
                        </div>
                    </div>
                );
            })}
            <p className="text-sm text-muted-foreground">{t('agBoundary')}</p>

            {version.status === 'accepted' &&
                desk.active === version.revision && (
                    <Button asChild className="w-full">
                        <Link
                            data-test="agreement-reserve"
                            href={
                                desk.side === 'customer'
                                    ? review.url(controls.publicId)
                                    : index.url()
                            }
                        >
                            {t(
                                desk.side === 'customer'
                                    ? 'bkReservation'
                                    : 'bkTitle',
                            )}
                        </Link>
                    </Button>
                )}
            {pending && !accepted && (
                <div className="grid min-w-0 gap-3">
                    <Decision
                        controls={controls}
                        change={{ operation: 'accept', confirmed: true }}
                        label={t('agAccept', decision)}
                        confirm={t('agConfirm', {
                            ...decision,
                            amount: format.etb(version.quote.total),
                        })}
                        hint={t('agBoundary')}
                    >
                        <p className="font-bold">
                            <bdi>{desk.source.title}</bdi> · {t('rqRevision')}{' '}
                            {format.number(version.revision)}
                        </p>
                        <dl>
                            <Line label="tutor">
                                <bdi>{version.tutor}</bdi>
                            </Line>
                            <Line label="familyCustomer">
                                <bdi>{version.customer}</bdi>
                            </Line>
                            <Line label="familyPayer">
                                <bdi>{version.payer}</bdi>
                            </Line>
                            <Line label="agSupport">
                                <Support consent={version.consent} />
                            </Line>
                        </dl>
                        <Price
                            terms={version.terms}
                            quote={version.quote}
                            count={desk.source.learners.length}
                            approver={version.approver}
                        />
                        <Schedule
                            terms={version.terms}
                            quote={version.quote}
                            zone={desk.source.timezone}
                        />
                        <Conditions commercial={version.quote} />
                    </Decision>
                    <div className="flex flex-wrap gap-2">
                        <Decision
                            controls={controls}
                            change={{ operation: 'changes' }}
                            label={t('agRequest')}
                            hint={t('agStop')}
                        />
                        <Decision
                            controls={controls}
                            change={{ operation: 'decline' }}
                            label={t('agDecline')}
                            hint={t('agStop')}
                        />
                    </div>
                </div>
            )}
        </section>
    );
}
