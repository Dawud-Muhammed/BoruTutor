import { minimum, byteLimit } from '@/lib/localization.json';
import { Circle, CircleCheck } from 'lucide-react';
import { useLanguage } from '@/hooks/use-language';
import { cn } from '@/lib/utils';

const levels = [
    'passwordStrength',
    'passwordWeak',
    'passwordGood',
    'passwordStrong',
    'passwordVeryStrong',
] as const;

export function passwordFeedback(password: string, confirmation: string) {
    // Count Unicode code points like Laravel's mb_strlen, independently of the bcrypt byte limit.
    const length = Array.from(password).length;
    const checks = [
        ['passwordMinimum', length >= minimum],
        ['passwordUpper', /\p{Lu}/u.test(password)],
        ['passwordLower', /\p{Ll}/u.test(password)],
        ['passwordNumber', /\p{N}/u.test(password)],
        ['passwordSymbol', /[\p{P}\p{S}]/u.test(password)],
    ] as const;
    const invalidSize =
        new TextEncoder().encode(password).length > byteLimit ||
        password.includes('\0');
    let level = length ? 1 : 0;
    if (!invalidSize && checks.every(([, met]) => met)) {
        const unique = new Set(password).size;
        level = 2;
        if (length >= 12 && unique >= 8) level = 3;
        if (length >= 16 && unique >= 10) level = 4;
    }
    return {
        checks,
        level,
        invalidSize,
        match: confirmation ? password === confirmation : null,
    };
}

export default function PasswordStrength({
    checks,
    level,
    invalidSize,
}: ReturnType<typeof passwordFeedback>) {
    const { t } = useLanguage();
    return (
        <div className="grid gap-1.5">
            <div className="flex items-center gap-3">
                <div className="flex flex-1 gap-1" aria-hidden="true">
                    {[1, 2, 3, 4].map((step) => (
                        <span
                            key={step}
                            className={cn(
                                'h-1 flex-1 rounded-full bg-border transition-colors',
                                step <= level &&
                                    (level === 1
                                        ? 'bg-destructive-foreground'
                                        : 'bg-link'),
                            )}
                        />
                    ))}
                </div>
                <span
                    role="status"
                    className={cn('font-medium', level > 1 && 'text-link')}
                >
                    {level > 0 && (
                        <span className="sr-only">
                            {t('passwordStrength')}{' '}
                        </span>
                    )}
                    {t(levels[level])}
                </span>
            </div>
            <ul className="flex flex-wrap gap-x-3 gap-y-1">
                {checks.map(([label, met]) => {
                    const Icon = met ? CircleCheck : Circle;
                    return (
                        <li
                            key={label}
                            className={cn(
                                'flex items-center gap-1',
                                met && 'text-link',
                            )}
                        >
                            <Icon aria-hidden="true" className="size-3.5" />
                            {label === 'passwordMinimum'
                                ? t(label, { min: minimum })
                                : t(label)}
                            <span className="sr-only">
                                {' '}
                                {t(
                                    met
                                        ? 'requirementMet'
                                        : 'requirementMissing',
                                )}
                            </span>
                        </li>
                    );
                })}
            </ul>
            {invalidSize && (
                <p role="status" className="text-destructive-foreground">
                    {t('passwordLimit')}
                </p>
            )}
        </div>
    );
}
