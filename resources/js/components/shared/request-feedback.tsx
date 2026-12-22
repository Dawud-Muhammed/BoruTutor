import { router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import { FieldError } from '@/components/input-error';
import { useLanguage } from '@/hooks/use-language';

type Notice = 'offline' | 'expired' | 'wait' | 'failed';

function Feedback({
    notice,
    message,
    field,
}: {
    notice: Notice;
    message?: string;
    field?: string;
}) {
    const { t } = useLanguage();
    return message ? <FieldError message={message} field={field} /> : t(notice);
}

export default function RequestFeedback() {
    const inlineConnection = usePage().component === 'messages/index';
    useEffect(() => {
        let activeForm: HTMLFormElement | null = null;
        let pending = 0;
        const capture = (event: SubmitEvent) => {
            cancelAnimationFrame(pending);
            activeForm =
                event.target instanceof HTMLFormElement ? event.target : null;
        };
        document.addEventListener('submit', capture, true);
        const disconnect = () => {
            // Messages already announces disconnection in the workspace.
            // A second, floating notice would cover the composer.
            if (inlineConnection && !navigator.onLine) return;
            toast.error(<Feedback notice="offline" />, { id: 'network' });
        };
        const reconnect = () => {
            toast.dismiss('network');
        };
        if (!navigator.onLine) disconnect();
        window.addEventListener('offline', disconnect);
        window.addEventListener('online', reconnect);
        const network = router.on('networkError', (event) => {
            event.preventDefault();
            disconnect();
        });
        const validation = router.on('error', (event) => {
            // Inertia can redirect a refused request to a different form.
            cancelAnimationFrame(pending);
            const submitted = activeForm;
            activeForm = null;
            let attempts = 0;
            // Inertia emits error before React applies aria-invalid and removes inert.
            const focusError = () => {
                const scope = submitted?.isConnected
                    ? submitted
                    : (document.querySelector(
                          '[role=dialog][data-state=open]',
                      ) ?? document);
                const invalid = scope.querySelector<HTMLElement>(
                    ':is(input, select, textarea, fieldset[tabindex])[aria-invalid="true"]:not(:disabled)',
                );
                if (
                    (!invalid || invalid.closest('[inert]')) &&
                    attempts++ < 10
                ) {
                    pending = requestAnimationFrame(focusError);
                    return;
                }
                if (invalid) {
                    invalid.focus();
                } else if (!document.querySelector('[role="alert"]')) {
                    const [field, message] =
                        Object.entries(event.detail.errors)[0] ?? [];
                    toast.error(
                        <Feedback
                            notice="failed"
                            field={field}
                            message={
                                typeof message === 'string'
                                    ? message
                                    : undefined
                            }
                        />,
                    );
                }
            };
            pending = requestAnimationFrame(focusError);
        });
        const http = router.on('httpException', (event) => {
            event.preventDefault();
            const { status } = event.detail.response;
            const notice =
                status === 419 || status === 401
                    ? 'expired'
                    : status === 429
                      ? 'wait'
                      : 'failed';
            toast.error(<Feedback notice={notice} />);
        });
        return () => {
            cancelAnimationFrame(pending);
            document.removeEventListener('submit', capture, true);
            validation();
            network();
            http();
            window.removeEventListener('offline', disconnect);
            window.removeEventListener('online', reconnect);
        };
    }, [inlineConnection]);
    return null;
}
