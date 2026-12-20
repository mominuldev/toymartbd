import { useEffect, useMemo, useRef, useState, type ReactNode, type RefObject } from 'react';
import { Link, useSearchParams } from 'react-router';
import {
    ArrowClockwiseIcon,
    ArrowsLeftRightIcon,
    CoinsIcon,
    ListChecksIcon,
    MagicWandIcon,
    PackageIcon,
    PlusCircleIcon,
    RowsIcon,
    SlidersHorizontalIcon,
    StackIcon,
    WarningCircleIcon,
    WarningIcon,
    XCircleIcon,
} from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { can, useMe } from '@/features/auth/api';
import { ActionMenu } from '@/components/ui/ActionMenu';
import { Button, buttonClass } from '@/components/ui/Button';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { DataTableFooter, dataTable } from '@/components/ui/DataTable';
import { EmptyState } from '@/components/ui/EmptyState';
import { KpiCard } from '@/components/ui/KpiCard';
import { QueryError } from '@/components/ui/QueryError';
import { SearchField } from '@/components/ui/SearchField';
import { TabButton } from '@/components/ui/Tabs';
import { useWorkingBranch } from '@/components/shell/workingBranch';
import {
    MAX_SELECTION,
    stockExportUrl,
    stockStates,
    useAdjustments,
    useAlerts,
    useInventorySummary,
    useStock,
    type AdjustmentReason,
    type InventoryLocation,
    type StockRow,
    type StockState,
} from './api';
import { AdjustmentDialog } from './AdjustmentDialog';
import { BulkBar } from './BulkBar';
import { RowMenu, type RowMenuItem } from './RowMenu';
import { TransferDialog } from './TransferDialog';
import { AvailableLevel, BranchChips, LocationCards, StockStatusChip, TAKA, Taka, VariantCell, dhakaWhen, formatMoney, formatUnits, variantLabel } from './parts';

type TabKey = 'all' | StockState;

const tabs: { value: StockState | ''; label: MessageKey; count: TabKey }[] = [
    { value: '', label: 'inventory.tab.all', count: 'all' },
    { value: 'low', label: 'inventory.tab.low', count: 'low' },
    { value: 'out', label: 'inventory.tab.out', count: 'out' },
    { value: 'overstock', label: 'inventory.tab.overstock', count: 'overstock' },
    { value: 'idle', label: 'inventory.tab.idle', count: 'idle' },
];

const footerKey: Record<TabKey, MessageKey> = {
    all: 'inventory.footer.all',
    low: 'inventory.footer.low',
    out: 'inventory.footer.out',
    overstock: 'inventory.footer.overstock',
    idle: 'inventory.footer.idle',
};

const selectAllKey: Record<TabKey, MessageKey> = {
    all: 'inventory.bulk.selectAll.all',
    low: 'inventory.bulk.selectAll.low',
    out: 'inventory.bulk.selectAll.out',
    overstock: 'inventory.bulk.selectAll.overstock',
    idle: 'inventory.bulk.selectAll.idle',
};

type Adjust = { reason: AdjustmentReason; row: StockRow | null } | null;
type Transfer = { fromId: number; toId: number | null; variantId: number | null; quantity: number | null } | null;

const isShort = (row: StockRow) => row.state === 'low' || row.state === 'out';

function useDebounced<T>(value: T, ms = 300): T {
    const [debounced, setDebounced] = useState(value);
    useEffect(() => {
        const id = window.setTimeout(() => setDebounced(value), ms);
        return () => window.clearTimeout(id);
    }, [value, ms]);
    return debounced;
}

/** At least 640 wide. jsdom has no matchMedia and lays out as a desktop. */
function useWide(): boolean {
    const query = '(min-width: 40rem)';
    const read = () => typeof window === 'undefined' || typeof window.matchMedia !== 'function' || window.matchMedia(query).matches;
    const [wide, setWide] = useState(read);
    useEffect(() => {
        if (typeof window.matchMedia !== 'function') return;
        const list = window.matchMedia(query);
        const update = () => setWide(list.matches);
        list.addEventListener('change', update);
        return () => list.removeEventListener('change', update);
    }, []);
    return wide;
}

/** "/" focuses the search, as in most admin tools — never while typing in a field, never with a modifier (⌘K stays the global search). */
function useSlashFocus(target: RefObject<HTMLInputElement | null>) {
    useEffect(() => {
        const onKey = (event: globalThis.KeyboardEvent) => {
            if (event.key !== '/' || event.metaKey || event.ctrlKey || event.altKey) return;
            const el = event.target as HTMLElement | null;
            if (el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName))) return;
            if (document.querySelector('dialog[open]')) return;
            event.preventDefault();
            target.current?.focus();
            target.current?.select();
        };
        document.addEventListener('keydown', onKey);
        return () => document.removeEventListener('keydown', onKey);
    }, [target]);
}

/**
 * Inventory overview — Figma B · 48 Inventory · Premium (section 687:55210, 2026-11-28; the
 * premium pass of B · 14). ContentHeader with Restock forecast · Transfer stock · Stock count ·
 * New adjustment; the pending-approval notice (and the drift notice); five KPI cards (value,
 * units, Low and Out as shortcuts to their tab, reserved); one card per branch, each a filter for
 * the page; then ONE table card holding the state tabs, the search and freshness, the table and
 * its footer ("Showing 5 of 412 variants at …" with Load more).
 *
 * Each row: a selection box, the variant, one status chip, **Available** with "reorder at N" and
 * a level bar coloured by the server's state, on hand, reserved, the other branches' chips (the
 * suggested transfer source highlighted), avg cost, and an inline fix for a short row — Transfer
 * when the server names a `transfer_from`, else Create PO — before the ⋯ menu. Selecting rows
 * brings up the BulkActionBar, driven by `POST /inventory/replenishment/quote`.
 *
 * Every figure, state, count and suggestion is the server's; nothing is computed here (rule 1).
 * Location, tab and search live in the URL (`?location=2&state=low&q=lego`). The list has a
 * fixed server order: `/inventory/stock` refuses `sort`.
 */
export function InventoryPage() {
    const { t, locale } = useI18n();
    const { data: me } = useMe();
    const wide = useWide();
    const [params, setParams] = useSearchParams();
    // No ?location: the sidebar's working branch when it is not the default (multiple branches only).
    const working = useWorkingBranch();
    const fallback = working.multi && working.current && !working.current.is_default ? String(working.current.id) : '';
    const location = /^\d+$/.test(params.get('location') ?? '') ? params.get('location')! : fallback;
    const stateParam = params.get('state');
    const state: StockState | '' = stockStates.includes(stateParam as StockState) ? (stateParam as StockState) : '';
    const tab: TabKey = state || 'all';
    const q = (params.get('q') ?? '').trim();
    const [search, setSearch] = useState(q);
    const debounced = useDebounced(search.trim());
    const searchRef = useRef<HTMLInputElement>(null);
    useSlashFocus(searchRef);

    const summary = useInventorySummary(location);
    const stock = useStock({ location, state, search: q });
    const rows = useMemo(() => stock.data?.pages.flatMap((page) => page.data) ?? [], [stock.data]);
    const [adjust, setAdjust] = useState<Adjust>(null);
    const [transfer, setTransfer] = useState<Transfer>(null);
    const [flash, setFlash] = useState<number | null>(null);
    const [selected, setSelected] = useState<Set<number>>(() => new Set());

    const canAdjust = can(me, 'inventory.adjust');
    const canTransfer = can(me, 'inventory.transfer');
    const canView = can(me, 'inventory.view');
    const canCreatePo = can(me, 'purchasing.create');
    const pending = useAdjustments({ status: 'pending' }, canView).data?.pages[0]?.meta.counts.pending ?? 0;
    const alertCounts = useAlerts({ kind: '' }, canView).data?.pages[0]?.meta.counts;
    const drift = (alertCounts?.ledger_drift ?? 0) + (alertCounts?.reserved_drift ?? 0);
    const viewCost = can(me, 'catalog.view_cost');
    const data = summary.data;
    const locations = data?.locations ?? [];
    const here = locations.find((l) => l.id === data?.location_id);
    const nameOf = (l: InventoryLocation) => (locale === 'bn' ? (l.name_bn ?? l.name) : l.name);
    const hereName = here ? nameOf(here) : '';
    const multi = locations.length > 1;

    const setParam = (key: string, value: string) =>
        setParams(
            (current) => {
                const next = new URLSearchParams(current);
                if (value) next.set(key, value);
                else next.delete(key);
                return next;
            },
            { replace: true },
        );

    // The typed search reaches the URL (and so the API) once typing pauses.
    useEffect(() => {
        if (debounced !== q) setParam('q', debounced);
        // eslint-disable-next-line react-hooks/exhaustive-deps -- debounced search to URL; the setter is rebuilt each render
    }, [debounced]);
    // Back / forward or a cleared filter: the field follows the URL.
    useEffect(() => {
        if (q !== search.trim() && q !== debounced) setSearch(q);
        // eslint-disable-next-line react-hooks/exhaustive-deps -- debounced search to URL; the setter is rebuilt each render
    }, [q]);
    // A selection belongs to one list: another branch, tab or search starts afresh.
    useEffect(() => setSelected(new Set()), [location, state, q]);

    // A saved adjustment or transfer: every inventory query is invalidated (api.ts), the row
    // refreshes in place, and it is briefly highlighted so the eye finds it again.
    useEffect(() => {
        if (flash === null) return;
        const id = window.setTimeout(() => setFlash(null), 2400);
        return () => window.clearTimeout(id);
    }, [flash]);

    const openTransfer = (row: StockRow | null) => {
        if (!data) return;
        const from = row?.transfer_from;
        // The server's suggestion: from the branch with the most spare, its quantity, into this one.
        if (from) setTransfer({ fromId: from.location_id, toId: data.location_id, variantId: row.variant_id, quantity: from.quantity });
        else setTransfer({ fromId: data.location_id, toId: null, variantId: row?.variant_id ?? null, quantity: null });
    };

    // `?transfer={id}` (Store settings › Branch setup, a branch blocking a single shop): open the
    // transfer dialog from that branch to the default location, then drop the parameter.
    const transferFrom = params.get('transfer');
    useEffect(() => {
        if (transferFrom === null || !data) return;
        const fromId = /^\d+$/.test(transferFrom) ? Number(transferFrom) : null;
        const home = locations.find((l) => l.is_default);
        if (fromId !== null && canTransfer && multi && locations.some((l) => l.id === fromId)) {
            setTransfer({ fromId, toId: home && home.id !== fromId ? home.id : null, variantId: null, quantity: null });
        }
        setParam('transfer', '');
        // eslint-disable-next-line react-hooks/exhaustive-deps -- runs once per mount by design
    }, [transferFrom, data, canTransfer, multi]);

    const ledgerPath = (row: StockRow) => `/inventory/movements?variant=${row.variant_id}&sku=${encodeURIComponent(row.sku)}${location ? `&location=${location}` : ''}`;
    // Create PO: the PO form searches the SKU (`?sku=`), and the line travels as router state with the server's order quantity.
    const poLink = (row: StockRow) => ({
        to: `/purchasing/new?sku=${encodeURIComponent(row.sku)}`,
        state: { restock: { location_id: data?.location_id ?? null, lines: row.order_quantity > 0 ? [{ row, quantity: row.order_quantity }] : [] } },
    });
    const branchName = (id: number, code: string) => {
        const l = locations.find((x) => x.id === id);
        return l ? nameOf(l) : code.toUpperCase();
    };

    const rowItems = (row: StockRow): RowMenuItem[] => {
        const items: RowMenuItem[] = [];
        if (canTransfer && multi) {
            const from = row.transfer_from;
            items.push(
                from
                    ? {
                          key: 'transfer',
                          label: t('inventory.action.transferIn', { count: formatUnits(from.quantity), branch: branchName(from.location_id, from.code) }),
                          hint: t('inventory.menu.transferHint', { branch: branchName(from.location_id, from.code), count: formatUnits(from.available) }),
                          suggested: true,
                          icon: <ArrowsLeftRightIcon size={16} />,
                          onSelect: () => openTransfer(row),
                      }
                    : { key: 'transfer', label: t('inventory.action.transfer'), hint: t('inventory.menu.transferAnyHint'), icon: <ArrowsLeftRightIcon size={16} />, onSelect: () => openTransfer(row) },
            );
        }
        if (canAdjust) items.push({ key: 'adjust', label: t('inventory.action.adjust'), hint: t('inventory.menu.adjustHint'), icon: <SlidersHorizontalIcon size={16} />, onSelect: () => setAdjust({ reason: 'damage', row }) });
        // Open POs already covering the shortfall: the server suggests 0 (covered_by_incoming), so the hint says why;
        // the item stays for a deliberate extra order, with nothing prefilled.
        if (canCreatePo && isShort(row))
            items.push({
                key: 'po',
                label: t('inventory.menu.po'),
                hint: row.covered_by_incoming ? t('inventory.menu.poCoveredHint', { count: formatUnits(row.incoming) }) : t('inventory.menu.poHint'),
                icon: <PlusCircleIcon size={16} />,
                to: poLink(row).to,
            });
        items.push({ key: 'ledger', label: t('inventory.action.ledger'), hint: t('inventory.menu.ledgerHint'), icon: <RowsIcon size={16} />, to: ledgerPath(row), dividerBefore: items.length > 0 });
        return items;
    };

    /**
     * The inline fix before the ⋯ (healthy rows get none): Transfer when the server names a source, else Create PO —
     * or "N already on order" when open purchase orders already cover the shortfall.
     */
    const inlineAction = (row: StockRow): ReactNode => {
        const from = row.transfer_from;
        if (multi && canTransfer && from) {
            const full = t('inventory.action.transferIn', { count: formatUnits(from.quantity), branch: branchName(from.location_id, from.code) });
            return (
                <Button variant="outline" size="sm" aria-label={full} title={full} onClick={() => openTransfer(row)}>
                    <ArrowsLeftRightIcon size={16} aria-hidden />
                    {t('inventory.action.transfer')}
                </Button>
            );
        }
        if (canCreatePo && isShort(row) && row.covered_by_incoming) {
            // Owner decision 2026-11-29: never re-order stock that is already coming — say why instead of Create PO.
            return (
                <span className="t-admin-caption whitespace-nowrap text-fg-secondary" title={t('inventory.onOrderHint')}>
                    {t('inventory.onOrder', { count: formatUnits(row.incoming) })}
                </span>
            );
        }
        if (canCreatePo && isShort(row)) {
            const link = poLink(row);
            return (
                <Link to={link.to} state={link.state} className={buttonClass('outline', 'sm')}>
                    <PlusCircleIcon size={16} aria-hidden />
                    {t('inventory.createPo')}
                </Link>
            );
        }
        return null;
    };

    // Selection: of loaded rows only, at most the quote's cap.
    const selectedRows = rows.filter((r) => selected.has(r.variant_id));
    const selectable = rows.slice(0, MAX_SELECTION);
    const allSelected = selectable.length > 0 && selectable.every((r) => selected.has(r.variant_id));
    const toggle = (id: number) =>
        setSelected((current) => {
            const next = new Set(current);
            if (next.has(id)) next.delete(id);
            else if (next.size < MAX_SELECTION) next.add(id);
            return next;
        });
    const toggleAll = () => setSelected(allSelected ? new Set() : new Set(selectable.map((r) => r.variant_id)));
    const headerBox = useRef<HTMLInputElement>(null);
    useEffect(() => {
        if (headerBox.current) headerBox.current.indeterminate = selectedRows.length > 0 && !allSelected;
    });
    const total = data?.counts[tab];
    const selectAll =
        selectedRows.length > 0 && !allSelected
            ? {
                  label: stock.hasNextPage || q ? t('inventory.bulk.selectShown', { count: formatUnits(selectable.length) }) : t(selectAllKey[tab], { count: formatUnits(selectable.length) }),
                  onSelect: () => setSelected(new Set(selectable.map((r) => r.variant_id))),
              }
            : null;

    const headerActions = wide ? (
        <>
            <Link to="/inventory/restock" className={buttonClass('ghost')}>
                <MagicWandIcon size={16} aria-hidden />
                {t('aiRestock.navLink')}
            </Link>
            {multi && canTransfer && data && (
                <Button variant="outline" onClick={() => openTransfer(null)}>
                    <ArrowsLeftRightIcon size={16} aria-hidden />
                    {t('inventory.transferStock')}
                </Button>
            )}
            {canAdjust && (
                <>
                    <Button variant="outline" onClick={() => setAdjust({ reason: 'recount', row: null })}>
                        <ListChecksIcon size={16} aria-hidden />
                        {t('inventory.stockCount')}
                    </Button>
                    <Button onClick={() => setAdjust({ reason: 'damage', row: null })}>
                        <SlidersHorizontalIcon size={16} aria-hidden />
                        {t('inventory.newAdjustment')}
                    </Button>
                </>
            )}
        </>
    ) : (
        // Below 640: the primary action stays a button, the rest go behind one ⋯.
        <>
            {canAdjust && (
                <Button onClick={() => setAdjust({ reason: 'damage', row: null })}>
                    <SlidersHorizontalIcon size={16} aria-hidden />
                    {t('inventory.newAdjustment')}
                </Button>
            )}
            <ActionMenu
                label={t('inventory.moreActions')}
                variant="outline"
                size="md"
                items={[
                    { key: 'restock', label: t('aiRestock.navLink'), icon: <MagicWandIcon size={16} aria-hidden />, to: '/inventory/restock' },
                    ...(multi && canTransfer && data
                        ? [{ key: 'transfer', label: t('inventory.transferStock'), icon: <ArrowsLeftRightIcon size={16} aria-hidden />, onSelect: () => openTransfer(null) }]
                        : []),
                    ...(canAdjust ? [{ key: 'count', label: t('inventory.stockCount'), icon: <ListChecksIcon size={16} aria-hidden />, onSelect: () => setAdjust({ reason: 'recount', row: null }) }] : []),
                ]}
            />
        </>
    );

    const updatedAt = Math.max(stock.dataUpdatedAt, summary.dataUpdatedAt);
    const refreshing = (stock.isFetching && !stock.isFetchingNextPage) || summary.isFetching;
    const refresh = () => {
        void summary.refetch();
        void stock.refetch();
    };
    const commitSearch = () => {
        const term = search.trim();
        if (term !== q) setParam('q', term);
        // A scanner types the next code straight after Enter: select it so the next scan replaces it.
        searchRef.current?.select();
    };
    const clearSearch = () => {
        setSearch('');
        setParam('q', '');
        searchRef.current?.focus();
    };

    // "Showing 5 of 412 …": the summary's per-tab count. A search has no total (cursor pages): the loaded count only.
    const footerSummary = q
        ? t(stock.hasNextPage ? 'inventory.footer.searchMore' : 'inventory.footer.search', { shown: formatUnits(rows.length), location: hereName })
        : total !== undefined
          ? t(footerKey[tab], { shown: formatUnits(rows.length), total: formatUnits(total), location: hereName })
          : '';

    // Table from 1280 (xl); below it each row is a card.
    const cell = `${dataTable.td.replace('h-15', 'xl:h-17')} max-xl:h-auto max-xl:p-0`;
    const figure = `${cell} t-admin-num tabular xl:text-end max-xl:flex max-xl:min-w-0 max-xl:grow max-xl:basis-20 max-xl:flex-col max-xl:gap-0.5 max-xl:order-6`;
    const kpiCols = viewCost && data?.total_value !== undefined ? 'lg:grid-cols-5' : 'lg:grid-cols-4';

    const emptyView = (() => {
        if (q)
            return (
                <EmptyState
                    reason="notFound"
                    className="w-full max-w-105 border-transparent"
                    title={t('inventory.emptySearch', { term: q })}
                    body={t('inventory.emptySearchBody')}
                    actions={
                        <Button variant="outline" onClick={clearSearch}>
                            {t('inventory.clearSearch')}
                        </Button>
                    }
                />
            );
        if (state === 'out') {
            const low = data?.counts.low ?? 0;
            return (
                <EmptyState
                    reason="allClear"
                    className="w-full max-w-105 border-transparent"
                    title={t('inventory.emptyFiltered')}
                    body={low > 0 ? t('inventory.empty.outNext', { location: hereName, count: formatUnits(low) }) : t('inventory.empty.out', { location: hereName })}
                    actions={
                        low > 0 ? (
                            <Button variant="outline" onClick={() => setParam('state', 'low')}>
                                {t('inventory.empty.showLow')}
                            </Button>
                        ) : undefined
                    }
                />
            );
        }
        if (state)
            return (
                <EmptyState
                    reason="allClear"
                    className="w-full max-w-105 border-transparent"
                    title={t('inventory.emptyFiltered')}
                    body={t('inventory.empty.state', { location: hereName })}
                    actions={
                        <Button variant="outline" onClick={() => setParam('state', '')}>
                            {t('inventory.empty.showAll')}
                        </Button>
                    }
                />
            );
        return <EmptyState className="w-full max-w-105 border-transparent" title={t('inventory.empty')} body={t('inventory.emptyBody')} />;
    })();

    return (
        <section className={`flex flex-col gap-6 max-sm:gap-4 ${selectedRows.length > 0 ? 'pb-24' : ''}`}>
            <ContentHeader
                breadcrumb={[{ label: t('catalog.crumb') }, { label: t('inventory.crumb') }]}
                title={t('inventory.title')}
                subtitle={data && (multi ? t('inventory.subtitle', { count: locations.length }) : t('inventory.subtitleOne', { location: hereName }))}
                actions={headerActions}
            />

            {pending > 0 && (
                <div className="flex flex-wrap items-center gap-3 rounded-sm border border-feedback-warning bg-warning-subtle px-4 py-2.5" aria-live="polite">
                    <WarningCircleIcon size={18} aria-hidden className="shrink-0 text-feedback-warning" />
                    <p className="min-w-0 flex-1 t-admin-body text-fg-primary">{t('inventory.notice.pending', { count: formatUnits(pending) })}</p>
                    <Link to="/inventory/adjustments" className={buttonClass('outline', 'sm')}>
                        {t('inventory.notice.reviewAdjustments')}
                    </Link>
                </div>
            )}
            {/* Not drawn on B · 48: the drift notice keeps the same shape in the danger tint. */}
            {drift > 0 && (
                <div className="flex flex-wrap items-center gap-3 rounded-sm border border-line-danger bg-danger-subtle px-4 py-2.5" aria-live="polite">
                    <WarningCircleIcon size={18} aria-hidden className="shrink-0 text-feedback-danger" />
                    <p className="min-w-0 flex-1 t-admin-body-strong text-fg-primary">{t('inventory.notice.drift', { count: formatUnits(drift) })}</p>
                    <Link to="/inventory/alerts" className={buttonClass('outline', 'sm')}>
                        {t('inventory.notice.reviewAlerts')}
                    </Link>
                </div>
            )}

            {summary.isError ? (
                <QueryError error={summary.error} onRetry={() => void summary.refetch()} />
            ) : data ? (
                <>
                    <div className={`grid grid-cols-3 items-start gap-3 sm:gap-4 ${kpiCols}`}>
                        {viewCost && data.total_value !== undefined && data.value !== undefined && (
                            <KpiCard
                                className="col-span-3 lg:col-span-1"
                                icon={CoinsIcon}
                                tone="brand"
                                label={t('inventory.stat.value')}
                                value={
                                    // The figure opens the full valuation report (by variant, branch and category).
                                    <Link to="/inventory/valuation" title={t('inventory.stat.valueLink')} className="t-admin-currency-num-lg hover:underline">
                                        {TAKA}
                                        {formatMoney(data.total_value)}
                                        <span className="sr-only"> — {t('inventory.stat.valueLink')}</span>
                                    </Link>
                                }
                                hint={
                                    multi ? (
                                        <>
                                            {t('inventory.stat.valueHint', { units: formatUnits(data.on_hand), location: hereName })}
                                            <Taka amount={data.value} signClass="t-admin-currency-caption" />
                                        </>
                                    ) : (
                                        t('inventory.stat.valueHintOne', { units: formatUnits(data.on_hand), location: hereName })
                                    )
                                }
                            />
                        )}
                        <KpiCard
                            className="col-span-3 lg:col-span-1"
                            icon={StackIcon}
                            tone="neutral"
                            label={t('inventory.stat.units')}
                            value={<span className="t-admin-num-lg">{formatUnits(data.on_hand)}</span>}
                            hint={t('inventory.stat.unitsHint', { location: hereName })}
                        />
                        <KpiCard
                            icon={WarningIcon}
                            tone="warning"
                            compact
                            label={t('inventory.stat.low')}
                            value={<span className="t-admin-num-lg">{formatUnits(data.counts.low)}</span>}
                            hint={t('inventory.stat.lowHint')}
                            active={state === 'low'}
                            onClick={() => setParam('state', state === 'low' ? '' : 'low')}
                        />
                        {/* Nothing out: a quiet card, not a shortcut to an empty tab (B · 48 "Out of stock, all clear"). */}
                        <KpiCard
                            icon={XCircleIcon}
                            tone={data.counts.out === 0 ? 'neutral' : 'danger'}
                            compact
                            label={t('inventory.stat.out')}
                            value={<span className="t-admin-num-lg">{formatUnits(data.counts.out)}</span>}
                            hint={data.counts.out === 0 ? '—' : t('inventory.stat.outHint')}
                            active={state === 'out'}
                            onClick={data.counts.out === 0 && state !== 'out' ? undefined : () => setParam('state', state === 'out' ? '' : 'out')}
                        />
                        <KpiCard
                            icon={PackageIcon}
                            tone="info"
                            compact
                            label={t('inventory.stat.reserved')}
                            value={<span className="t-admin-num-lg">{formatUnits(data.reserved)}</span>}
                            hint={t('inventory.stat.reservedHint')}
                        />
                    </div>

                    {multi && <LocationCards locations={locations} selected={data.location_id} showValue={viewCost} onSelect={(id) => setParam('location', fallback === '' && locations.find((l) => l.id === id)?.is_default ? '' : String(id))} />}
                </>
            ) : (
                <div aria-hidden className="grid grid-cols-3 gap-3 sm:gap-4 lg:grid-cols-5">
                    {[0, 1, 2, 3, 4].map((i) => (
                        <div key={i} className={`h-32 rounded-md bg-skeleton motion-safe:animate-pulse max-sm:h-20 ${i < 2 ? 'col-span-3 lg:col-span-1' : ''}`} />
                    ))}
                </div>
            )}

            {/* B · 48 "Stock" 687:55270: tabs, search and table in one card. `overflow-clip` keeps the sticky header working. */}
            <div className={dataTable.card.replace('overflow-hidden', 'overflow-clip')}>
                <div className="flex flex-col px-4 pt-1">
                    <div role="group" aria-label={t('inventory.tabs')} className="scrollbar-none -mx-4 flex gap-0.5 overflow-x-auto border-b border-line-default px-4 sm:mx-0 sm:px-0">
                        {tabs.map((tb) => (
                            <TabButton key={tb.count} active={state === tb.value} label={t(tb.label)} count={data?.counts[tb.count]} onClick={() => setParam('state', tb.value)} />
                        ))}
                    </div>
                    {/* The search is a server filter (`filter[search]`), never a filter over loaded rows. */}
                    <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-3">
                        <SearchField
                            ref={searchRef}
                            label={t('inventory.search.label')}
                            placeholder={t('inventory.search.placeholder')}
                            shortcut="/"
                            aria-keyshortcuts="/"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                    commitSearch();
                                } else if (event.key === 'Escape' && search) {
                                    event.preventDefault();
                                    clearSearch();
                                }
                            }}
                            enterKeyHint="search"
                            autoComplete="off"
                            spellCheck={false}
                            className="w-full sm:w-96"
                        />
                        <div className="flex items-center gap-2 t-admin-caption text-fg-tertiary tabular">
                            {updatedAt > 0 && <span>{t('inventory.updated', { time: dhakaWhen(updatedAt, locale).time })}</span>}
                            <Button variant="ghost" size="sm" onClick={refresh} disabled={refreshing} aria-label={refreshing ? t('inventory.refreshing') : t('inventory.refresh')}>
                                <ArrowClockwiseIcon size={16} aria-hidden className={refreshing ? 'motion-safe:animate-spin' : ''} />
                                <span className="max-sm:sr-only">{t('inventory.refresh')}</span>
                            </Button>
                        </div>
                    </div>
                </div>

                {stock.isError ? (
                    <div className="border-t border-line-default p-4">
                        <QueryError error={stock.error} onRetry={() => void stock.refetch()} />
                    </div>
                ) : stock.isPending ? (
                    <SkeletonRows label={t('common.loading')} />
                ) : rows.length === 0 ? (
                    <div className="flex justify-center border-t border-line-default px-4 py-14">{emptyView}</div>
                ) : (
                    <div className={`transition-opacity duration-150 ease-standard ${stock.isPlaceholderData ? 'opacity-60' : ''}`} aria-busy={stock.isPlaceholderData}>
                        <table className={`${dataTable.table} xl:table-fixed max-xl:block`}>
                            <thead className={`hidden xl:table-header-group ${dataTable.head} sticky top-15 z-10`}>
                                <tr className="border-y border-line-default">
                                    <th scope="col" className="h-10 w-11 ps-4 align-middle">
                                        <input ref={headerBox} type="checkbox" checked={allSelected} onChange={toggleAll} aria-label={t('inventory.selectPage')} className="block size-4.5 accent-brand" />
                                    </th>
                                    <Th>{t('inventory.col.product')}</Th>
                                    <Th className="w-28">{t('inventory.col.status')}</Th>
                                    <Th className="w-40">{t('inventory.col.available')}</Th>
                                    <Th end className="w-19">
                                        {t('inventory.col.onHand')}
                                    </Th>
                                    <Th end className="w-20">
                                        {t('inventory.col.reserved')}
                                    </Th>
                                    <Th end className="w-22">
                                        {t('inventory.col.incoming')}
                                    </Th>
                                    {multi && <Th className="w-31">{t('inventory.col.elsewhere')}</Th>}
                                    {viewCost && (
                                        <Th end className="w-25">
                                            {t('inventory.col.avgCost')}
                                        </Th>
                                    )}
                                    <th scope="col" className={`${dataTable.th} w-40`}>
                                        <span className="sr-only">{t('inventory.col.actions')}</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="max-xl:block">
                                {rows.map((row) => {
                                    const name = variantLabel(row, locale);
                                    const checked = selected.has(row.variant_id);
                                    return (
                                        <tr
                                            key={row.variant_id}
                                            aria-selected={checked}
                                            className={`flex flex-wrap items-center gap-x-4 gap-y-3 border-t border-line-default px-4 py-3 transition-colors duration-300 ease-standard xl:table-row xl:p-0 ${
                                                checked || flash === row.variant_id ? 'bg-brand-subtle' : 'hover:bg-subtle'
                                            }`}
                                        >
                                            <td className="align-middle max-xl:order-0 xl:ps-4">
                                                <input
                                                    type="checkbox"
                                                    checked={checked}
                                                    disabled={!checked && selected.size >= MAX_SELECTION}
                                                    title={!checked && selected.size >= MAX_SELECTION ? t('inventory.bulk.max', { count: formatUnits(MAX_SELECTION) }) : undefined}
                                                    onChange={() => toggle(row.variant_id)}
                                                    aria-label={t('inventory.select', { name })}
                                                    className="block size-4.5 accent-brand"
                                                />
                                            </td>
                                            <td className={`min-w-0 max-xl:order-1 max-xl:flex-1 max-xl:basis-0 ${cell}`}>
                                                <VariantCell row={row} />
                                            </td>
                                            <td className={`${cell} max-xl:order-5`}>
                                                <StockStatusChip state={row.state} />
                                            </td>
                                            <td className={`${cell} max-xl:order-5 max-xl:grow`}>
                                                <span className="sr-only">{t('inventory.col.available')} </span>
                                                <AvailableLevel row={row} />
                                            </td>
                                            <td className={figure}>
                                                <Label text={t('inventory.col.onHand')} />
                                                {formatUnits(row.on_hand)}
                                            </td>
                                            <td className={`${figure} text-fg-secondary`}>
                                                <Label text={t('inventory.col.reserved')} />
                                                {formatUnits(row.reserved)}
                                            </td>
                                            <td className={`${figure} text-fg-secondary`} title={row.incoming > 0 ? t('inventory.incomingHint') : undefined}>
                                                <Label text={t('inventory.col.incoming')} />
                                                {row.incoming > 0 ? (
                                                    <span className="inline-flex flex-col items-end">
                                                        {formatUnits(row.incoming)}
                                                        {row.incoming_expected && <span className="t-admin-caption text-fg-tertiary">{t('inventory.incomingBy', { day: dhakaWhen(`${row.incoming_expected}T00:00:00+06:00`, locale).day })}</span>}
                                                    </span>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                            {multi && (
                                                <td className={`${cell} max-xl:order-7 max-xl:basis-full`}>
                                                    <Label text={t('inventory.col.elsewhere')} />
                                                    <BranchChips row={row} locations={locations} />
                                                </td>
                                            )}
                                            {viewCost && (
                                                <td className={`${figure} whitespace-nowrap`}>
                                                    <Label text={t('inventory.col.avgCost')} />
                                                    {row.unit_cost !== undefined ? <Taka amount={row.unit_cost} /> : '—'}
                                                </td>
                                            )}
                                            <td className={`${cell} max-xl:order-3 xl:pe-3`}>
                                                <div className="flex items-center justify-end gap-2">
                                                    {inlineAction(row)}
                                                    <RowMenu
                                                        label={t('inventory.rowMenu', { name })}
                                                        title={name}
                                                        meta={t('inventory.menu.meta', { sku: row.sku, count: formatUnits(row.available), location: hereName })}
                                                        items={rowItems(row)}
                                                    />
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}

                {rows.length > 0 && !stock.isError && (
                    <DataTableFooter summary={footerSummary}>
                        {stock.hasNextPage && (
                            <Button variant="outline" size="sm" onClick={() => void stock.fetchNextPage()} disabled={stock.isFetchingNextPage}>
                                {stock.isFetchingNextPage ? t('common.loading') : t('common.loadMore')}
                            </Button>
                        )}
                    </DataTableFooter>
                )}
            </div>

            {data && selectedRows.length > 0 && (
                <BulkBar
                    rows={selectedRows}
                    locationId={data.location_id}
                    locations={locations}
                    multi={multi}
                    canTransfer={canTransfer}
                    canCreatePo={canCreatePo}
                    selectAll={selectAll}
                    exportHref={(format) => stockExportUrl({ location: String(data.location_id), state, search: q }, format)}
                    onClear={() => setSelected(new Set())}
                    onTransferred={(ids) => {
                        setSelected(new Set());
                        if (ids[0] !== undefined) setFlash(ids[0]);
                    }}
                />
            )}

            {data && (
                <AdjustmentDialog
                    open={adjust !== null}
                    onClose={() => setAdjust(null)}
                    row={adjust?.row ?? null}
                    initialReason={adjust?.reason ?? 'damage'}
                    locations={locations}
                    locationId={data.location_id}
                    onSaved={setFlash}
                />
            )}
            {data && multi && (
                <TransferDialog
                    open={transfer !== null}
                    onClose={() => setTransfer(null)}
                    locations={locations}
                    fromId={transfer?.fromId ?? data.location_id}
                    toId={transfer?.toId ?? null}
                    variantId={transfer?.variantId ?? null}
                    quantity={transfer?.quantity ?? null}
                    onSaved={setFlash}
                />
            )}
        </section>
    );
}

/** Placeholder rows while the first page loads: the table's shape, not a blank card. Not a table, so nothing reads it as data. */
function SkeletonRows({ label }: { label: string }) {
    return (
        <div aria-busy="true">
            <span className="sr-only">{label}</span>
            <div aria-hidden className="h-10 border-t border-line-default bg-subtle max-xl:hidden" />
            {[0, 1, 2, 3, 4, 5].map((i) => (
                <div key={i} aria-hidden className="flex items-center gap-4 border-t border-line-default px-4 py-3">
                    <div className="size-10 shrink-0 rounded-xs-plus bg-skeleton motion-safe:animate-pulse" />
                    <div className="flex min-w-0 flex-1 flex-col gap-2">
                        <div className="h-3.5 w-3/5 rounded-xs bg-skeleton motion-safe:animate-pulse" />
                        <div className="h-3 w-2/5 rounded-xs bg-skeleton motion-safe:animate-pulse" />
                    </div>
                    <div className="h-5.5 w-20 rounded-xs bg-skeleton motion-safe:animate-pulse max-sm:hidden" />
                    <div className="h-3.5 w-24 rounded-xs bg-skeleton motion-safe:animate-pulse max-md:hidden" />
                </div>
            ))}
        </div>
    );
}

/** Column name over a value on the stacked (below xl) row; hidden where the header shows. */
function Label({ text }: { text: string }) {
    return <span className="t-admin-caption text-fg-tertiary xl:hidden max-xl:me-1.5">{text}</span>;
}

function Th({ children, end, className = '' }: { children: ReactNode; end?: boolean; className?: string }) {
    return (
        <th scope="col" className={`${end ? dataTable.th.replace('text-start', 'text-end') : dataTable.th} ${className}`}>
            {children}
        </th>
    );
}
