import { Form } from '@inertiajs/react';
import Heading from '@/components/heading';
import SubmitButton from '@/components/shared/submit-button';
import TwoFactorRecoveryCodes from '@/components/two-factor-recovery-codes';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useLanguage } from '@/hooks/use-language';
import { disable } from '@/routes/two-factor';

type Props = {
    mandatory?: boolean;
    enabled: boolean;
    requiresConfirmation: boolean;
};

export default function ManageTwoFactor({
    mandatory = false,
    enabled,
    requiresConfirmation,
}: Props) {
    const { t } = useLanguage();
    return (
        <section className="section">
            <Heading
                title={t('twoFactor')}
                description={t(
                    mandatory ? 'privilegedEnrollment' : 'twoFactorHint',
                )}
            />
            {enabled ? (
                <>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <span
                            role="status"
                            className="rounded-full bg-secondary px-3 py-1 text-sm font-semibold text-link"
                        >
                            {t('enabled')}
                        </span>
                        {!mandatory && (
                            <Dialog>
                                <DialogTrigger asChild>
                                    <Button variant="outline">
                                        {t('disable')}
                                    </Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <DialogTitle>{t('disable')}</DialogTitle>
                                    <DialogDescription>
                                        {t('disableHint')}
                                    </DialogDescription>
                                    <Form
                                        action={disable()}
                                        options={{ preserveScroll: true }}
                                        disableWhileProcessing
                                    >
                                        <DialogFooter>
                                            <DialogClose asChild>
                                                <Button
                                                    type="button"
                                                    variant="secondary"
                                                >
                                                    {t('cancel')}
                                                </Button>
                                            </DialogClose>
                                            <SubmitButton variant="destructive">
                                                {t('disable')}
                                            </SubmitButton>
                                        </DialogFooter>
                                    </Form>
                                </DialogContent>
                            </Dialog>
                        )}
                    </div>
                    <TwoFactorRecoveryCodes />
                </>
            ) : (
                <TwoFactorSetupModal
                    requiresConfirmation={requiresConfirmation}
                />
            )}
        </section>
    );
}
