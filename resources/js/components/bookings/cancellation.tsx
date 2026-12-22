import { useId, useState } from 'react';
import { useLanguage } from '@/hooks/use-language';
import { Badge, Lesson } from './appointment';
import { Confirmation } from './decision';
import type { Controls, Detail, Session } from './types';

export function Reason({
    id,
    value,
    update,
    required = false,
}: {
    id: string;
    value: string;
    update: (v: string) => void;
    required?: boolean;
}) {
    const { t } = useLanguage();
    return (
        <div className="grid gap-2">
            <label className="font-semibold" htmlFor={id}>
                {t(required ? 'bkReason' : 'bkOptional')}
            </label>
            <textarea
                id={id}
                className="workspace-input py-2"
                name="reason"
                required={required}
                maxLength={500}
                rows={3}
                value={value}
                aria-describedby={id + '-hint'}
                onChange={(e) => update(e.target.value)}
            />
            <p id={id + '-hint'} className="text-sm text-muted-foreground">
                {t('prPrivacy')}
            </p>
        </div>
    );
}
export function Cancellation({
    data,
    lesson,
    controls,
}: {
    data: Detail;
    lesson?: Session;
    controls: Controls;
}) {
    const { t, format } = useLanguage();
    const id = useId();
    const [reason, set] = useState('');
    const review = !data.canCancel || (!!lesson && data.total !== 0);
    const sessions = lesson
        ? [lesson]
        : data.sessions.filter((s) => !s.cancelled);
    return (
        <Confirmation
            id={lesson ? 'cancel-' + lesson.session : 'cancel'}
            destructive
            disabled={controls.busy}
            valid={!!reason.trim()}
            label={
                t(
                    review
                        ? 'bkRequestCancel'
                        : lesson
                          ? 'bkCancelSession'
                          : 'bkCancel',
                ) +
                (lesson
                    ? ' · ' +
                      t('agLesson', {
                          number: format.number(lesson.session + 1),
                      })
                    : '')
            }
            hint={t(review ? 'bkReviewHint' : 'bkCancelHint')}
            onConfirm={() =>
                controls.save({
                    operation: 'cancel',
                    session: lesson?.session,
                    reason,
                    confirmed: true,
                })
            }
        >
            <p className="font-bold">
                {data.title} · {data.timezone}
            </p>
            <Badge status={data.status} />
            {sessions.map((s) => (
                <Lesson key={s.session} lesson={s} />
            ))}
            {data.conditions && (
                <div>
                    <h3 className="font-semibold">{t('comConditions')}</h3>
                    <p dir="auto" className="text-sm whitespace-pre-wrap">
                        {data.conditions}
                    </p>
                </div>
            )}
            <Reason id={id} required value={reason} update={set} />
        </Confirmation>
    );
}
