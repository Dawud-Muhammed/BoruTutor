import PermissionList from '@/components/workspace/permission-list';
import { Frame } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import type { Permission } from '@/types/workspace';

export default function Permissions({
    permissions,
}: {
    permissions: Permission[];
}) {
    const { t } = useLanguage();
    return (
        <Frame title={t('permissions')} hint={t('roleHint')}>
            <PermissionList permissions={permissions} />
        </Frame>
    );
}
