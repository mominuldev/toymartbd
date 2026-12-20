import { useEffect, useMemo, useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import {
    ArrowLeftIcon,
    ArrowRightIcon,
    ArrowSquareOutIcon,
    CalendarBlankIcon,
    CheckIcon,
    CopyIcon,
    FunnelIcon,
    PlusIcon,
    PrinterIcon,
    ReceiptIcon,
    ShieldWarningIcon,
    TruckIcon,
    WarningIcon,
    TagIcon,
} from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { can, useMe } from '@/lib/auth';
import type { ActionMenuItem } from '@/components/ui/ActionMenu';
import { Button, buttonClass } from '@/components/ui/Button';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { DataTableFooter, dataTable } from '@/components/ui/DataTable';
import { EmptyState } from '@/components/ui/EmptyState';
import { KpiCard } from '@/components/ui/KpiCard';
import { QueryError } from '@/components/ui/QueryError';
import { SearchField } from '@/components/ui/SearchField';
import { Select } from '@/components/ui/Select';
import { useToast } from '@/components/ui/Toast';
import { ApiError } from '@/lib/api';
import {
    paymentStatuses,
    riskLevels,
    sources,
    useBulkConfirm,
    useOrders,
    type BoardFilters,
    type BoardTab,
    type BulkResult,
    type OrderRow,
    type OrderSource,
    type PaymentStatus,
    type RiskLevel,
} from './api';
import { openInvoices, openOrderLabels, useBulkPack } from './composeApi';
import { useBulkFulfil, type FulfilMove } from './fulfilmentApi';
import { CourierBookingPanel } from '@/features/couriers';
import { dhakaDate, rangeLabel } from './format';
import { paymentLabel, sourceLabel } from './parts';
import { useDebouncedValue } from '@/lib/useDebouncedValue';
import { LABEL_STATUSES, tabs, ranges, type Range, bookable, type OptionalColumn, pick, useHiddenColumns } from './boardModel';
import { useDesktop, ColumnPicker, StatusTabs, ChipTabs, OrderCardView, FilterSelect, OrderRowView, Th } from './BoardParts';
import { BulkActionBar } from './BoardBulkActionBar';

/**
 * Order board (Figma Premium pass "B · 02 Orders board" 370:66862, row menu 371:67709): the
 * ContentHeader with the date range, four KpiCards (Orders · Pending · Verify · Ready to ship,
 * the server's board counts — the same numbers the tabs show), status AdminTabs with the
 * Anomalies pill at the end, and one table card holding the filter bar, the DataTable with a
 * ⋯ row menu, and the pager. The floating BulkActionBar 193:740 handles selections. Every
 * filter is a server-side allowlisted parameter; the URL carries all of it (`?tab=pending&risk=high`).
 */
export function OrdersPage() {
    const { t } = useI18n();
    const { data: me } = useMe();
    const toast = useToast();
    const [params, setParams] = useSearchParams();
    const tab = (pick(params.get('tab'), [...tabs, 'anomalies'] as BoardTab[], 'all') || 'all') as BoardTab;
    const range = (pick(params.get('range'), ranges, 'all') || 'all') as Range;
    const [search, setSearch] = useState(params.get('q') ?? '');
    const debounced = useDebouncedValue(search.trim(), 250);
    const cursor = params.get('cursor');
    const today = dhakaDate(0);
    const desktop = useDesktop();
    const [filtersOpen, setFiltersOpen] = useState(false);
    const [hidden, toggleColumn] = useHiddenColumns(me?.id);
    const shows = (column: OptionalColumn) => !hidden.has(column);

    const filters: BoardFilters = useMemo(
        () => ({
            tab,
            payment: pick(params.get('payment'), paymentStatuses, '') as PaymentStatus | '',
            source: pick(params.get('source'), sources, '') as OrderSource | '',
            risk: pick(params.get('risk'), riskLevels, '') as RiskLevel | '',
            from: range === 'all' ? '' : dhakaDate(Number(range) - 1),
            to: range === 'all' ? '' : today,
            search: params.get('q') ?? '',
            onlyAnomalies: params.get('anomalies') === '1',
        }),
        [params, tab, range, today],
    );
    const orders = useOrders(filters, cursor);
    const bulk = useBulkConfirm();
    const [selected, setSelected] = useState<Set<number>>(new Set());
    const [result, setResult] = useState<{ done: number; failed: BulkResult[] } | null>(null);
    const canConfirm = can(me, 'orders.confirm');
    const pack = useBulkPack();
    const [printing, setPrinting] = useState(false);
    const canPack = can(me, 'orders.update');
    // Manual fulfilment (P5, until Phase 6 courier booking): orders.update + shipments.book.
    const shipBulk = useBulkFulfil('ship');
    const deliverBulk = useBulkFulfil('deliver');
    const canFulfil = canPack && can(me, 'shipments.book');
    const canPrint = can(me, 'orders.view') && can(me, 'customers.view_pii');
    // P6: bulk courier submission from the board (orders.update + shipments.book), via the booking panel.
    const [booking, setBooking] = useState<number[] | null>(null);

    const rows = orders.data?.data ?? [];
    const counts = orders.data?.meta.counts ?? {};
    const next = orders.data?.meta.next_cursor ?? null;
    const prev = orders.data?.meta.prev_cursor ?? null;

    const setParam = (changes: Record<string, string>, keepCursor = false) =>
        setParams(
            (current) => {
                const nextParams = new URLSearchParams(current);
                for (const [key, value] of Object.entries(changes)) {
                    if (value) nextParams.set(key, value);
                    else nextParams.delete(key);
                }
                if (!keepCursor && !('cursor' in changes)) nextParams.delete('cursor');
                return nextParams;
            },
            { replace: true },
        );
    const pickTab = (value: BoardTab) => setParam({ tab: value === 'all' ? '' : value });

    useEffect(() => {
        if (debounced !== (params.get('q') ?? '')) setParam({ q: debounced });
        // eslint-disable-next-line react-hooks/exhaustive-deps -- debounced search to URL; the setter is rebuilt each render
    }, [debounced]);

    // A view change (another tab) clears the selection (admin spec, bulk selection rule).
    useEffect(() => {
        setSelected(new Set());
        setResult(null);
    }, [tab]);

    const toggle = (id: number) =>
        setSelected((current) => {
            const nextSet = new Set(current);
            if (nextSet.has(id)) nextSet.delete(id);
            else nextSet.add(id);
            return nextSet;
        });
    const allOnPage = rows.length > 0 && rows.every((row) => selected.has(row.id));
    const toggleAll = () => setSelected(allOnPage ? new Set() : new Set(rows.map((row) => row.id)));

    const confirmSelected = () => {
        const ids = [...selected];
        bulk.mutate(ids, {
            onSuccess: (response) => {
                const failed = response.data.filter((r) => r.outcome !== 'done');
                // Keep only the failures selected, so the operator can act on exactly those.
                setSelected(new Set(failed.map((r) => r.order_id)));
                setResult({ done: response.meta.done, failed });
                if (failed.length === 0) toast.notify(t('orders.bulk.allDone', { count: response.meta.done }));
            },
            onError: (error) => toast.notify(error instanceof ApiError ? error.problem.title : t('error.title'), 'danger'),
        });
    };

    const packSelected = () => {
        const ids = [...selected];
        pack.mutate(ids, {
            onSuccess: (response) => {
                const failed = response.data.filter((r) => r.outcome !== 'done');
                setSelected(new Set(failed.map((r) => r.order_id)));
                setResult({ done: response.meta.done, failed });
                if (failed.length === 0) toast.notify(t('orders.bulk.packedAll', { count: response.meta.done }));
            },
            onError: (error) => toast.notify(error instanceof ApiError ? error.problem.title : t('error.title'), 'danger'),
        });
    };

    const fulfilSelected = (move: FulfilMove) => {
        const ids = [...selected];
        (move === 'ship' ? shipBulk : deliverBulk).mutate(ids, {
            onSuccess: (response) => {
                const failed = response.data.filter((r) => r.outcome !== 'done');
                setSelected(new Set(failed.map((r) => r.order_id)));
                setResult({ done: response.meta.done, failed });
                if (failed.length === 0) toast.notify(t(move === 'ship' ? 'orders.bulk.shippedAll' : 'orders.bulk.deliveredAll', { count: response.meta.done }));
            },
            onError: (error) => toast.notify(error instanceof ApiError ? error.problem.title : t('error.title'), 'danger'),
        });
    };

    const [labelling, setLabelling] = useState(false);
    const printLabels = (ids: number[]) => {
        setLabelling(true);
        openOrderLabels(ids)
            .then(({ skipped }) => {
                if (skipped.length > 0) toast.notify(t('courierLabel.bulkSkipped', { count: skipped.length }), 'danger');
            })
            .catch((error: unknown) => toast.notify(error instanceof ApiError ? (error.problem.detail ?? error.problem.title) : t('courierLabel.failed'), 'danger'))
            .finally(() => setLabelling(false));
    };

    const print = (ids: number[]) => {
        setPrinting(true);
        openInvoices(ids)
            .then(({ missing, notInvoiced }) => {
                if (missing.length > 0) toast.notify(t('orders.invoice.missing', { count: missing.length }), 'danger');
                if (notInvoiced.length > 0) toast.notify(t('invoices.bulk.notInvoiced', { count: notInvoiced.length }), 'danger');
            })
            .catch((error: unknown) => toast.notify(error instanceof ApiError ? (error.problem.detail ?? error.problem.title) : t('orders.invoice.failed'), 'danger'))
            .finally(() => setPrinting(false));
    };

    /** The row menu's Confirm: the same server bulk endpoint with one order, so the state machine still decides. */
    const confirmOne = (row: OrderRow) =>
        bulk.mutate([row.id], {
            onSuccess: (response) => {
                const failure = response.data.find((r) => r.outcome !== 'done');
                if (failure) toast.notify(failure.detail ?? t(failure.outcome === 'not_found' ? 'orders.bulk.notFound' : 'orders.bulk.conflict'), 'danger');
                else toast.notify(t('orders.action.confirmed', { number: row.number }));
            },
            onError: (error) => toast.notify(error instanceof ApiError ? error.problem.title : t('error.title'), 'danger'),
        });

    const copyNumber = (row: OrderRow) => {
        const done = () => toast.notify(t('orders.row.copied', { number: row.number }));
        if (navigator.clipboard) void navigator.clipboard.writeText(row.number).then(done, () => toast.notify(t('orders.row.copyFailed'), 'danger'));
        else toast.notify(t('orders.row.copyFailed'), 'danger');
    };

    /** The ⋯ row menu (Figma ActionMenu 371:68992): only actions the board already offers, each behind its permission. */
    const rowMenu = (row: OrderRow): ActionMenuItem[] => [
        { key: 'open', label: t('orders.row.open'), icon: <ArrowSquareOutIcon size={16} aria-hidden />, to: `/orders/${row.id}` },
        ...(canConfirm && row.status === 'pending' ? [{ key: 'confirm', label: t('orders.action.confirm'), icon: <CheckIcon size={16} aria-hidden />, onSelect: () => confirmOne(row) }] : []),
        ...(canFulfil && bookable.has(row.status) ? [{ key: 'book', label: t('orders.bulk.bookCourier'), icon: <TruckIcon size={16} aria-hidden />, onSelect: () => setBooking([row.id]) }] : []),
        ...(canPrint ? [{ key: 'print', label: t('orders.invoice.print'), icon: <PrinterIcon size={16} aria-hidden />, onSelect: () => print([row.id]) }] : []),
        ...(canPrint && LABEL_STATUSES.has(row.status) ? [{ key: 'label', label: t('courierLabel.print'), icon: <TagIcon size={16} aria-hidden />, onSelect: () => printLabels([row.id]) }] : []),
        { key: 'copy', label: t('orders.row.copy'), icon: <CopyIcon size={16} aria-hidden />, onSelect: () => copyNumber(row) },
    ];

    const rangeText = (value: Range): string =>
        value === 'all' ? t('orders.range.all') : value === '1' ? t('orders.range.today', { range: rangeLabel(today, today) }) : t(`orders.range.${value}` as MessageKey, { range: rangeLabel(dhakaDate(Number(value) - 1), today) });

    const subtitleCount = counts.all ?? 0;
    const highRisk = rows.filter((row) => selected.has(row.id) && row.risk_level === 'high').length;
    const activeFilters = [filters.payment, filters.source, filters.risk, range === 'all' ? '' : range, filters.onlyAnomalies ? '1' : ''].filter(Boolean).length;
    const periodLabel = range === 'all' ? t('orders.kpi.orders') : t('orders.kpi.ordersIn', { range: rangeLabel(dhakaDate(Number(range) - 1), today) });

    const rangeSelect = (
        <label className="relative flex w-full sm:w-65">
            <span className="sr-only">{t('orders.range')}</span>
            <CalendarBlankIcon size={16} aria-hidden className="pointer-events-none absolute start-3 top-1/2 z-10 -translate-y-1/2 text-fg-secondary" />
            <Select className="w-full [&_select]:h-9 [&_select]:ps-9" value={range} onChange={(e) => setParam({ range: e.target.value === 'all' ? '' : e.target.value })}>
                {ranges.map((value) => (
                    <option key={value} value={value}>
                        {rangeText(value)}
                    </option>
                ))}
            </Select>
        </label>
    );

    const filterControls = (
        <>
            <FilterSelect label={t('orders.filter.payment')} value={filters.payment} onChange={(v) => setParam({ payment: v })} all={t('orders.filter.paymentAll')}>
                {paymentStatuses.map((value) => (
                    <option key={value} value={value}>
                        {t(paymentLabel(value))}
                    </option>
                ))}
            </FilterSelect>
            <FilterSelect label={t('orders.filter.source')} value={filters.source} onChange={(v) => setParam({ source: v })} all={t('orders.filter.sourceAll')}>
                {sources.map((value) => (
                    <option key={value} value={value}>
                        {t(sourceLabel(value))}
                    </option>
                ))}
            </FilterSelect>
            <FilterSelect label={t('orders.filter.risk')} value={filters.risk} onChange={(v) => setParam({ risk: v })} all={t('orders.filter.riskAll')}>
                {riskLevels.map((value) => (
                    <option key={value} value={value}>
                        {t(`orders.risk.level.${value}` as MessageKey)}
                    </option>
                ))}
            </FilterSelect>
            <label className="inline-flex items-center gap-2 px-2 t-admin-body whitespace-nowrap text-fg-primary">
                <button
                    type="button"
                    role="switch"
                    aria-checked={filters.onlyAnomalies}
                    onClick={() => setParam({ anomalies: filters.onlyAnomalies ? '' : '1' })}
                    className={`relative inline-flex h-5 w-9 shrink-0 items-center rounded-full p-0.5 transition-colors duration-150 ease-standard ${filters.onlyAnomalies ? 'bg-brand' : 'bg-line-strong'}`}
                >
                    <span aria-hidden className={`size-4 rounded-full bg-surface shadow-e1 transition-transform duration-150 ease-standard ${filters.onlyAnomalies ? 'translate-x-4' : 'translate-x-0'}`} />
                </button>
                {t('orders.filter.onlyAnomalies')}
            </label>
        </>
    );

    const searchField = (
        <SearchField
            label={t('orders.searchLabel')}
            placeholder={t('orders.searchPlaceholder')}
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            className={desktop ? 'min-w-56 flex-1' : 'min-w-0 flex-1'}
        />
    );

    /** Pending, Verify and Ready to ship are shortcuts to their tab; a second click goes back to All. */
    const shortcut = (value: BoardTab) => ({ active: tab === value, onClick: () => pickTab(tab === value ? 'all' : value) });
    const figure = (count: number | undefined) => <span className="t-admin-num-lg">{orders.data ? (count ?? 0) : '—'}</span>;

    const kpis = (
        <div role="group" aria-label={t('orders.kpi.label')} className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            <KpiCard
                icon={ReceiptIcon}
                tone="brand"
                compact
                label={periodLabel}
                value={figure(counts.all)}
                hint={t('orders.kpi.ordersHint', { channel: filters.source ? t(sourceLabel(filters.source)) : t('orders.kpi.allChannels') })}
            />
            <KpiCard icon={WarningIcon} tone="warning" compact label={t('orders.tab.pending')} value={figure(counts.pending)} hint={t('orders.kpi.pendingHint')} {...shortcut('pending')} />
            <KpiCard icon={ShieldWarningIcon} tone="danger" compact label={t('orders.tab.verify')} value={figure(counts.verify)} hint={t('orders.kpi.verifyHint')} {...shortcut('verify')} />
            <KpiCard icon={TruckIcon} tone="info" compact label={t('orders.tab.ready_to_ship')} value={figure(counts.ready_to_ship)} hint={t('orders.kpi.readyHint')} {...shortcut('ready_to_ship')} />
        </div>
    );

    const pager = (
        <>
            <Button variant="outline" size="sm" disabled={!prev} onClick={() => setParam({ cursor: prev ?? '' }, true)}>
                <ArrowLeftIcon size={16} aria-hidden />
                {t('orders.newer')}
            </Button>
            <Button variant="outline" size="sm" disabled={!next} onClick={() => setParam({ cursor: next ?? '' }, true)}>
                {t('orders.older')}
                <ArrowRightIcon size={16} aria-hidden />
            </Button>
        </>
    );

    const status = orders.isError ? (
        <QueryError error={orders.error} onRetry={() => void orders.refetch()} />
    ) : orders.isPending ? (
        <p className="t-admin-body text-fg-tertiary" aria-busy="true">
            {t('common.loading')}
        </p>
    ) : null;

    const desktopTable = (
        <div className={dataTable.card}>
            {/* Filter bar 370:66893: inside the table card, above the header row. */}
            <div className="flex flex-wrap items-center gap-2 border-b border-line-default px-4 py-3">
                {searchField}
                {filterControls}
                <ColumnPicker hidden={hidden} onToggle={toggleColumn} />
            </div>
            {status ? (
                <div className="p-4">{status}</div>
            ) : rows.length === 0 ? (
                <EmptyState reason="allClear" title={t('orders.empty')} body={t('orders.emptyBody')} className="rounded-none border-0" />
            ) : (
                <>
                    <div className="overflow-x-auto">
                        <table className={`${dataTable.table} table-fixed`}>
                            <thead className={dataTable.head}>
                                <tr className="border-b border-line-strong">
                                    <th scope="col" className={`${dataTable.th} w-10 px-0 text-center`}>
                                        {canConfirm && <input type="checkbox" checked={allOnPage} onChange={toggleAll} aria-label={t('orders.selectPage')} className="size-5 accent-brand" />}
                                    </th>
                                    {/* Percentage widths (from the Figma widths at 1440): every column grows with the screen, so a
                                        wide display has no empty band and no single giant column (owner, 2026-11-16). */}
                                    <Th className="w-[11%]">{t('orders.col.order')}</Th>
                                    {shows('placed') && <Th className="w-[9%]">{t('orders.col.placed')}</Th>}
                                    <Th className="w-[14%]">{t('orders.col.customer')}</Th>
                                    <Th end className="w-[8%]">
                                        {t('orders.col.total')}
                                    </Th>
                                    {shows('payment') && <Th className="hidden w-[10%] xl:table-cell">{t('orders.col.payment')}</Th>}
                                    <Th className="w-[18%]">{t('orders.col.status')}</Th>
                                    {shows('risk') && <Th className="w-[9%]">{t('orders.col.risk')}</Th>}
                                    {shows('courier') && <Th className="hidden w-[13%] xl:table-cell">{t('orders.col.courier')}</Th>}
                                    <th scope="col" className={`${dataTable.th} w-12 px-0`}>
                                        <span className="sr-only">{t('orders.col.actions')}</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row) => (
                                    <OrderRowView key={row.id} row={row} shows={shows} selectable={canConfirm} selected={selected.has(row.id)} onToggle={() => toggle(row.id)} menu={rowMenu(row)} />
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <DataTableFooter summary={t(selected.size > 0 ? 'orders.footer.selected' : 'orders.footer', { count: rows.length, selected: selected.size })}>{pager}</DataTableFooter>
                </>
            )}
        </div>
    );

    return (
        <section className={`flex flex-col gap-4 lg:gap-6 ${desktop ? 'pb-24' : 'pb-36'}`}>
            <ContentHeader
                breadcrumb={[{ label: t('nav.group.sell') }, { label: t('orders.crumb') }]}
                title={t('orders.title')}
                subtitle={orders.data && t('orders.subtitle', { count: subtitleCount, range: rangeText(range) })}
                actions={
                    <>
                        {desktop && rangeSelect}
                        {can(me, 'orders.create') && (
                            <Link to="/orders/new" className={buttonClass('primary')}>
                                <PlusIcon size={16} aria-hidden />
                                {desktop ? t('orders.new') : t('orders.newShort')}
                            </Link>
                        )}
                    </>
                }
            />

            {kpis}

            {desktop ? (
                <div className="flex items-center gap-4 border-b border-line-default">
                    <StatusTabs tab={tab} counts={counts} onPick={pickTab} />
                    {/* Anomalies 370:66889: a warning-tinted pill at the end of the row, the exception the eye should land on. */}
                    <button
                        type="button"
                        aria-pressed={tab === 'anomalies'}
                        onClick={() => pickTab(tab === 'anomalies' ? 'all' : 'anomalies')}
                        className={`mb-1 inline-flex shrink-0 items-center gap-1.5 rounded-xs-plus bg-warning-subtle px-2.5 py-1.5 t-admin-body-strong whitespace-nowrap text-fg-primary transition-shadow duration-150 ease-standard ${
                            tab === 'anomalies' ? 'ring-2 ring-inset ring-feedback-warning' : 'hover:shadow-e1'
                        }`}
                    >
                        <WarningIcon size={14} aria-hidden className="text-feedback-warning" />
                        {t('orders.tab.anomalies')}
                        <span className="t-admin-caption-strong tabular">{counts.anomalies ?? 0}</span>
                    </button>
                </div>
            ) : (
                <ChipTabs tab={tab} counts={counts} onPick={pickTab} />
            )}

            {desktop ? (
                desktopTable
            ) : (
                <>
                    <div className="flex flex-col gap-2">
                        <div className="flex items-center gap-2">
                            {searchField}
                            <Button variant="outline" aria-expanded={filtersOpen} onClick={() => setFiltersOpen((open) => !open)}>
                                <FunnelIcon size={16} aria-hidden />
                                {t('orders.filters')}
                                {activeFilters > 0 && <span className="tabular">{activeFilters}</span>}
                            </Button>
                        </div>
                        {filtersOpen && (
                            <div className="flex flex-wrap items-center gap-2 rounded-md border border-line-default bg-surface p-3">
                                {rangeSelect}
                                {filterControls}
                            </div>
                        )}
                    </div>
                    {status ??
                        (rows.length === 0 ? (
                            <EmptyState reason="allClear" title={t('orders.empty')} body={t('orders.emptyBody')} />
                        ) : (
                            <>
                                {/* 768: OrderCard 228:1891 replaces the table row. */}
                                <ul className="flex flex-col gap-4" aria-label={t('orders.title')}>
                                    {rows.map((row) => (
                                        <OrderCardView key={row.id} row={row} selectable={canConfirm} selected={selected.has(row.id)} onToggle={() => toggle(row.id)} />
                                    ))}
                                </ul>
                                <div className="flex gap-2">
                                    {prev && (
                                        <Button variant="outline" className="flex-1" onClick={() => setParam({ cursor: prev }, true)}>
                                            <ArrowLeftIcon size={16} aria-hidden />
                                            {t('orders.newer')}
                                        </Button>
                                    )}
                                    <Button variant="outline" className="flex-1" disabled={!next} onClick={() => setParam({ cursor: next ?? '' }, true)}>
                                        {t('orders.older')}
                                        <ArrowRightIcon size={16} aria-hidden />
                                    </Button>
                                </div>
                            </>
                        ))}
                </>
            )}

            {(selected.size > 0 || result) && (
                <BulkActionBar
                    docked={!desktop}
                    count={selected.size}
                    highRisk={highRisk}
                    pending={bulk.isPending}
                    packing={pack.isPending}
                    shipping={shipBulk.isPending}
                    delivering={deliverBulk.isPending}
                    printing={printing}
                    canConfirm={canConfirm}
                    canPack={canPack}
                    canFulfil={canFulfil}
                    canPrint={canPrint}
                    canLabel={canPrint && LABEL_STATUSES.has(tab)}
                    labelling={labelling}
                    onLabels={() => printLabels([...selected])}
                    canBook={canFulfil}
                    result={result}
                    onConfirm={confirmSelected}
                    onPack={packSelected}
                    onFulfil={fulfilSelected}
                    onPrint={() => print([...selected])}
                    onBook={() => setBooking([...selected])}
                    onClear={() => {
                        setSelected(new Set());
                        setResult(null);
                    }}
                />
            )}
            {canFulfil && <CourierBookingPanel open={booking !== null} orderIds={booking ?? []} onClose={() => setBooking(null)} />}
        </section>
    );
}

