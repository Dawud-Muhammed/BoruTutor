import { Link } from '@inertiajs/react';
import { useLanguage } from '@/hooks/use-language';
import { cn } from '@/lib/utils';
import { show } from '@/routes/bookings';
import { Lesson } from './appointment';
import type { PreviewUnit } from './types';

export function selectable(row: PreviewUnit) {
    return !row.blocked && (!row.booking || !!row.renewal);
}

type Props = { unit: PreviewUnit; checked: boolean; onChange: () => void };

export function UnitChoice({ unit, checked, onChange }: Props) {
    const { t, format } = useLanguage();
    return (
        <div
            className={cn(
                'space-y-3 rounded-lg border p-[min(3vw,1rem)]',
                checked && 'border-link/50 bg-secondary/30',
            )}
        >
            <label className="flex min-h-11 flex-wrap items-center gap-2 font-semibold">
                <input
                    type="checkbox"
                    className="size-5 accent-primary"
                    data-test={'booking-unit-' + unit.unit}
                    checked={checked}
                    disabled={!selectable(unit)}
                    onChange={onChange}
                />
                {unit.total === 0
                    ? t('volunteer')
                    : t('bkUnit') + ' ' + format.number(unit.unit + 1)}{' '}
                · {format.etb(unit.total)}
            </label>
            {unit.sessions.map((lesson) => (
                <Lesson key={lesson.session} lesson={lesson} />
            ))}
            {unit.booking && (
                <Link
                    href={show.url(unit.booking)}
                    className="action-link block py-2"
                >
                    {t('bkDetails')} #{unit.booking.slice(0, 8)}
                </Link>
            )}
            {selectable(unit) && (
                <p
                    className={
                        unit.available
                            ? 'text-sm font-semibold text-success'
                            : 'text-sm text-destructive-foreground'
                    }
                >
                    {t(unit.available ? 'available' : 'bkUnavailable')}
                </p>
            )}
            {unit.blocked && <p className="text-sm">{t(unit.blocked)}</p>}
        </div>
    );
}
