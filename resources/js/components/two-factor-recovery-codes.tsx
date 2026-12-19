import { Form, useHttp } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import SubmitButton from '@/components/shared/submit-button';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useLanguage } from '@/hooks/use-language';
import { recoveryCodes, regenerateRecoveryCodes } from '@/routes/two-factor';

export default function TwoFactorRecoveryCodes() {
    const { t } = useLanguage();
    const [visible, setVisible] = useState(false);
    const [failed, setFailed] = useState(false);
    const { submit, processing, response } = useHttp<
        Record<string, never>,
        string[]
    >();
    async function load() {
        setFailed(false);
        setVisible(false);
        try {
            await submit(recoveryCodes());
            setVisible(true);
        } catch {
            setFailed(true);
        }
    }
    return (
        <div className="space-y-3 border-t pt-5">
            <h3 className="font-semibold">{t('backupCodes')}</h3>
            <p className="text-sm text-muted-foreground">{t('backupStore')}</p>
            <Button
                variant="secondary"
                disabled={processing}
                onClick={() => (visible ? setVisible(false) : void load())}
                aria-expanded={visible}
            >
                {processing && <Spinner />}
                {visible ? t('hideCodes') : t('viewCodes')}
            </Button>
            <InputError message={failed ? t('failed') : undefined} />
            {visible && response && (
                <>
                    <ul className="grid grid-cols-1 gap-2 rounded-lg bg-muted p-4 font-mono text-sm sm:grid-cols-2">
                        {response.map((code, index) => (
                            <li key={index}>{code}</li>
                        ))}
                    </ul>
                    <Form
                        action={regenerateRecoveryCodes()}
                        disableWhileProcessing
                        onSuccess={load}
                        options={{ preserveScroll: true }}
                    >
                        <SubmitButton variant="outline">
                            {t('regenerate')}
                        </SubmitButton>
                    </Form>
                </>
            )}
        </div>
    );
}
