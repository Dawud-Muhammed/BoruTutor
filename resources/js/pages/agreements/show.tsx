import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { post, useRead } from '@/components/agreements/transport';
import type { Fault } from '@/components/agreements/transport';
import type { Change, Desk } from '@/components/agreements/types';
import { Workspace } from '@/components/agreements/workspace';
import { CalendarSwitcher } from '@/components/shared/display-controls';
import { Button } from '@/components/ui/button';
import { Frame } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { accept, index, read, review, store } from '@/routes/agreements';

type Props = { publicId: string };
export default function Show({ publicId }: Props) {
    const id = usePage().props.auth.user?.id;
    return <Agreement key={id + '-' + publicId} publicId={publicId} />;
}
function Agreement({ publicId }: Props) {
    const { t } = useLanguage();
    const { scope, result, reload } = useRead<Desk>(read.url(publicId));
    const [busy, setBusy] = useState(false);
    const [notice, notify] = useState<Fault | 'saved'>();
    const feedback = useRef<HTMLDivElement>(null);
    const lock = useRef(false);
    const state = result?.fault ?? notice;
    const fault = state === 'saved' ? undefined : state;
    const desk = result?.data;
    const denied =
        fault && ['expired', 'workUnavailable'].includes(fault.error);

    useEffect(() => {
        if (state && result) feedback.current?.focus();
    }, [state, result]);

    async function save(change: Change) {
        if (!desk || busy || lock.current) return;
        const url =
            change.operation === 'accept'
                ? accept.url(publicId)
                : store.url(publicId);
        lock.current = true;
        setBusy(true);
        notify(undefined);
        const { fault } = await post(url, scope, {
            revision: desk.revision,
            ...change,
        });
        if (fault?.error === 'confirmHint') {
            window.location.assign(review.url(publicId));
            return;
        }
        if (!fault || fault.error === 'agConflict') reload();
        notify(
            !fault
                ? 'saved'
                : fault.error === 'offline'
                  ? { error: 'agOffline' }
                  : fault,
        );
        setBusy(false);
        lock.current = false;
    }

    return (
        <Frame
            title={!denied && desk ? desk.source.title : t('agReview')}
            pageTitle={t('agTitle')}
            parent={{ name: t('agTitle'), url: index.url() }}
            tools={<CalendarSwitcher />}
        >
            {!result ? (
                <p role="status">{t('loading')}</p>
            ) : (
                state && (
                    <div
                        ref={feedback}
                        tabIndex={-1}
                        className="rounded-lg border bg-card p-3 font-medium"
                        role={fault ? 'alert' : 'status'}
                        data-test={
                            fault?.error === 'agConflict'
                                ? 'agreement-conflict'
                                : fault
                                  ? 'agreement-failed'
                                  : 'agreement-saved'
                        }
                    >
                        {fault ? (
                            <div className="flex flex-wrap items-center gap-2 text-destructive-foreground">
                                <span>{t(fault.error)}</span>
                                {fault.fields
                                    ? Object.values(fault.fields).map(
                                          (key, i) => (
                                              <span key={i}>{t(key)}</span>
                                          ),
                                      )
                                    : (fault.error !== 'agConflict' ||
                                          !desk) && (
                                          <Button
                                              variant="outline"
                                              onClick={() => {
                                                  if (denied)
                                                      window.location.reload();
                                                  else {
                                                      notify(undefined);
                                                      reload();
                                                  }
                                              }}
                                          >
                                              {t('retry')}
                                          </Button>
                                      )}
                            </div>
                        ) : (
                            t('vSaved')
                        )}
                    </div>
                )
            )}
            {desk && !denied && (
                <Workspace controls={{ publicId, desk, save, busy }} />
            )}
        </Frame>
    );
}
