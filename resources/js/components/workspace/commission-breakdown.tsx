import { useLanguage } from '@/hooks/use-language';
import type { LabelKey } from '@/types/workspace';

export const roundingLabels = {
    half_up: 'feeHalfUp',
    floor: 'feeFloor',
    ceiling: 'feeCeiling',
} as const;

type Terms = { rateBps: number; rounding: keyof typeof roundingLabels };
export type Policy = Terms & {
    id: number;
    reason: LabelKey;
    publishedAt: string;
    publisher: number;
};
export type Quote = Terms & {
    version: number;
    total: number;
    commission: number;
    net: number;
    review?: string;
};

export default function Calculation({ quote }: { quote: Quote }) {
    const { t, format } = useLanguage();
    const values = [
        ['total', 'feePayer'],
        ['commission', 'feePlatform'],
        ['net', 'feeTutor'],
    ] as const;
    return (
        <div className="space-y-3">
            <strong>
                {t('revision')} {format.number(quote.version)} ·{' '}
                <bdi>{format.percent(quote.rateBps / 10000)}</bdi> ·{' '}
                {t(roundingLabels[quote.rounding])}
            </strong>
            <p>{t('feeBasis')}</p>
            <dl className="divide-y rounded-lg border bg-card px-[min(3vw,1rem)]">
                {values.map(([key, label]) => (
                    <div
                        key={key}
                        className="group flex flex-wrap items-baseline justify-between gap-x-2 py-3"
                    >
                        <dt>{t(label)}</dt>
                        <dd
                            className="font-semibold tabular-nums group-last:text-lg"
                            data-test={'fee-' + key}
                            data-santim={quote[key]}
                        >
                            <bdi>{format.etb(quote[key])}</bdi>
                        </dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}
