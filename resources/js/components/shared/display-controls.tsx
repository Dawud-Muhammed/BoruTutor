import { Accessibility, Monitor, Moon, Sun, RotateCcw } from 'lucide-react';
import WrappingSelect from '@/components/shared/wrapping-select';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    defaults,
    options,
    sizes,
    useAppearance,
} from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import { calendars } from '@/lib/calendar';

const themes = { light: Sun, dark: Moon, system: Monitor };
const modes = ['light', 'dark', 'system'] as const;

export function CalendarSwitcher() {
    const { preferences, change } = useAppearance();
    const { t } = useLanguage();
    return (
        <label className="flex flex-wrap items-center justify-between gap-2 font-semibold">
            {t('calendarPreference')}
            <WrappingSelect
                name="calendar"
                label={t(preferences.calendar)}
                value={preferences.calendar}
                onChange={(event) => {
                    const calendar = calendars.find(
                        (code) => code === event.target.value,
                    );
                    if (calendar) change({ calendar });
                }}
            >
                {calendars.map((calendar) => (
                    <option key={calendar} value={calendar}>
                        {t(calendar)}
                    </option>
                ))}
            </WrappingSelect>
        </label>
    );
}

export function ThemeSwitcher({
    expanded = false,
    inline = false,
}: {
    expanded?: boolean;
    inline?: boolean;
}) {
    const { appearance, updateAppearance } = useAppearance();
    const { t } = useLanguage();
    const Current = themes[appearance];
    if (inline)
        return (
            <div
                role="group"
                aria-label={t('appearance')}
                className="flex flex-wrap gap-2"
            >
                {modes.map((mode) => {
                    const Icon = themes[mode];
                    return (
                        <Button
                            type="button"
                            key={mode}
                            variant={
                                appearance === mode ? 'default' : 'outline'
                            }
                            aria-pressed={appearance === mode}
                            onClick={() => updateAppearance(mode)}
                        >
                            <Icon aria-hidden />
                            {t(mode)}
                        </Button>
                    );
                })}
            </div>
        );
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size={expanded ? 'default' : 'icon'}
                    className={
                        expanded ? 'w-full justify-start' : 'display-trigger'
                    }
                    data-testid="theme-switcher"
                    title={t('changeTheme')}
                    aria-label={t('changeTheme') + ', ' + t(appearance)}
                >
                    <Current aria-hidden className="size-5" />
                    {expanded && t(appearance)}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                aria-label={t('appearance')}
                align="end"
                collisionPadding={10}
                className="w-48 max-w-[calc(100vw-20px)] p-1"
            >
                <DropdownMenuRadioGroup
                    value={appearance}
                    onValueChange={(value) => {
                        const next = modes.find((mode) => mode === value);
                        if (next) updateAppearance(next);
                    }}
                >
                    {modes.map((mode) => {
                        const Icon = themes[mode];
                        return (
                            <DropdownMenuRadioItem
                                key={mode}
                                value={mode}
                                data-theme={mode}
                                className="min-h-11 gap-3 text-base data-[state=checked]:bg-secondary"
                            >
                                <Icon aria-hidden />
                                {t(mode)}
                            </DropdownMenuRadioItem>
                        );
                    })}
                </DropdownMenuRadioGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export function ReadingControls({ dialog = false }: { dialog?: boolean } = {}) {
    const { preferences, change, failed, saved, saving } = useAppearance();
    const { t, format } = useLanguage();
    return (
        <div className="grid min-w-0 gap-3">
            {dialog && <CalendarSwitcher />}
            <label className="flex flex-wrap items-center justify-between gap-2 font-semibold">
                {t('textSize')}
                <select
                    name="textSize"
                    value={preferences.textSize}
                    className="min-h-11 max-w-full rounded-md border border-input bg-card px-3"
                    onChange={(event) => {
                        const textSize = sizes.find(
                            (size) => size === Number(event.target.value),
                        );
                        if (textSize) change({ textSize });
                    }}
                >
                    {sizes.map((size) => (
                        <option key={size} value={size}>
                            {format.percent(size / 100)}
                        </option>
                    ))}
                </select>
            </label>
            <fieldset className="min-w-0 divide-y">
                <legend className="sr-only">{t('displaySettings')}</legend>
                {options.map((key) => (
                    <label
                        key={key}
                        className="motion-select flex min-h-12 cursor-pointer items-center gap-3 px-2 py-2 hover:bg-muted has-checked:bg-secondary"
                    >
                        <input
                            type="checkbox"
                            name={key}
                            className="size-5 shrink-0 accent-primary"
                            checked={preferences[key]}
                            onChange={(event) =>
                                change({ [key]: event.target.checked })
                            }
                        />
                        {t(key)}
                    </label>
                ))}
            </fieldset>
            {dialog && (
                <span role="status" className="sr-only">
                    {saved ? t('preferencesSaved') : ''}
                </span>
            )}
            {dialog && failed && (
                <p role="alert" className="text-destructive-foreground">
                    {t('preferencesError')}
                </p>
            )}
            <Button
                type="button"
                data-testid="reset-preferences"
                variant="outline"
                aria-busy={saving}
                onClick={() => change(defaults)}
            >
                <RotateCcw aria-hidden />
                {t('resetPreferences')}
            </Button>
        </div>
    );
}

export function AccessibilityButton({
    expanded = false,
}: {
    expanded?: boolean;
}) {
    const { t } = useLanguage();
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size={expanded ? 'default' : 'icon'}
                    className={
                        expanded ? 'w-full justify-start' : 'display-trigger'
                    }
                    data-testid="accessibility"
                    title={t('showControls')}
                    aria-label={t('accessibility')}
                >
                    <Accessibility aria-hidden className="size-5" />
                    {expanded && t('accessibility')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('displaySettings')}</DialogTitle>
                <DialogDescription>{t('preferencesPrivate')}</DialogDescription>
                <ReadingControls dialog />
            </DialogContent>
        </Dialog>
    );
}
