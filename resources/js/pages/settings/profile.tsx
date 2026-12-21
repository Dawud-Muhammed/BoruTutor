import ProfilePhoto from '@/components/photo/profile-photo';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { BadgeCheck } from 'lucide-react';
import CodeRequest from '@/components/auth/code-request';
import DeleteUser from '@/components/delete-user';
import Heading from '@/components/heading';
import { FormField, MobileField } from '@/components/shared/form-field';
import SubmitButton from '@/components/shared/submit-button';
import { useLanguage } from '@/hooks/use-language';
import { store } from '@/routes/mobile';
import { update } from '@/routes/profile';

export default function Profile() {
    const { t } = useLanguage();
    const {
        auth: { user },
        workspace,
    } = usePage().props;
    const member = workspace?.category === 'member';
    if (!user) return null;
    return (
        <>
            <Head title={t('profile')} />
            {member && (
                <Link className="action-link inline-block py-3" href="/profile">
                    {t('prBasic')}
                </Link>
            )}
            <ProfilePhoto user={user} />
            <section className="section">
                <Heading title={t('personal')} />
                <Form
                    action={update()}
                    options={{ preserveScroll: true }}
                    disableWhileProcessing
                    className="form-stack"
                    noValidate
                >
                    <FormField
                        name="name"
                        label={t('name')}
                        defaultValue={user.name}
                        maxLength={255}
                        autoComplete="name"
                    />
                    <FormField
                        name="email"
                        label={t('optionalEmail')}
                        type="email"
                        defaultValue={user.email ?? ''}
                        autoComplete="email"
                        required={false}
                        maxLength={255}
                        hint={t('emailHint')}
                    />
                    <SubmitButton
                        className="justify-self-start"
                        data-test="update-profile-button"
                    >
                        {t('save')}
                    </SubmitButton>
                </Form>
            </section>
            <section className="section">
                <Heading
                    title={t('mobile')}
                    description={member ? t('changeHint') : undefined}
                />
                <p className="flex flex-wrap items-center gap-3">
                    <bdi className="font-semibold">{user.mobile}</bdi>
                    {user.mobile_verified && (
                        <span className="inline-flex items-center gap-1.5 rounded-full bg-secondary px-3 py-1 text-sm font-semibold text-link">
                            <BadgeCheck className="size-4" />
                            {t('verified')}
                        </span>
                    )}
                </p>
                {member && (
                    <CodeRequest action={store()}>
                        <MobileField label={t('newMobile')} />
                        <FormField
                            name="current_password"
                            type="password"
                            label={t('currentPassword')}
                            autoComplete="current-password"
                        />
                        <SubmitButton className="justify-self-start">
                            {t('sendCode')}
                        </SubmitButton>
                    </CodeRequest>
                )}
            </section>
            {member && <DeleteUser />}
        </>
    );
}
