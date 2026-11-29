import { useState } from 'react';
import { Link } from 'react-router';
import { PlusIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { Button, buttonClass } from '@/components/ui/Button';
import { QueryError } from '@/components/ui/QueryError';
import { StatusChip, type StatusTone } from '@/components/ui/StatusChip';
import { TabButton, TabList } from '@/components/ui/Tabs';
import { formatCount } from '@/lib/money';
import { dhakaDayTime } from '../parts';
import { broadcastTabs, useBroadcasts, type Broadcast, type BroadcastTab } from './api';

/**
 * Inbox › Broadcasts (F9): one short message to everyone who wrote in the last few hours, free inside Meta's
 * 24-hour window. The server decides the audience, fills the reply in per person and counts the results;
 * this page lists the drafts, the scheduled and the sent ones.
 */
export function BroadcastsPage() {
    const { t } = useI18n();
    const [tab, setTab] = useState<BroadcastTab>('drafts');
    const list = useBroadcasts(tab);
    const rows = list.data?.pages.flatMap((p) => p.data) ?? [];
    const canSend = list.data?.pages[0]?.meta.can_send ?? false;

    return (
        <div className="flex flex-col gap-6">
            <ContentHeader
                breadcrumb={[{ label: t('inboxBroadcasts.crumbInbox'), to: '/inbox' }, { label: t('inboxBroadcasts.title') }]}
                title={t('inboxBroadcasts.title')}
                subtitle={t('inboxBroadcasts.subtitle')}
                actions={
                    canSend ? (
                        <Link to="/inbox/broadcasts/new" className={buttonClass('primary', 'md')}>
                            <PlusIcon size={16} aria-hidden />
                            {t('inboxBroadcasts.new')}
                        </Link>
                    ) : null
                }
            />
            {list.data && !canSend && <p className="t-admin-body text-fg-secondary">{t('inboxBroadcasts.readOnly')}</p>}
            <section aria-label={t('inboxBroadcasts.title')} className="flex flex-col gap-3 rounded-lg border border-line-default bg-surface px-5 py-4 shadow-e1">
                <TabList label={t('inboxBroadcasts.tabs')}>
                    {broadcastTabs.map((key) => (
                        <TabButton key={key} active={tab === key} label={t(`inboxBroadcasts.tab.${key}` as MessageKey)} onClick={() => setTab(key)} />
                    ))}
                </TabList>
                {list.isError ? (
                    <QueryError error={list.error} onRetry={() => void list.refetch()} />
                ) : list.isPending ? (
                    <div className="h-40 animate-pulse rounded-md bg-subtle" aria-busy="true" />
                ) : rows.length === 0 ? (
                    <p className="py-6 text-center t-admin-body text-fg-secondary">{t(`inboxBroadcasts.empty.${tab}` as MessageKey)}</p>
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
                            {t('inboxBroadcasts.loadMore')}
                        </Button>
                    </div>
                )}
            </section>
        </div>
    );
}

const tones: Record<Broadcast['status'], StatusTone> = { draft: 'neutral', scheduled: 'info', sending: 'warning', sent: 'success', cancelled: 'neutral' };

export function StatusLabel({ b }: { b: Broadcast }) {
    const { t, locale } = useI18n();
    const label =
        b.status === 'scheduled' && b.scheduled_at
            ? t('inboxBroadcasts.status.scheduled', { time: dhakaDayTime(b.scheduled_at, locale) })
            : t(`inboxBroadcasts.status.${b.status}` as MessageKey);
    return <StatusChip tone={tones[b.status]} label={label} />;
}

function Row({ row }: { row: Broadcast }) {
    const { t, locale } = useI18n();
    const done = row.status === 'sent' || row.status === 'cancelled' || row.status === 'sending';
    const at = row.started_at ?? row.finished_at;

    return (
        <li className="flex flex-wrap items-center gap-x-3 gap-y-1 py-3" data-broadcast={row.id}>
            <div className="flex min-w-0 flex-1 basis-60 flex-col gap-0.5">
                <Link to={`/inbox/broadcasts/${row.id}`} className="truncate t-admin-body-strong text-fg-primary hover:underline">
                    {row.name}
                </Link>
                {done ? (
                    <span className="t-admin-caption text-fg-secondary tabular">
                        {at && <>{t('inboxBroadcasts.row.sentAt', { time: dhakaDayTime(at, locale) })} · </>}
                        {t('inboxBroadcasts.row.counts', {
                            sent: formatCount(row.stats.sent),
                            skipped: formatCount(row.stats.skipped),
                            replied: formatCount(row.stats.replied),
                            ordered: formatCount(row.stats.ordered),
                        })}
                    </span>
                ) : (
                    <span className="t-admin-caption text-fg-secondary">{t(row.tested_at ? 'inboxBroadcasts.row.tested' : 'inboxBroadcasts.row.untested')}</span>
                )}
            </div>
            <StatusLabel b={row} />
        </li>
    );
}
