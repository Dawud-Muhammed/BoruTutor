import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';

export function Timestamp({
    value,
    dateOnly = false,
}: {
    value: string;
    dateOnly?: boolean;
}) {
    const {
        preferences: { calendar },
    } = useAppearance();
    const { format, t } = useLanguage();
    return (
        <time dateTime={value}>
            {format.date(value, calendar, t)} ({t(calendar)})
            {!dateOnly && <> · {format.time(value)}</>}
        </time>
    );
}
