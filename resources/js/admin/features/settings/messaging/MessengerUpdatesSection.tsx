import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { Button } from '@/components/ui/Button';
import { FormSection } from '@/components/ui/FormSection';
import { QueryError } from '@/components/ui/QueryError';
import { StatusChip, type StatusTone } from '@/components/ui/StatusChip';
import { useToast } from '@/components/ui/Toast';
import { ApiError } from '@/lib/api';
import { Switch } from './Switch';
import { useMessengerTemplates, useSyncMessengerTemplates, type MessagingSettings, type MessengerTemplateRow } from './api';

const tone: Record<MessengerTemplateRow['status'], StatusTone> = {
    approved: 'success',
    submitted: 'info',
    not_synced: 'neutral',
    draft: 'warning',
    rejected: 'danger',
    paused: 'warning',
    disabled: 'danger',
};

/**
 * Integrations › Messaging › Facebook Messenger: order updates as Messenger utility messages
 * (owner decision 2026-12-18 — Messenger first for a customer with a linked chat, then WhatsApp,
 * then SMS). The switch saves at once through the messaging settings; "Sync to Messenger" makes
 * the Page templates from the WhatsApp copy. Only `approved` templates are ever sent.
 */
export function MessengerUpdatesSection({ settings, saving, onToggle }: { settings: MessagingSettings; saving: boolean; onToggle: (enabled: boolean) => void }) {
    const { t } = useI18n();
    const { notify } = useToast();
    const templates = useMessengerTemplates(true);
    const sync = useSyncMessengerTemplates();

    const runSync = () =>
        sync.mutate(undefined, {
            onSuccess: (r) => notify(t('messaging.messenger.synced', { approved: String(r.approved), total: String(r.templates) }), r.approved === r.templates ? 'success' : 'danger'),
            onError: (e) => notify(e instanceof ApiError ? (e.status === 429 ? t('messaging.messenger.tooMany') : (e.problem.detail ?? e.problem.title)) : t('error.title'), 'danger'),
        });

    const rows = templates.data ?? [];
    const keys = [...new Set(rows.map((r) => r.key))];
    const cell = (key: string, locale: 'en' | 'bn') => rows.find((r) => r.key === key && r.locale === locale);
    const th = 'h-9 px-3 text-start align-middle t-admin-overline whitespace-nowrap text-fg-secondary';
    const td = 'px-3 py-2.5 align-middle';

    return (
        <FormSection title={t('messaging.messenger.title')} description={t('messaging.messenger.description')} className="w-full">
            <div className="flex items-start gap-4">
                <div className="flex min-w-0 flex-1 flex-col gap-1">
                    <p className="t-admin-body text-fg-primary">{t('messaging.messenger.toggle')}</p>
                    <p className="t-admin-caption text-fg-secondary">{t('messaging.messenger.explain')}</p>
                    {settings.sources.messenger_enabled === 'env' && <p className="t-admin-caption text-fg-tertiary">{t('messaging.fromEnv')}</p>}
                </div>
                <Switch checked={settings.messenger_enabled} label={t('messaging.messenger.toggle')} onChange={(value) => !saving && onToggle(value)} />
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="t-admin-caption text-fg-secondary">{t('messaging.messenger.syncHint')}</p>
                <Button variant="outline" onClick={runSync} disabled={sync.isPending}>
                    {sync.isPending ? t('messaging.messenger.syncing') : t('messaging.messenger.sync')}
                </Button>
            </div>

            {templates.isError ? (
                <QueryError error={templates.error} onRetry={() => void templates.refetch()} />
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full min-w-120 border-collapse">
                        <thead className="bg-subtle">
                            <tr>
                                <th className={th}>{t('messaging.messenger.col.update')}</th>
                                <th className={th}>{t('messaging.test.english')}</th>
                                <th className={th} lang="bn">
                                    {t('messaging.test.bangla')}
                                </th>
                            </tr>
                        </thead>
                        <tbody aria-busy={templates.isPending}>
                            {keys.map((key) => (
                                <tr key={key} className="border-b border-line-default">
                                    <td className={`${td} t-admin-body text-fg-primary`}>{t(`notif.event.${key}` as MessageKey)}</td>
                                    {(['en', 'bn'] as const).map((locale) => {
                                        const row = cell(key, locale);
                                        return (
                                            <td key={locale} className={td}>
                                                {row && (
                                                    <div className="flex flex-col items-start gap-1">
                                                        <StatusChip tone={tone[row.status]} label={t(`messaging.messenger.status.${row.status}` as MessageKey)} />
                                                        {row.error && <span className="t-admin-caption text-fg-secondary">{row.error}</span>}
                                                    </div>
                                                )}
                                            </td>
                                        );
                                    })}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!templates.isPending && keys.length === 0 && <p className="py-3 t-admin-caption text-fg-secondary">{t('messaging.messenger.none')}</p>}
                </div>
            )}
        </FormSection>
    );
}
