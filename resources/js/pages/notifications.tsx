import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { RefreshCw } from 'lucide-react';
import { Pagination } from '@/components/discovery/pagination';
import NotificationList from '@/components/notifications/list';
import type { Notice } from '@/components/notifications/list';
import { optional, Preferences } from '@/components/notifications/preferences';
import type { Options } from '@/components/notifications/preferences';
import { useInbox } from '@/components/notifications/use-inbox';
import WrappingSelect from '@/components/shared/wrapping-select';
import { Button } from '@/components/ui/button';
import { Frame } from '@/components/workspace/presentation';
import { useCommunication } from '@/hooks/use-communication';
import { useLanguage } from '@/hooks/use-language';
import { history } from '@/routes/notifications';
import type { Page } from '@/types/workspace';

type Inbox = Page<Notice> & {
    unreadCount?: number;
    through?: string;
    preferences: Options;
};
const categories = {
    all: 'all',
    ...optional,
    essential: 'inboxEssential',
} as const;
const states = { all: 'all', unread: 'inboxNew', read: 'inboxSeen' } as const;
function selected<T extends string>(
    values: Record<T, string>,
    value: string | null,
): T | 'all' {
    return value && Object.hasOwn(values, value) ? (value as T) : 'all';
}
export default function Notifications({ inbox }: { inbox: Inbox }) {
    const { t } = useLanguage();
    const { unreadCount, lost, refresh } = useCommunication();
    const [page, go] = useState(inbox.page);
    const query = new URLSearchParams(usePage().url.split('?')[1]);
    const [category, choose] = useState(() =>
        selected(categories, query.get('category')),
    );
    const [state, select] = useState(() =>
        selected(states, query.get('state')),
    );
    const url = history.url({
        query: {
            page,
            category: category === 'all' ? undefined : category,
            state: state === 'all' ? undefined : state,
        },
    });
    const { data, failed, reload } = useInbox(url, inbox);
    const filters = category !== 'all' || state !== 'all';
    return (
        <Frame
            title={t('notifications')}
            tools={
                <Button
                    data-live-workspace
                    variant="outline"
                    type="button"
                    onClick={() => {
                        reload();
                        refresh();
                    }}
                >
                    <RefreshCw aria-hidden />
                    {t('msgReload')}
                </Button>
            }
        >
            {data?.preferences && (
                <Preferences choices={data.preferences} reload={reload} />
            )}
            <div className="grid gap-3 sm:grid-cols-2">
                <label className="grid min-w-0 gap-2 font-medium">
                    {t('inboxCategory')}
                    <WrappingSelect
                        name="category"
                        data-test="notifications-category"
                        label={t(categories[category])}
                        value={category}
                        onChange={(e) => {
                            choose(e.target.value as keyof typeof categories);
                            go(1);
                        }}
                    >
                        {Object.entries(categories).map(([key, label]) => (
                            <option key={key} value={key}>
                                {t(label)}
                            </option>
                        ))}
                    </WrappingSelect>
                </label>
                <label className="grid min-w-0 gap-2 font-medium">
                    {t('status')}
                    <WrappingSelect
                        name="state"
                        data-test="notifications-state"
                        label={t(states[state])}
                        value={state}
                        onChange={(e) => {
                            select(e.target.value as keyof typeof states);
                            go(1);
                        }}
                    >
                        {Object.entries(states).map(([key, label]) => (
                            <option key={key} value={key}>
                                {t(label)}
                            </option>
                        ))}
                    </WrappingSelect>
                </label>
            </div>
            {failed ? (
                <p role="alert">{t(lost ? 'expired' : 'failed')}</p>
            ) : data ? (
                <>
                    <NotificationList
                        items={data.data}
                        through={data.through}
                        filtered={filters}
                        unreadCount={data.unreadCount ?? unreadCount}
                        afterRead={reload}
                    />
                    <Pagination
                        page={data.page}
                        last={data.last}
                        go={go}
                        label={t('notifications')}
                    />
                </>
            ) : (
                <p role="status">{t('loading')}</p>
            )}
        </Frame>
    );
}
