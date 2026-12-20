import { useLanguage } from '@/hooks/use-language';
import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import type { FlashToast } from '@/types/ui';

export function useFlashToast(): void {
    useEffect(() => {
        return router.on('flash', (event) => {
            const flash = (event as CustomEvent).detail?.flash;
            const data = flash?.toast as FlashToast | undefined;

            if (!data) {
                return;
            }

            toast[data.type](<Notice message={data.message} />);
        });
    }, []);
}

function Notice({ message }: Pick<FlashToast, 'message'>) {
    const { locale } = useLanguage();
    return message[locale];
}
