import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import CropControls, { initialCrop } from '@/components/photo/crop-controls';
import type { Selection } from '@/components/photo/crop-controls';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import type { Locale } from '@/lib/translations';
import { draft } from '@/routes/owner/branding';

const slots = {
    logo: 'brandLogo',
    darkLogo: 'brandDarkLogo',
    favicon: 'brandIcon',
    hero: 'brandHero',
    darkHero: 'brandDarkHero',
} as const;

export default function BrandUpload({
    version,
    locale,
    onPending,
}: {
    version: number;
    locale: Locale;
    onPending: (value: boolean) => void;
}) {
    const { t, format } = useLanguage();
    const { errors } = usePage().props;
    const [slot, setSlot] = useState<keyof typeof slots>('logo');
    const [selection, setSelection] = useState<
        (Selection & { version: number }) | null
    >(null);
    const [crop, setCrop] = useState(initialCrop);
    const [saving, setSaving] = useState(false);
    const [invalid, setInvalid] = useState(false);
    const upload = useRef<HTMLInputElement>(null);
    const preview = useRef<HTMLImageElement | null>(null);
    const hero = slot === 'hero' || slot === 'darkHero';
    const minimum = hero ? 400 : slot === 'favicon' ? 32 : 80;
    const tooSmall =
        selection &&
        Math.round(
            (Math.min(selection.width / (hero ? 1.2 : 1), selection.height) *
                100) /
                crop.zoom,
        ) < minimum;
    const stale = selection && selection.version !== version;
    const warning = invalid
        ? 'brandInvalid'
        : tooSmall
          ? 'brandSmall'
          : stale
            ? 'contentStale'
            : null;
    useEffect(
        () => () => {
            if (preview.current) URL.revokeObjectURL(preview.current.src);
            preview.current = null;
        },
        [],
    );
    useEffect(() => {
        if (!selection) return;
        const warning = (e: BeforeUnloadEvent) => {
            if (document.documentElement.style.visibility !== 'hidden')
                e.preventDefault();
        };
        window.addEventListener('beforeunload', warning);
        const off = router.on('before', (e) => {
            if (
                e.detail.visit.method === 'get' &&
                !window.confirm(t('contentLeave'))
            )
                e.preventDefault();
        });
        return () => {
            off();
            window.removeEventListener('beforeunload', warning);
        };
    }, [selection, t]);
    function clear() {
        if (preview.current) URL.revokeObjectURL(preview.current.src);
        preview.current = null;
        if (upload.current) upload.current.value = '';
        setInvalid(false);
        setSelection(null);
        setCrop(initialCrop);
        onPending(false);
    }
    function choose(file?: File) {
        clear();
        if (!file) return;
        if (
            file.size > 2097152 ||
            !/^image\/(jpeg|png|webp)$/.test(file.type) ||
            !/^.+\.(jpe?g|png|webp)$/i.test(file.name)
        ) {
            setInvalid(true);
            return;
        }
        const image = new Image();
        preview.current = image;
        image.onload = () => {
            if (preview.current !== image) return;
            const { naturalWidth: width, naturalHeight: height } = image;
            if (width * height > 12000000 || Math.max(width, height) > 8192) {
                setInvalid(true);
                return;
            }
            setSelection({ url: image.src, width, height, file, version });
            onPending(true);
        };
        image.onerror = () => {
            if (preview.current === image) setInvalid(true);
        };
        image.src = URL.createObjectURL(file);
    }
    function save() {
        if (!selection || saving || warning) return;
        const { x, y, zoom } = crop;
        router.post(
            draft.url(),
            { slot, version, locale, asset: selection.file, x, y, zoom },
            {
                preserveState: true,
                preserveScroll: true,
                forceFormData: true,
                onStart: () => {
                    setSaving(true);
                },
                onSuccess: clear,
                onError: () => {
                    requestAnimationFrame(() => upload.current?.focus());
                },
                onFinish: () => setSaving(false),
            },
        );
    }
    return (
        <fieldset
            className="min-w-0 space-y-4"
            disabled={saving}
            aria-busy={saving}
        >
            <div className="grid min-w-0 gap-4 lg:grid-cols-2">
                <label className="min-w-0 space-y-2 font-semibold">
                    <span>{t('branding')}</span>
                    <select
                        name="slot"
                        className="workspace-input"
                        value={slot}
                        disabled={!!selection}
                        onChange={(e) =>
                            setSlot(e.target.value as keyof typeof slots)
                        }
                    >
                        {Object.entries(slots).map(([key, label]) => (
                            <option key={key} value={key}>
                                {t(label)}
                            </option>
                        ))}
                    </select>
                </label>
                <div className="min-w-0 space-y-2">
                    <label htmlFor="brand-asset" className="font-semibold">
                        {t('photoChoose')}
                    </label>
                    <input
                        id="brand-asset"
                        ref={upload}
                        name="asset"
                        data-test="brand-upload"
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        className="block min-h-11 w-full min-w-0 rounded-lg border p-2 text-sm file:me-2 file:font-semibold file:text-link"
                        aria-describedby="brand-format"
                        aria-invalid={!!warning || !!errors.brand}
                        onChange={(e) => choose(e.target.files?.[0])}
                    />
                </div>
            </div>
            <p id="brand-format" className="text-sm text-muted-foreground">
                {t('photoFormats')} ·{' '}
                {hero
                    ? '6∶5 ≥ 480 × 400 px'
                    : slot === 'favicon'
                      ? '1∶1 ≥ 32 × 32 px'
                      : '1∶1 ≥ 80 × 80 px'}
            </p>
            {selection && (
                <>
                    <p className="text-sm wrap-anywhere" role="status">
                        {t('contentUnsaved')} · <bdi>{selection.file.name}</bdi>{' '}
                        · {format.number(selection.width)} ×{' '}
                        {format.number(selection.height)} px ·{' '}
                        {format.number(Math.ceil(selection.file.size / 1024))}{' '}
                        KiB
                    </p>
                    <CropControls
                        branding={hero ? 'hero' : 'square'}
                        selection={selection}
                        crop={crop}
                        onChange={setCrop}
                        disabled={saving}
                    />
                </>
            )}
            {warning ? (
                <p role="alert" className="text-destructive-foreground">
                    {t(warning)}
                </p>
            ) : (
                <InputError field="brand" message={errors.brand} />
            )}
            {selection && (
                <div className="flex flex-wrap gap-2">
                    <Button
                        data-test="brand-save"
                        type="button"
                        onClick={save}
                        disabled={!!warning || saving}
                    >
                        {t(saving ? 'photoUploading' : 'contentSave')}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => {
                            clear();
                            upload.current?.focus();
                        }}
                    >
                        {t('cancel')}
                    </Button>
                </div>
            )}
        </fieldset>
    );
}
