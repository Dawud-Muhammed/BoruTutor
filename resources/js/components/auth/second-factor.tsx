import { useFormContext } from '@inertiajs/react';
import { useState } from 'react';
import CodeField from '@/components/auth/code-field';
import { FormField } from '@/components/shared/form-field';
import { useLanguage } from '@/hooks/use-language';

export default function SecondFactor({
    optional = false,
}: {
    optional?: boolean;
}) {
    const { t } = useLanguage();
    const [backup, setBackup] = useState(false);
    const form = useFormContext();
    const label = optional ? ' (' + t('ifEnabled') + ')' : '';
    return (
        <div className="grid gap-2">
            {backup ? (
                <FormField
                    name="recovery_code"
                    label={t('backupCode') + label}
                    autoComplete="off"
                    required={!optional}
                    autoCapitalize="none"
                    spellCheck={false}
                />
            ) : (
                <CodeField label={t('totpCode') + label} required={!optional} />
            )}
            <button
                className="action-link min-h-9 justify-self-start text-sm"
                type="button"
                onClick={() => {
                    form?.clearErrors('code', 'recovery_code');
                    setBackup(!backup);
                }}
            >
                {backup ? t('useAuthenticator') : t('useBackup')}
            </button>
        </div>
    );
}
