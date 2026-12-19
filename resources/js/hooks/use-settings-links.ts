import { Palette, ShieldCheck, UserRound } from 'lucide-react';
import { useLanguage } from '@/hooks/use-language';
import { edit as appearance } from '@/routes/appearance';
import { edit as profile } from '@/routes/profile';
import { edit as security } from '@/routes/security';

export function useSettingsLinks() {
    const { t } = useLanguage();
    return [
        {
            title: t('profile'),
            href: profile(),
            icon: UserRound,
            hint: t('profileHint'),
        },
        {
            title: t('security'),
            href: security(),
            icon: ShieldCheck,
            hint: t('securityHint'),
        },
        {
            title: t('appearance'),
            href: appearance(),
            icon: Palette,
            hint: t('themeHint'),
        },
    ];
}
