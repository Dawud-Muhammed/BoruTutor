import History from '@/components/workspace/history';
import {
    Filters,
    Frame,
    Pagination,
    SelectField,
} from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import type { AuditEvent, Page } from '@/types/workspace';

export default function Audit({
    events,
    filters,
}: {
    events: Page<AuditEvent>;
    filters: { q: string; outcome: string };
}) {
    const { t } = useLanguage();
    return (
        <Frame title={t('audit')} hint={t('auditHint')}>
            <Filters query={filters.q}>
                <SelectField
                    name="outcome"
                    label={t('outcome')}
                    defaultValue={filters.outcome}
                >
                    <option value="">{t('all')}</option>
                    <option value="success">{t('success')}</option>
                    <option value="failed">{t('operationFailed')}</option>
                    <option value="denied">{t('denied')}</option>
                </SelectField>
            </Filters>
            <History events={events.data} all />
            <Pagination items={events} />
        </Frame>
    );
}
