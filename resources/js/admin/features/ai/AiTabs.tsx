import { useI18n } from '@/i18n/I18nProvider';
import { TabLink, TabList } from '@/components/ui/Tabs';

/**
 * Integrations › AI: one area, two pages. "Providers & usage" (keys, which model each feature
 * uses, what the AI may see, spend) and "Auto-reply" (the Inbox AI that answers customers).
 * Shown under the header of both pages so they read as one place, not three copies of a card.
 */
export function AiTabs() {
    const { t } = useI18n();
    return (
        <TabList label={t('aiTabs.label')}>
            <TabLink to="/integrations/ai" end label={t('aiTabs.providers')} />
            <TabLink to="/integrations/ai/auto-reply" label={t('aiTabs.autoReply')} />
        </TabList>
    );
}
