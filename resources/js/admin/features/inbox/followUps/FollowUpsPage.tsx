import { useState } from 'react';
import { Link } from 'react-router';
import { ArrowBendUpLeftIcon, BellRingingIcon, ClockIcon, EyeIcon, ShoppingBagIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { Button } from '@/components/ui/Button';
import { KpiCard } from '@/components/ui/KpiCard';
import { QueryError } from '@/components/ui/QueryError';
import { StatusChip } from '@/components/ui/StatusChip';
import { TabButton, TabList } from '@/components/ui/Tabs';
import { formatCount } from '@/lib/money';
import { useSavedReplies } from '../savedReplies/api';
import { ChannelChip, dhakaDayTime } from '../parts';
import { FollowUpSettingsCard } from './FollowUpSettingsCard';
import { followUpTabs, useFollowUpStats, useFollowUps, type FollowUp, type FollowUpTab } from './api';

/**
 * Inbox › Follow-ups (F8): automatic, free reminders inside Meta's 24-hour window to customers who asked
 * and went quiet. The server judges hot / warm by rules and decides every send and skip; this page shows
 * the counts, the settings and the plans.
 */
export function FollowUpsPage() {
    const { t } = useI18n();
    const replies = useSavedReplies(false);

    return (
        <div className="flex flex-col gap-6">
            <ContentHeader
                breadcrumb={[{ label: t('inboxFollowUps.crumbInbox'), to: '/inbox' }, { label: t('inboxFollowUps.title') }]}
                title={t('inboxFollowUps.title')}
                subtitle={t('inboxFollowUps.subtitle')}
                actions={
                    <Link to="/inbox/saved-replies" className="inline-flex h-10 items-center gap-2 rounded-sm border border-line-default bg-surface px-4 t-admin-button text-fg-primary hover:bg-subtle">
                        {t('inboxFollowUps.savedReplies')}
                    </Link>
                }
            />
            <Stats />
            <div className="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
                {replies.isError ? <QueryError error={replies.error} onRetry={() => void replies.refetch()} /> : <FollowUpSettingsCard replies={replies.data?.data ?? []} />}
                <FollowUpList />
            </div>
        </div>
    );
}

function Stats() {
    const { t } = useI18n();
    const stats = useFollowUpStats();
    if (stats.isError) return <QueryError error={stats.error} onRetry={() => void stats.refetch()} />;
    const n = (v: number | undefined) => <span className="t-admin-num-lg">{v === undefined ? '–' : formatCount(v)}</span>;
    const s = stats.data;

    return (
        <section aria-label={t('inboxFollowUps.kpi.label')} className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-5">
            <KpiCard icon={EyeIcon} tone="info" label={t('inboxFollowUps.kpi.watching')} value={n(s?.watching)} hint={t('inboxFollowUps.kpi.watchingHint')} />
            <KpiCard icon={ClockIcon} tone="warning" label={t('inboxFollowUps.kpi.planned')} value={n(s?.planned)} hint={t('inboxFollowUps.kpi.plannedHint')} />
            <KpiCard icon={BellRingingIcon} tone="brand" label={t('inboxFollowUps.kpi.sent')} value={n(s?.sent)} hint={t('inboxFollowUps.kpi.sentHint')} />
            <KpiCard icon={ArrowBendUpLeftIcon} tone="neutral" label={t('inboxFollowUps.kpi.replied')} value={n(s?.replied)} hint={t('inboxFollowUps.kpi.repliedHint')} />
            <KpiCard icon={ShoppingBagIcon} tone="neutral" label={t('inboxFollowUps.kpi.ordered')} value={n(s?.ordered)} hint={t('inboxFollowUps.kpi.orderedHint')} />
        </section>
    );
}

function FollowUpList() {
    const { t } = useI18n();
    const [tab, setTab] = useState<FollowUpTab>('watching');
    const list = useFollowUps(tab);
    const rows = list.data?.pages.flatMap((p) => p.data) ?? [];

    return (
        <section aria-labelledby="follow-up-list" className="flex flex-col gap-3 rounded-lg border border-line-default bg-surface px-5 py-4 shadow-e1">
            <h2 id="follow-up-list" className="t-admin-body-strong text-fg-primary">
                {t('inboxFollowUps.list.title')}
            </h2>
            <TabList label={t('inboxFollowUps.list.tabs')}>
                {followUpTabs.map((key) => (
                    <TabButton key={key} active={tab === key} label={t(`inboxFollowUps.tab.${key}` as MessageKey)} onClick={() => setTab(key)} />
                ))}
            </TabList>
            {list.isError ? (
                <QueryError error={list.error} onRetry={() => void list.refetch()} />
            ) : list.isPending ? (
                <div className="h-40 animate-pulse rounded-md bg-subtle" aria-busy="true" />
            ) : rows.length === 0 ? (
                <p className="py-6 text-center t-admin-body text-fg-secondary">{t(`inboxFollowUps.empty.${tab}` as MessageKey)}</p>
            ) : (
                <ul className="flex flex-col divide-y divide-line-default">
                    {rows.map((row) => (
                        <Row key={row.id} row={row} />
                    ))}
                </ul>
            )}
            {list.hasNextPage && (
                <div className="flex justify-center">
                    <Button variant="ghost" size="sm" disabled={list.isFetchingNextPage} onClick={() => void list.fetchNextPage()}>
                        {t('inboxFollowUps.loadMore')}
                    </Button>
                </div>
            )}
        </section>
    );
}

function Row({ row }: { row: FollowUp }) {
    const { t, locale } = useI18n();
    const name = row.conversation.contact_name ?? t('inboxFollowUps.noName');
    const when = (iso: string | null) => (iso ? dhakaDayTime(iso, locale) : '');
    const nth = (n: number) => t(n >= 2 ? 'inboxFollowUps.nth.2' : 'inboxFollowUps.nth.1');

    const state =
        row.status === 'watching' ? (
            <StatusChip tone="info" label={t('inboxFollowUps.row.judging', { time: when(row.judge_at) })} />
        ) : row.status === 'planned' ? (
            <span className="t-admin-caption-strong text-fg-primary tabular">{t('inboxFollowUps.row.next', { nth: nth(row.step + 1), time: when(row.next_due_at) })}</span>
        ) : row.status === 'skipped' ? (
            <StatusChip tone="neutral" label={t('inboxFollowUps.row.skipped', { reason: t(`inboxFollowUps.reason.${row.skip_reason ?? 'disabled'}` as MessageKey) })} />
        ) : row.status === 'replied' ? (
            <StatusChip tone="success" label={t('inboxFollowUps.row.replied')} />
        ) : (
            <StatusChip tone="neutral" label={t('inboxFollowUps.row.sent', { nth: nth(row.step), time: when(row.last_sent_at) })} />
        );

    return (
        <li className="flex flex-wrap items-center gap-x-3 gap-y-2 py-3" data-follow-up={row.id}>
            <Link to={`/inbox/${row.conversation.id}`} aria-label={t('inboxFollowUps.openChat', { name })} className="min-w-0 flex-1 basis-40 truncate t-admin-body-strong text-fg-primary hover:underline">
                {name}
            </Link>
            <ChannelChip channel={row.conversation.channel} />
            {row.temperature !== 'none' && <StatusChip tone={row.temperature === 'hot' ? 'danger' : 'warning'} label={t(row.temperature === 'hot' ? 'inboxFollowUps.temp.hot' : 'inboxFollowUps.temp.warm')} />}
            <span className="ms-auto">{state}</span>
        </li>
    );
}
