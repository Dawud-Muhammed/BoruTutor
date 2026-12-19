import { Form } from '@inertiajs/react';
import Heading from '@/components/heading';
import { FormField } from '@/components/shared/form-field';
import SubmitButton from '@/components/shared/submit-button';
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
import { destroy } from '@/routes/profile';

export default function DeleteUser() {
    const { t } = useLanguage();
    return (
        <section className="section">
            <Heading title={t('delete')} description={t('deleteHint')} />
            <Dialog>
                <DialogTrigger asChild>
                    <Button
                        variant="outline"
                        className="text-destructive-foreground"
                        data-test="delete-user-button"
                    >
                        {t('delete')}
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogTitle>{t('deleteTitle')}</DialogTitle>
                    <DialogDescription>{t('deleteConfirm')}</DialogDescription>
                    <Form
                        action={destroy()}
                        disableWhileProcessing
                        resetOnError
                        className="form-stack"
                        noValidate
                    >
                        <FormField
                            type="password"
                            name="password"
                            label={t('password')}
                            autoComplete="current-password"
                        />
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="secondary">
                                    {t('cancel')}
                                </Button>
                            </DialogClose>
                            <SubmitButton
                                variant="destructive"
                                data-test="confirm-delete-user-button"
                            >
                                {t('delete')}
                            </SubmitButton>
                        </DialogFooter>
                    </Form>
                </DialogContent>
            </Dialog>
        </section>
    );
}
