import { Expand } from 'lucide-react';
import { useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogTitle,
    DialogDescription,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useLanguage } from '@/hooks/use-language';
import type { TutorSummary } from '@/types/discovery';
import type { LabelKey } from '@/types/workspace';
import terrain from './terrain.json';

// Local Natural Earth extract at 10 drawing units per kilometre (see README).
// Anchors identify broad neighbourhoods. The client never receives tutor points.
const areas: [LabelKey, number, number][] = [
    ['areaBahirDar', 10, -7],
    ['areaAirport', -61, -21],
    ['areaStadium', -1, 10],
    ['areaUniversity', 24, 20],
];
type Props = {
    area?: string;
    radius: number;
    tutors: TutorSummary[];
    onArea: (value: string) => void;
};

export default function DiscoveryMap({ area, radius, tutors, onArea }: Props) {
    const { t, format } = useLanguage();
    const [open, setOpen] = useState(false);
    const selected = areas.find(([key]) => key === area);
    const counts = areas.map(
        ([key]) => tutors.filter((tutor) => tutor.place === key).length,
    );
    const height = selected ? Math.max(126, radius * 22) : 126;
    const cx = height > 130 ? (selected?.[1] ?? 0) : -12;
    const cy = height > 130 ? (selected?.[2] ?? 0) : 0;
    const scale = height / 126;
    function drawing() {
        return (
            <div className="relative overflow-hidden rounded-xl border bg-[#e2edd7] text-[#153769] dark:bg-[#243e34] dark:text-white">
                <svg
                    aria-hidden="true"
                    viewBox={[
                        cx - height * 0.84,
                        cy - height / 2,
                        height * 1.68,
                        height,
                    ].join(' ')}
                    className="w-full"
                >
                    <path
                        d={terrain.lake}
                        className="fill-[#aad8fb] dark:fill-[#265c87]"
                    />
                    <path
                        d={terrain.river}
                        fill="none"
                        className="stroke-[#aad8fb] dark:stroke-[#265c87]"
                        strokeWidth={3}
                    />
                    <path
                        d={terrain.roads}
                        fill="none"
                        stroke="#fff"
                        strokeLinejoin="round"
                        strokeWidth={2.8}
                    />
                    <path
                        d={terrain.roads}
                        fill="none"
                        stroke="#efbc70"
                        strokeWidth={1.3}
                    />
                    {selected && (
                        <circle
                            cx={selected[1]}
                            cy={selected[2]}
                            r={radius * 10}
                            fill="#1455ff"
                            fillOpacity=".1"
                            className="stroke-link"
                            strokeWidth={scale}
                            strokeDasharray={3 * scale}
                        />
                    )}
                    <text
                        x={cx + scale * 26}
                        y={cy - scale * 37}
                        fill="currentColor"
                        textAnchor="middle"
                        fontSize={scale * 10}
                        fontWeight={600}
                    >
                        {t('mapLake')}
                    </text>
                    {areas.map(([key, x, y], i) => {
                        if (height > 180 && key !== area && !counts[i])
                            return null;
                        const dx =
                            height > 180 ? cx + scale * (i * 24 - 36) : x;
                        const dy = height > 180 ? cy + scale * 27 : y;
                        return (
                            <g key={key}>
                                {height > 180 && (
                                    <line
                                        x1={dx}
                                        y1={dy}
                                        x2={x}
                                        y2={y}
                                        stroke="currentColor"
                                        strokeWidth={scale / 2}
                                    />
                                )}
                                <circle
                                    cx={dx}
                                    cy={dy}
                                    r={(counts[i] ? 7 : 4) * scale}
                                    fill={key === area ? '#b83e1b' : '#1455ff'}
                                    stroke="white"
                                    strokeWidth={1.6 * scale}
                                />
                                {!!counts[i] && (
                                    <text
                                        x={dx}
                                        y={dy + 3 * scale}
                                        textAnchor="middle"
                                        fontSize={scale * 9}
                                        fontWeight="bold"
                                        fill="white"
                                    >
                                        {format.number(counts[i])}
                                    </text>
                                )}
                            </g>
                        );
                    })}
                </svg>
                <span
                    className="absolute inset-x-0 bottom-0 bg-card/95 px-2 py-0.5 text-center text-xs text-foreground"
                    dir="ltr"
                >
                    Natural Earth · GeoNames
                </span>
            </div>
        );
    }
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger
                type="button"
                data-test="map-expand"
                className="relative block w-full rounded-xl focus-visible:ring-2 focus-visible:ring-ring"
            >
                {drawing()}
                <span className="absolute top-1 left-1 inline-flex max-w-[95%] items-center gap-1 rounded-md border bg-card px-2 py-1 text-sm font-semibold text-link shadow-sm">
                    <Expand aria-hidden className="size-4 shrink-0" />
                    {t('mapExpand')}
                </span>
                <span className="sr-only">
                    {t('mapLocal')}{' '}
                    {format.number(counts.reduce((a, b) => a + b, 0))}
                </span>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto wrap-anywhere sm:max-w-xl">
                <DialogTitle className="pr-6">{t('mapLocal')}</DialogTitle>
                <DialogDescription>{t('mapHint')}</DialogDescription>
                {drawing()}
                <div className="grid min-w-0 gap-2 sm:grid-cols-2">
                    {areas.map(([key], i) => (
                        <button
                            key={key}
                            type="button"
                            data-test={'map-' + key}
                            aria-pressed={key === area}
                            className="flex min-h-11 min-w-0 items-center justify-between gap-1 rounded-lg border px-2 py-1 text-start font-medium hover:bg-secondary aria-pressed:border-link aria-pressed:text-link"
                            onClick={() => {
                                setOpen(false);
                                onArea(key);
                            }}
                        >
                            {t(key)}
                            {key === area
                                ? ' · ' +
                                  format.number(radius) +
                                  ' ' +
                                  t('findKm')
                                : ''}
                            <span className="rounded-full bg-secondary px-2 text-secondary-foreground">
                                {format.number(counts[i])}
                            </span>
                        </button>
                    ))}
                </div>
            </DialogContent>
        </Dialog>
    );
}
