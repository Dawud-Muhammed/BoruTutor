import { usePage } from '@inertiajs/react';
import NotificationList from '@/components/notifications/list';
import type { Notice } from '@/components/notifications/list';
import { Frame, Pagination } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import type { Page } from '@/types/workspace';

export default function Notifications({ inbox }: { inbox: Page<Notice> }) {
    const { t } = useLanguage();
    const { unreadCount } = usePage().props;
    return (
        <Frame title={t('notifications')}>
            <NotificationList items={inbox.data} unreadCount={unreadCount} />
            <Pagination items={inbox} />
        </Frame>
    );
}
