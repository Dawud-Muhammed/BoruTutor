import { LocateFixed, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    Dialog,
    DialogTrigger,
    DialogContent,
    DialogTitle,
    DialogDescription,
    DialogClose,
    DialogFooter,
} from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import type { LabelKey } from '@/types/workspace';
import type { Edit } from './use-search';

const lifetime = 5 * 60 * 1000;
type Props = { active: boolean; edit: Edit; area?: string };
export function Locate({ active, edit, area }: Props) {
    const { t } = useLanguage();
    const [open, setOpen] = useState(false);
    const [waiting, setWaiting] = useState(false);
    const [issue, report] = useState<{ key: LabelKey; area?: string } | null>(
        null,
    );
    const [expires, setExpires] = useState(0);
    // The native one-shot prompt has no abort API. Ignore late callbacks after cancellation.
    const request = useRef(0);
    useEffect(
        () => () => {
            request.current++;
        },
        [],
    );
    useEffect(() => {
        if (!active || !expires) return;
        function check() {
            if (Date.now() < expires) return;
            edit({ lat: undefined, lng: undefined });
            report({ key: 'findExpired' });
        }
        const timer = window.setTimeout(
            check,
            Math.max(0, expires - Date.now()),
        );
        document.addEventListener('visibilitychange', check);
        return () => {
            window.clearTimeout(timer);
            document.removeEventListener('visibilitychange', check);
        };
    }, [active, expires, edit]);

    function dismiss() {
        request.current++;
        setWaiting(false);
        setOpen(false);
    }
    function discard() {
        edit({ lat: undefined, lng: undefined });
        // The discard button is replaced by the one-shot location trigger.
        requestAnimationFrame(() =>
            document.getElementById('find-locate')?.focus(),
        );
    }
    function locate() {
        report(null);
        const id = ++request.current;
        function fail(key: LabelKey) {
            if (request.current !== id) return;
            dismiss();
            report({ key, area });
        }
        if (!window.isSecureContext) return fail('findSecure');
        if (!navigator.geolocation) return fail('findUnavailable');
        setWaiting(true);
        try {
            navigator.geolocation.getCurrentPosition(
                (position) => {
                    if (request.current !== id) return;
                    const { latitude, longitude, accuracy } = position.coords;
                    if (
                        !Number.isFinite(accuracy) ||
                        accuracy < 0 ||
                        accuracy > 1000
                    )
                        return fail('findInexact');
                    if (
                        !Number.isFinite(position.timestamp) ||
                        Date.now() - position.timestamp >= lifetime
                    )
                        return fail('findExpired');
                    if (
                        !Number.isFinite(latitude) ||
                        Math.abs(latitude) > 90 ||
                        !Number.isFinite(longitude) ||
                        Math.abs(longitude) > 180
                    )
                        return fail('findUnavailable');
                    setExpires(position.timestamp + lifetime);
                    edit({
                        lat: Math.round(latitude * 100) / 100,
                        lng: Math.round(longitude * 100) / 100,
                        area: undefined,
                        format: 'formatInPerson',
                    });
                    dismiss();
                },
                (error) =>
                    fail(
                        error.code === 1
                            ? 'findDenied'
                            : error.code === 3
                              ? 'findTimeout'
                              : 'findUnavailable',
                    ),
                { enableHighAccuracy: false, timeout: 10000, maximumAge: 0 },
            );
        } catch {
            fail('findUnavailable');
        }
    }
    return (
        <>
            {active ? (
                <button
                    type="button"
                    className="find-locate"
                    data-test="find-discard"
                    onClick={discard}
                >
                    <X aria-hidden />
                    {t('findClear')} · {t('findLocation')}
                </button>
            ) : (
                <Dialog
                    open={open}
                    onOpenChange={(next) => (next ? setOpen(true) : dismiss())}
                >
                    <DialogTrigger asChild>
                        <button
                            type="button"
                            className="find-locate"
                            id="find-locate"
                            data-test="find-locate"
                        >
                            <LocateFixed aria-hidden />
                            {t('findLocate')}
                        </button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>{t('findLocate')}</DialogTitle>
                        <DialogDescription>
                            {t('findWhy')} {t('jobsRound')}
                        </DialogDescription>
                        <DialogFooter className="flex-wrap">
                            <DialogClose asChild>
                                <Button variant="outline" type="button">
                                    {t('cancel')}
                                </Button>
                            </DialogClose>
                            <Button
                                type="button"
                                disabled={waiting}
                                aria-busy={waiting}
                                data-test="find-allow"
                                onClick={locate}
                            >
                                {t(waiting ? 'loading' : 'confirmAction')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
            {issue && issue.area === area && (
                <p
                    className="find-location-feedback"
                    data-test="find-location-error"
                    role="status"
                >
                    {t(issue.key)}{' '}
                    <button
                        type="button"
                        className="action-link"
                        onClick={() => {
                            report(null);
                            document.getElementById('find-area')?.focus();
                        }}
                    >
                        {t('findManual')}
                    </button>
                </p>
            )}
        </>
    );
}
