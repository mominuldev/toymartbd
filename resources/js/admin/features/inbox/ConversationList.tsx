import { useEffect, useRef, useState } from 'react';
import { Link, useLocation } from 'react-router';
import { BellRingingIcon, ChartBarIcon, MegaphoneIcon, ChatsTeardropIcon, ClockIcon, FunnelIcon, LightningIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { Button } from '@/components/ui/Button';
import { CountBadge } from '@/components/ui/CountBadge';
import { EmptyState } from '@/components/ui/EmptyState';
import { IconButton, iconButtonClass } from '@/components/ui/IconButton';
import { QueryError } from '@/components/ui/QueryError';
import { SearchField } from '@/components/ui/SearchField';
import { Select } from '@/components/ui/Select';
import { TabButton, TabList } from '@/components/ui/Tabs';
import { channels, defaultView, statuses, useConversations, views, type Channel, type Conversation, type ConversationStatus, type InboxFilters } from './api';
import { AiChip, ChannelChip, Chip, ContactAvatar, NeedsHumanChip, ResolvedChip, channelLabel, langProps, useAge, useContactName } from './parts';
import { ShortcutHints, ShortcutsDialog, useInboxShortcuts } from './Shortcuts';

function useDebounced<T>(value: T, ms = 250): T {
    const [debounced, setDebounced] = useState(value);
    useEffect(() => {
        const id = window.setTimeout(() => setDebounced(value), ms);
        return () => window.clearTimeout(id);
    }, [value, ms]);
    return debounced;
}

type Props = {
    filters: InboxFilters;
    onFilters: (next: Partial<InboxFilters>) => void;
    selectedId: number | null;
};

/**
 * Figma B · 22 left column: title + filter, search (name, phone or order no.), the F5 tabs —
 * Waiting (longest wait first, each row with its "Waiting 2h" chip) / Unread / Mine / Open / Done —
 * with server counts, the rows, and the keyboard hint row (./Shortcuts). Every filter is a server
 * allowlist (rule 16).
 */
export function ConversationList({ filters, onFilters, selectedId }: Props) {
    const { t } = useI18n();
    const [search, setSearch] = useState(filters.search);
    const debounced = useDebounced(search.trim());
    const [filtersOpen, setFiltersOpen] = useState(Boolean(filters.channel || filters.status));
    const list = useConversations(filters);
    const searchBox = useRef<HTMLInputElement>(null);
    const [helpOpen, setHelpOpen] = useState(false);

    useEffect(() => {
        if (debounced !== filters.search) onFilters({ search: debounced });
        // eslint-disable-next-line react-hooks/exhaustive-deps -- debounced search to URL; the setter is rebuilt each render
    }, [debounced]);

    const rows = list.data?.pages.flatMap((p) => p.data) ?? [];
    const counts = list.data?.pages[0]?.meta.counts;
    const filtered = Boolean(filters.search || filters.channel || filters.status || filters.view !== defaultView);
    const waiting = filters.view === 'waiting';
    const highlight = useInboxShortcuts({ ids: rows.map((r) => r.id), selectedId, search: searchBox, onHelp: () => setHelpOpen(true) });

    return (
        <section aria-label={t('inbox.listLabel')} className="flex min-h-0 flex-1 flex-col border-line-default bg-surface lg:border-e">
            <div className="flex flex-col gap-3 px-4 pt-4 pb-2">
                <div className="flex items-center justify-between gap-2">
                    <h1 className="t-admin-page-title text-fg-primary">{t('inbox.title')}</h1>
                    <Link
                        to="/inbox/saved-replies"
                        aria-label={t('savedReplies.title')}
                        title={t('savedReplies.title')}
                        className={`ms-auto ${iconButtonClass('outline', 'sm')}`}
                    >
                        <LightningIcon size={16} aria-hidden />
                    </Link>
                    <Link to="/inbox/comments" aria-label={t('inboxComments.title')} title={t('inboxComments.title')} className={iconButtonClass('outline', 'sm')}>
                        <ChatsTeardropIcon size={16} aria-hidden />
                    </Link>
                    <Link to="/inbox/follow-ups" aria-label={t('inboxFollowUps.title')} title={t('inboxFollowUps.title')} className={iconButtonClass('outline', 'sm')}>
                        <BellRingingIcon size={16} aria-hidden />
                    </Link>
                    <Link to="/inbox/broadcasts" aria-label={t('inboxBroadcasts.title')} title={t('inboxBroadcasts.title')} className={iconButtonClass('outline', 'sm')}>
                        <MegaphoneIcon size={16} aria-hidden />
                    </Link>
                    <Link to="/inbox/analytics" aria-label={t('inboxAnalytics.title')} title={t('inboxAnalytics.title')} className={iconButtonClass('outline', 'sm')}>
                        <ChartBarIcon size={16} aria-hidden />
                    </Link>
                    <IconButton
                        variant="outline"
                        size="sm"
                        aria-label={t('inbox.filters')}
                        aria-expanded={filtersOpen}
                        onClick={() => setFiltersOpen((open) => !open)}
                    >
                        <FunnelIcon size={16} aria-hidden />
                    </IconButton>
                </div>
                <SearchField ref={searchBox} label={t('inbox.search')} placeholder={t('inbox.search')} aria-keyshortcuts="/" value={search} onChange={(e) => setSearch(e.target.value)} />
                {filtersOpen && (
                    <div className="grid grid-cols-2 gap-2">
                        <label className="flex flex-col gap-1">
                            <span className="t-admin-caption text-fg-secondary">{t('inbox.filter.channel')}</span>
                            <Select value={filters.channel} onChange={(e) => onFilters({ channel: e.target.value as Channel | '' })}>
                                <option value="">{t('inbox.filter.channelAll')}</option>
                                {channels.map((c) => (
                                    <option key={c} value={c}>
                                        {t(channelLabel(c))}
                                    </option>
                                ))}
                            </Select>
                        </label>
                        <label className="flex flex-col gap-1">
                            <span className="t-admin-caption text-fg-secondary">{t('inbox.filter.status')}</span>
                            <Select value={filters.status} onChange={(e) => onFilters({ status: e.target.value as ConversationStatus | '' })}>
                                <option value="">{t('inbox.filter.statusAll')}</option>
                                {statuses.map((s) => (
                                    <option key={s} value={s}>
                                        {t(`inbox.status.${s}` as MessageKey)}
                                    </option>
                                ))}
                            </Select>
                        </label>
                    </div>
                )}
                <TabList label={t('inbox.tabs')} className="-mx-4 px-1">
                    {views.map((view) => (
                        <TabButton key={view} label={t(`inbox.tab.${view}` as MessageKey)} active={filters.view === view} count={counts?.[view]} onClick={() => onFilters({ view })} compact />
                    ))}
                </TabList>
                {waiting && <p className="-mt-1 t-admin-caption text-fg-tertiary">{t('inboxViews.longestFirst')}</p>}
            </div>

            <div className="min-h-0 flex-1 overflow-y-auto">
                {list.isError ? (
                    <div className="p-4">
                        <QueryError error={list.error} onRetry={() => void list.refetch()} />
                    </div>
                ) : list.isPending ? (
                    <ul aria-busy className="flex flex-col">
                        {[0, 1, 2].map((i) => (
                            <li key={i} className="h-23 animate-pulse border-b border-line-default bg-skeleton" />
                        ))}
                    </ul>
                ) : rows.length === 0 ? (
                    !filtered && (counts?.all ?? 0) > 0 ? (
                        // Waiting is empty, but chats exist: everyone has an answer.
                        <EmptyState reason="allClear" title={t('inboxViews.empty.waiting')} body={t('inboxViews.empty.waitingBody')} className="m-4" />
                    ) : (
                        <EmptyState reason={filtered ? 'notFound' : 'notConnected'} title={filtered ? t('inbox.emptyFiltered') : t('inbox.empty')} body={filtered ? undefined : t('inbox.emptyBody')} className="m-4" />
                    )
                ) : (
                    <ul className="flex flex-col">
                        {rows.map((row) => (
                            <ConversationRow key={row.id} row={row} selected={row.id === selectedId} highlighted={row.id === highlight} waiting={waiting} />
                        ))}
                    </ul>
                )}
                {list.hasNextPage && (
                    <div className="p-3">
                        <Button variant="ghost" size="sm" className="w-full" disabled={list.isFetchingNextPage} onClick={() => void list.fetchNextPage()}>
                            {t('inbox.loadMore')}
                        </Button>
                    </div>
                )}
            </div>
            <ShortcutHints onHelp={() => setHelpOpen(true)} />
            <ShortcutsDialog open={helpOpen} onClose={() => setHelpOpen(false)} />
        </section>
    );
}

/** The Waiting view's warning-toned "Waiting 2h" — counted from the customer's latest message. */
function WaitingChip({ since }: { since: string }) {
    const { t } = useI18n();
    const age = useAge();
    return (
        <Chip icon={ClockIcon} tile="bg-warning-subtle" tint="text-feedback-warning">
            <span className="tabular">{t('inboxViews.waiting', { age: age(since) })}</span>
        </Chip>
    );
}

function ConversationRow({ row, selected, highlighted, waiting }: { row: Conversation; selected: boolean; highlighted: boolean; waiting: boolean }) {
    const { t } = useI18n();
    const { search } = useLocation();
    const age = useAge();
    const name = useContactName()(row);
    const preview = langProps(row.last_message_preview);
    const unread = row.unread_count > 0;

    return (
        <li>
            <Link
                // Keep the view and filters: opening a Done chat must not jump the list back to Waiting.
                to={{ pathname: `/inbox/${row.id}`, search }}
                aria-current={selected ? 'page' : undefined}
                data-conversation-row={row.id}
                data-highlighted={highlighted || undefined}
                className={`flex gap-3 border-b border-line-default px-4 py-3 transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-line-focus focus-visible:outline-none focus-visible:ring-inset ${
                    selected ? 'bg-brand-subtle' : highlighted ? 'bg-subtle' : 'hover:bg-subtle'
                }`}
            >
                <ContactAvatar name={name} />
                <span className="flex min-w-0 flex-1 flex-col gap-1">
                    <span className="flex items-baseline justify-between gap-2">
                        <span lang={langProps(name).lang} className={`truncate t-admin-body-strong text-fg-primary ${langProps(name).className}`}>
                            {name}
                        </span>
                        <span className={`shrink-0 t-admin-caption tabular ${unread ? 'text-fg-brand' : 'text-fg-tertiary'}`}>{age(row.last_message_at)}</span>
                    </span>
                    {row.last_message_preview && (
                        <span lang={preview.lang} className={`truncate t-admin-body ${unread ? 'text-fg-primary' : 'text-fg-secondary'} ${preview.className}`}>
                            {row.last_message_preview}
                        </span>
                    )}
                    <span className="flex flex-wrap items-center gap-1.5">
                        <ChannelChip channel={row.channel} />
                        {waiting && row.last_inbound_at && <WaitingChip since={row.last_inbound_at} />}
                        {row.status === 'resolved' ? (
                            <ResolvedChip />
                        ) : row.ai.state === 'active' || row.ai.state === 'unavailable' ? (
                            row.needs_human && !waiting && <NeedsHumanChip />
                        ) : (
                            <AiChip state={row.ai.state} />
                        )}
                        {row.status !== 'resolved' && row.ai.state === 'active' && !row.needs_human && <AiChip state="active" />}
                        {unread && (
                            <span>
                                <span aria-hidden>
                                    <CountBadge count={row.unread_count} tone="brand" />
                                </span>
                                <span className="sr-only">{t('inbox.unread', { count: row.unread_count })}</span>
                            </span>
                        )}
                    </span>
                </span>
            </Link>
        </li>
    );
}
