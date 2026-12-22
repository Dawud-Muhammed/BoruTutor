import { RotateCw, Undo2 } from 'lucide-react';
import { useRef } from 'react';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';

export const initialCrop = { zoom: 100, x: 0, y: 0, rotation: 0 };
export type Crop = typeof initialCrop;
export type Selection = {
    url: string;
    file: File;
    width: number;
    height: number;
};

function pan(value: number, movement: number, overflow: number) {
    if (!overflow) return 0;
    return Math.min(
        100,
        Math.max(-100, Math.round(value - (movement * 200) / overflow)),
    );
}

export default function CropControls({
    selection,
    crop,
    onChange,
    disabled,
    branding,
}: {
    selection: Selection;
    crop: Crop;
    onChange: (value: Crop) => void;
    disabled: boolean;
    branding?: 'square' | 'hero';
}) {
    const { t, format } = useLanguage();
    const drag = useRef<{ x: number; y: number; start: Crop } | null>(null);
    const { width, height } = selection;
    const { x, y, zoom, rotation } = crop;
    const ratio = branding === 'hero' ? 6 / 5 : 1;
    const side = Math.max(
        1,
        Math.round((Math.min(width, height * ratio) * 100) / zoom),
    );
    const rotated = rotation % 180 !== 0;
    const horizontal = (rotated ? height : width) / side - 1;
    const vertical = ((rotated ? width : height) * ratio) / side - 1;
    const sliders = [
        { key: 'zoom', title: t('photoZoom'), enabled: true },
        { key: 'x', title: t('photoHorizontal'), enabled: horizontal > 0 },
        { key: 'y', title: t('photoVertical'), enabled: vertical > 0 },
    ] as const;

    return (
        <div className="flex flex-wrap items-center justify-center gap-6">
            <div
                data-test="photo-preview"
                className={
                    'relative w-full max-w-[240px] min-w-0 touch-none overflow-hidden bg-white ring-2 ring-input ring-offset-4 ring-offset-card select-none ' +
                    (branding ? 'rounded-md' : 'rounded-full')
                }
                style={{
                    aspectRatio: ratio,
                    cursor: disabled ? 'auto' : 'grab',
                }}
                onPointerDown={(event) => {
                    if (disabled || !event.isPrimary || event.button !== 0)
                        return;
                    event.currentTarget.setPointerCapture(event.pointerId);
                    drag.current = {
                        x: event.clientX,
                        y: event.clientY,
                        start: crop,
                    };
                }}
                onPointerMove={(event) => {
                    const origin = drag.current;
                    if (
                        !origin ||
                        disabled ||
                        !event.currentTarget.hasPointerCapture(event.pointerId)
                    )
                        return;
                    const size =
                        event.currentTarget.getBoundingClientRect().width;
                    onChange({
                        ...origin.start,
                        x: pan(
                            origin.start.x,
                            event.clientX - origin.x,
                            horizontal * size,
                        ),
                        y: pan(
                            origin.start.y,
                            event.clientY - origin.y,
                            (vertical * size) / ratio,
                        ),
                    });
                }}
                onLostPointerCapture={() => {
                    drag.current = null;
                }}
            >
                <img
                    src={selection.url}
                    alt={t(branding ? 'brandPreview' : 'photoPreview')}
                    draggable={false}
                    className="pointer-events-none absolute max-w-none"
                    style={{
                        width: (100 * width) / side + '%',
                        left: 50 - (horizontal * x) / 2 + '%',
                        top: 50 - (vertical * y) / 2 + '%',
                        transform:
                            'translate(-50%, -50%) rotate(' + rotation + 'deg)',
                    }}
                />
            </div>
            <div className="min-w-0 flex-1 basis-52 space-y-3 rounded-xl bg-muted p-[min(3vw,1rem)]">
                <p
                    id="photo-controls-hint"
                    className="text-sm text-muted-foreground"
                >
                    {t(branding ? 'brandCrop' : 'photoCropHint')}
                </p>
                {sliders.map(({ key, title, enabled }) => (
                    <div key={key}>
                        <label
                            htmlFor={'photo-' + key}
                            className="flex flex-wrap justify-between gap-1 text-sm font-semibold"
                        >
                            {title}
                            <bdi aria-hidden>
                                {key === 'zoom'
                                    ? format.percent(zoom / 100)
                                    : format.number(crop[key])}
                            </bdi>
                        </label>
                        <input
                            id={'photo-' + key}
                            type="range"
                            aria-describedby="photo-controls-hint"
                            aria-valuetext={
                                key === 'zoom'
                                    ? format.percent(zoom / 100)
                                    : format.number(enabled ? crop[key] : 0)
                            }
                            disabled={!enabled || disabled}
                            min={key === 'zoom' ? 100 : -100}
                            max={key === 'zoom' ? 400 : 100}
                            value={enabled ? crop[key] : 0}
                            className="block h-11 w-full min-w-0 accent-primary disabled:opacity-60"
                            onChange={(event) =>
                                onChange({
                                    ...crop,
                                    [key]: event.target.valueAsNumber,
                                })
                            }
                        />
                    </div>
                ))}
                <div className="flex flex-wrap gap-2">
                    {!branding && (
                        <Button
                            type="button"
                            disabled={disabled}
                            variant="outline"
                            data-test="photo-rotate"
                            onClick={() =>
                                onChange({
                                    ...crop,
                                    rotation: (rotation + 90) % 360,
                                    x: -y,
                                    y: x,
                                })
                            }
                        >
                            <RotateCw aria-hidden />
                            {t('photoRotate')}
                        </Button>
                    )}
                    <Button
                        type="button"
                        disabled={disabled}
                        variant="ghost"
                        data-test="photo-reset"
                        onClick={() => onChange(initialCrop)}
                    >
                        <Undo2 aria-hidden />
                        {t('photoReset')}
                    </Button>
                </div>
            </div>
        </div>
    );
}
