import { usePage } from '@inertiajs/react';
import { Palette, ShieldCheck, UserRound } from 'lucide-react';
import { useLanguage } from '@/hooks/use-language';
import { edit as appearance } from '@/routes/appearance';
import { edit as profile } from '@/routes/profile';
import { edit as security } from '@/routes/security';

export function useSettingsLinks() {
    const { t } = useLanguage();
    const { workspace } = usePage().props;
    return [
        {
            key: 'profile',
            title: t('profile'),
            href: profile(),
            icon: UserRound,
            hint: t('profileHint'),
        },
        {
            key: 'security',
            title: t('security'),
            href: security(),
            icon: ShieldCheck,
            hint: t('securityHint'),
        },
        {
            key: 'appearance',
            title: t('appearance'),
            href: appearance(),
            icon: Palette,
            hint: t('themeHint'),
        },
    ].filter(
        (item) => !workspace || workspace.ready || item.key === 'security',
    );
}
