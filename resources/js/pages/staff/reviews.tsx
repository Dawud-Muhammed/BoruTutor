import {
    Filters,
    Frame,
    queueName,
    SelectField,
} from '@/components/workspace/presentation';
import Reviews from '@/components/workspace/reviews';
import type { ReviewList } from '@/components/workspace/reviews';
import { useLanguage } from '@/hooks/use-language';
import { dashboard } from '@/routes';

export default function ReviewQueue({
    records,
    queues,
    filters,
}: ReviewList & { filters: { q: string; queue: string } }) {
    const { t } = useLanguage();
    return (
        <Frame
            title={t('reviews')}
            pageTitle={t('reviews')}
            parent={{ url: dashboard.url(), name: t('overview') }}
            hint={t('reviewHint')}
        >
            <Filters query={filters.q}>
                {queues.length > 0 && (
                    <SelectField
                        name="queue"
                        label={t('queue')}
                        defaultValue={filters.queue}
                    >
                        <option value="">{t('all')}</option>
                        {queues.map((item) => (
                            <option key={item.id} value={item.id}>
                                {queueName(t, item.name)}
                            </option>
                        ))}
                    </SelectField>
                )}
            </Filters>
            <Reviews records={records} />
        </Frame>
    );
}
