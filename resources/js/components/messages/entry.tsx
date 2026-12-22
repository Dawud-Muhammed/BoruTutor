import { router } from '@inertiajs/react';
import { MessageSquareText } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { useCommunication } from '@/hooks/use-communication';
import { useLanguage } from '@/hooks/use-language';
import { open, show } from '@/routes/messages';
import type { LabelKey } from '@/types/workspace';
import { request } from './transport';
import type { Source } from './types';

// Match the short reference in My bookings, including when two lessons
// have the same title and tutor. Withheld links have no public reference.
export function BookingReference({ link }: { link: string | null }) {
    const id = link?.match(/^\/bookings\/([0-9a-f]{8})-/i)?.[1];
    return id ? <bdi> #{id}</bdi> : null;
}

export function MessageEntry({
    source,
    description,
}: {
    source?: Source | null;
    description?: string;
}) {
    const { t } = useLanguage();
    const { scope, lost, refresh } = useCommunication();
    const pending = useRef<AbortController | null>(null);
    const [error, fail] = useState<LabelKey>();
    const [busy, setBusy] = useState(false);
    useEffect(() => () => pending.current?.abort(), []);
    if (!source || lost) return null;
    async function start() {
        if (pending.current || !source) return;
        const controller = new AbortController();
        pending.current = controller;
        setBusy(true);
        fail(undefined);
        const { data, error } = await request<{ publicId: string }>(
            open(),
            scope,
            controller.signal,
            { kind: source.kind, context: source.context },
        );
        if (controller.signal.aborted) return;
        pending.current = null;
        setBusy(false);
        if (data) router.visit(show.url(data.publicId));
        else {
            fail(error);
            refresh();
        }
    }
    return (
        <div className="flex flex-wrap items-center gap-2">
            {error !== 'msgExpired' && (
                <Button
                    type="button"
                    variant="outline"
                    data-test="message-entry"
                    data-kind={source.kind}
                    aria-describedby={description}
                    disabled={busy}
                    onClick={() => void start()}
                >
                    <MessageSquareText aria-hidden />
                    {t(busy ? 'loading' : 'msgOpen')}
                </Button>
            )}
            {error && (
                <p role="alert" className="text-sm text-destructive-foreground">
                    {t(error)}
                </p>
            )}
        </div>
    );
}
