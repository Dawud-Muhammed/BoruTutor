import { languages, timeZone, keys } from './localization.json';

export { languages };
export type Locale = keyof typeof languages;
export type Variants = Record<Locale, string>;
type Schema = typeof keys;
export type MessageKey = keyof Schema;
export type Catalog = {
    locale: Locale;
    messages: Partial<Record<MessageKey, string>>;
};
export type Translate = <K extends MessageKey>(
    key: K,
    ...args: Schema[K] extends null ? [] : [Schema[K]]
) => string;

export function isLocale(value: unknown): value is Locale {
    return typeof value === 'string' && Object.hasOwn(languages, value);
}

const interfaceKeys = Object.keys(keys) as MessageKey[];

export function isCompleteCatalog(value: Catalog | null): value is Catalog {
    const messages = value?.messages;
    return (
        isLocale(value?.locale) &&
        !!messages &&
        interfaceKeys.every((key) => {
            const line = messages[key];
            return typeof line === 'string' && line.trim().length > 0;
        })
    );
}

const formats = new Map<Locale, ReturnType<typeof createFormatters>>();
export function regional(locale: Locale) {
    const cached = formats.get(locale);
    if (cached) return cached;
    const result = createFormatters(locale);
    formats.set(locale, result);
    return result;
}

function createFormatters(locale: Locale) {
    const region = languages[locale].region;
    const supported = Intl.DateTimeFormat.supportedLocalesOf(region).length > 0;
    const dateLocale = supported ? region : 'en-GB';
    const numeric = Intl.NumberFormat.supportedLocalesOf(region).length
        ? region
        : 'en-GB';
    const numbers = new Intl.NumberFormat(numeric);
    const plurals = new Intl.PluralRules(
        Intl.PluralRules.supportedLocalesOf(region).length ? region : 'en-GB',
    );
    const dates = new Intl.DateTimeFormat(dateLocale, {
        timeZone,
        calendar: 'gregory',
        dateStyle: supported ? 'medium' : 'short',
    });
    const times = new Intl.DateTimeFormat(dateLocale, {
        timeZone,
        timeStyle: 'short',
        hourCycle: 'h23',
    });
    const percent = new Intl.NumberFormat(numeric, {
        style: 'percent',
        maximumFractionDigits: 2,
    });
    const etb = new Intl.NumberFormat(numeric, {
        style: 'currency',
        currency: 'ETB',
        currencyDisplay: 'code',
    });
    const relative = Intl.RelativeTimeFormat.supportedLocalesOf(region).length
        ? new Intl.RelativeTimeFormat(region, { numeric: 'auto' })
        : null;
    return {
        number: (value: number) => numbers.format(value),
        percent: (value: number) => percent.format(value),
        etb: (minorUnits: number) => {
            if (!Number.isSafeInteger(minorUnits))
                throw new RangeError('Expected integer santim');
            // Supply the exact decimal string to Intl, including the last santim.
            const digits = Math.abs(minorUnits).toString().padStart(3, '0');
            const amount =
                (minorUnits < 0 ? '-' : '') +
                digits.slice(0, -2) +
                '.' +
                digits.slice(-2);
            return etb.format(amount as Intl.StringNumericLiteral);
        },
        date: (value: string | Date) => dates.format(new Date(value)),
        time: (value: string | Date) => times.format(new Date(value)),
        relative: (when: Date, now = new Date()) => {
            if (!relative) return dates.format(when);
            const seconds = (when.getTime() - now.getTime()) / 1000;
            const [size, unit] =
                Math.abs(seconds) >= 86400
                    ? ([86400, 'day'] as const)
                    : Math.abs(seconds) >= 3600
                      ? ([3600, 'hour'] as const)
                      : Math.abs(seconds) >= 60
                        ? ([60, 'minute'] as const)
                        : ([1, 'second'] as const);
            return relative.format(Math.round(seconds / size), unit);
        },
        plural: (count: number) => plurals.select(count),
    };
}

export function translator(
    catalog: Catalog,
    format: ReturnType<typeof regional>,
): Translate {
    return (
        key: MessageKey,
        values?: Record<string, string | number> | null,
    ) => {
        const template = catalog.messages[key];
        if (!template) {
            if (import.meta.env.DEV)
                console.warn(
                    'Missing interface translation',
                    catalog.locale,
                    key,
                );
            return catalog.messages.failed ?? 'BoruTutor';
        }
        if (!values) return template;
        const [one, other] = template.split('|');
        const selected =
            typeof values.count === 'number' &&
            format.plural(values.count) !== 'one'
                ? (other ?? one)
                : one;
        return selected.replace(/:(\w+)/g, (_, name: string) => {
            const value = values[name];
            return typeof value === 'number'
                ? format.number(value)
                : (value ?? '');
        });
    };
}
