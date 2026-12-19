import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import { useLanguage } from '@/hooks/use-language';

type Notice = 'offline' | 'expired' | 'wait' | 'failed';

function Feedback({ notice, message }: { notice: Notice; message?: string }) {
    const { t, translateError } = useLanguage();
    return message ? translateError(message) : t(notice);
}

export default function RequestFeedback() {
    useEffect(() => {
        const disconnect = () => {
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
            requestAnimationFrame(() => {
                const invalid = document.querySelector<HTMLElement>(
                    'input[aria-invalid="true"]',
                );
                if (invalid) {
                    invalid.focus();
                } else if (!document.querySelector('[role="alert"]')) {
                    const [message] = Object.values(event.detail.errors);
                    toast.error(
                        <Feedback
                            notice="failed"
                            message={
                                typeof message === 'string'
                                    ? message
                                    : undefined
                            }
                        />,
                    );
                }
            });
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
            validation();
            network();
            http();
            window.removeEventListener('offline', disconnect);
            window.removeEventListener('online', reconnect);
        };
    }, []);
    return null;
}
