import { ChevronDown, Globe2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useLanguage } from '@/hooks/use-language';
import { isLocale, languages } from '@/lib/translations';

export default function LanguageSwitcher({
    className,
    compact = false,
}: {
    compact?: boolean;
    className?: string;
}) {
    const { locale, changeLanguage, t } = useLanguage();
    const current = languages[locale];
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    className={className}
                    type="button"
                    data-testid="language-switcher"
                    aria-label={
                        t('language') +
                        ', ' +
                        current.native +
                        (compact ? ' · ' + locale.toUpperCase() : '')
                    }
                    title={t('chooseLanguage')}
                >
                    <Globe2 className="size-[18px]" aria-hidden="true" />
                    <span
                        lang={locale}
                        className={compact ? 'sr-only' : undefined}
                    >
                        {current.native}
                    </span>
                    {compact && (
                        <span aria-hidden="true">{locale.toUpperCase()}</span>
                    )}
                    <ChevronDown
                        aria-hidden="true"
                        className="size-3.5 max-[400px]:hidden"
                    />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                sideOffset={6}
                collisionPadding={10}
                className="w-52 max-w-[calc(100vw-1.25rem)] p-1.5"
                aria-label={t('chooseLanguage')}
            >
                <DropdownMenuRadioGroup
                    value={locale}
                    onValueChange={(next) => {
                        if (isLocale(next)) changeLanguage(next);
                    }}
                >
                    {Object.entries(languages).map(([code, language]) => (
                        <DropdownMenuRadioItem
                            value={code}
                            key={code}
                            lang={code}
                            data-locale={code}
                            className="min-h-11 cursor-pointer rounded-md text-base focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset data-[state=checked]:bg-secondary data-[state=checked]:font-semibold"
                        >
                            {language.native}
                        </DropdownMenuRadioItem>
                    ))}
                </DropdownMenuRadioGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
