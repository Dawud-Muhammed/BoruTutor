import Heading from '@/components/heading';
import PasskeyItem from '@/components/passkey-item';
import PasskeyRegistration from '@/components/passkey-register';
import { useLanguage } from '@/hooks/use-language';
import type { Passkey } from '@/types';

export default function ManagePasskeys({ passkeys }: { passkeys: Passkey[] }) {
    const { t } = useLanguage();
    return (
        <section className="section">
            <Heading title={t('passkeys')} description={t('passkeyHint')} />
            {passkeys.map((passkey) => (
                <PasskeyItem key={passkey.id} passkey={passkey} />
            ))}
            <PasskeyRegistration />
        </section>
    );
}
