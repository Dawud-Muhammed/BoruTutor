import { Download } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { useCommunication } from '@/hooks/use-communication';
import { useLanguage } from '@/hooks/use-language';
import { download } from '@/routes/messages';
import type { LabelKey } from '@/types/workspace';
import { request } from './transport';
import type { Attachment } from './types';

export type Access = { publicId: string; revoke: () => void };

export function AttachmentLink({
    publicId,
    file,
    revoke,
    number,
}: Access & { file: Attachment; number: number }) {
    const { scope } = useCommunication();
    const { t, format } = useLanguage();
    const pending = useRef<AbortController | null>(null);
    const [busy, start] = useState(false);
    const [error, fail] = useState<LabelKey>();
    useEffect(() => () => pending.current?.abort(), []);
    async function save() {
        if (pending.current) return;
        const controller = new AbortController();
        pending.current = controller;
        start(true);
        fail(undefined);
        const { data, error } = await request<Blob>(
            download({ publicId, attachment: file.id }),
            scope,
            controller.signal,
        );
        if (controller.signal.aborted) return;
        pending.current = null;
        start(false);
        if (error === 'msgExpired') return revoke();
        if (!data) return fail(error);
        const link = document.createElement('a');
        link.href = URL.createObjectURL(data);
        link.download = 'BoruTutor-' + number + '.jpg';
        try {
            link.click();
        } finally {
            URL.revokeObjectURL(link.href);
        }
    }
    return (
        <div className="space-y-2">
            <Button
                variant="outline"
                className="max-w-full bg-card text-start text-foreground"
                aria-busy={busy}
                disabled={busy}
                data-test="thread-download"
                data-attachment={file.id}
                type="button"
                onClick={() => void save()}
            >
                <Download aria-hidden />
                <span>
                    {t(busy ? 'loading' : 'msgDownload')}{' '}
                    {format.number(number)} · JPEG ·{' '}
                    {format.number(Math.ceil(file.size / 1024))} KiB
                </span>
            </Button>
            {error && <p role="alert">{t(error)}</p>}
        </div>
    );
}
