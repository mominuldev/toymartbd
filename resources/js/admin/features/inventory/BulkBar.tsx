import { useMemo, useState } from 'react';
import { useNavigate } from 'react-router';
import { ArrowsLeftRightIcon, ExportIcon, PlusCircleIcon, XIcon } from '@phosphor-icons/react';
import { storeStockTransferRequestSchema } from '@toymart/api-types/zod';
import { ApiError } from '@/lib/api';
import { useI18n } from '@/i18n/I18nProvider';
import { Button, buttonClass } from '@/components/ui/Button';
import { IconButton } from '@/components/ui/IconButton';
import { useToast } from '@/components/ui/Toast';
import { useReplenishmentQuote, useTransferStock, type InventoryLocation, type ReplenishmentQuote, type StockRow, type TransferInput } from './api';
import { formatUnits } from './parts';

type BulkBarProps = {
    /** The selected rows, in list order (at most MAX_SELECTION). */
    rows: StockRow[];
    locationId: number;
    locations: InventoryLocation[];
    /** Several active branches: the transfer half of the bar exists. */
    multi: boolean;
    canTransfer: boolean;
    canCreatePo: boolean;
    /** "Select all 3 low stock" — absent once everything loaded is selected. */
    selectAll: { label: string; onSelect: () => void } | null;
    /** The server-built export of the tab's list in either format (rule 1). */
    exportHref: (format: 'csv' | 'xlsx') => string;
    onClear: () => void;
    /** After a bulk transfer, with the variants moved (the overview highlights one). */
    onTransferred: (variantIds: number[]) => void;
};

/** The source the bar would transfer from: the server's suggestion, else its best source when it can send anything. */
function transferSource(quote: ReplenishmentQuote | undefined) {
    if (!quote || quote.short === 0) return null;
    const suggested = quote.sources.find((s) => s.location_id === quote.suggested_source_id);
    const best = suggested ?? quote.sources[0];
    return best && best.units > 0 ? best : null;
}

/**
 * Figma BulkActionBar 193:740 as drawn on B · 48 "Low stock, 2 selected" 689:56327: floats 24
 * above the viewport bottom, centred on the content area (docked to the bottom below 1024) —
 * the count with "Select all N …", the context line from the replenishment quote ("Chattogram ·
 * Agrabad has stock for both"), then Create purchase order (primary), Transfer stock, Export Excel / CSV,
 * a divider and close.
 *
 * Everything it says and sends is the server's plan (`POST /inventory/replenishment/quote`,
 * rule 1): the transfer posts the chosen source's lines exactly as quoted through the existing
 * `POST /inventory/transfers` (one Idempotency-Key per attempt; `TransferStock` re-checks the
 * source under its row locks, so a stale plan is a 422, never a short shelf). The purchase
 * order opens the PO form with each line's `order_quantity` — already net of units on open POs
 * to this location, so a line those cover is left out and the bar says so; supplier and unit
 * costs are chosen there.
 */
export function BulkBar({ rows, locationId, locations, multi, canTransfer, canCreatePo, selectAll, exportHref, onClear, onTransferred }: BulkBarProps) {
    const { t, locale } = useI18n();
    const { notify } = useToast();
    const navigate = useNavigate();
    const transfer = useTransferStock();
    const [idempotencyKey, setIdempotencyKey] = useState(() => crypto.randomUUID());

    const variantIds = useMemo(() => rows.map((r) => r.variant_id), [rows]);
    const input = useMemo(() => (variantIds.length > 0 ? { location_id: locationId, variant_ids: variantIds } : null), [locationId, variantIds]);
    const quote = useReplenishmentQuote(input);
    // A plan for another selection (kept while the new one loads) is never acted on.
    const current = quote.data && !quote.isPlaceholderData ? quote.data : undefined;

    const nameOf = (id: number, fallback: string) => {
        const l = locations.find((x) => x.id === id);
        return l ? (locale === 'bn' ? (l.name_bn ?? l.name) : l.name) : fallback;
    };
    const here = nameOf(locationId, '');
    const source = transferSource(current);
    const sourceName = source ? (locale === 'bn' ? (source.name_bn ?? source.name) : source.name) : '';
    const transferLines = source ? source.lines.filter((l) => l.quantity > 0).map((l) => ({ variant_id: l.variant_id, quantity: l.quantity })) : [];
    const poLines = (current?.lines ?? []).filter((l) => l.order_quantity > 0);
    // Lines the server nets to 0 because open POs already cover them (owner decision 2026-11-29).
    const onOrder = (current?.lines ?? []).filter((l) => l.need > 0 && l.covered_by_incoming).length;
    const onOrderNote = !current || onOrder === 0 ? null : onOrder === current.short && poLines.length === 0 ? t('inventory.bulk.allOnOrder') : t('inventory.bulk.onOrder', { count: formatUnits(onOrder) });

    let context: string | null = null;
    if (quote.isFetching && !current) context = multi ? t('inventory.bulk.checking') : null;
    else if (current && current.short === 0) context = t('inventory.bulk.noneShort');
    else if (current && multi) {
        const suggested = current.sources.find((s) => s.location_id === current.suggested_source_id);
        const name = (s: ReplenishmentQuote['sources'][number]) => (locale === 'bn' ? (s.name_bn ?? s.name) : s.name);
        if (suggested) context = current.short === 2 ? t('inventory.bulk.coversBoth', { branch: name(suggested) }) : t('inventory.bulk.coversAll', { branch: name(suggested), count: formatUnits(current.short) });
        else if (source && source.covers > 0) context = t('inventory.bulk.coversSome', { branch: name(source), covers: formatUnits(source.covers), short: formatUnits(current.short) });
        else if (source) context = t('inventory.bulk.sendsSome', { branch: name(source), units: formatUnits(source.units) });
        else context = t('inventory.bulk.noSource');
    }

    function sendTransfer() {
        if (!current || !source || transferLines.length === 0) return;
        const body: TransferInput = { from_location_id: source.location_id, to_location_id: current.location_id, note: null, lines: transferLines };
        if (!storeStockTransferRequestSchema.safeParse(body).success) return;
        transfer.mutate(
            { input: body, idempotencyKey },
            {
                onSuccess: (done) => {
                    const units = transferLines.reduce((sum, l) => sum + l.quantity, 0);
                    notify(t('inventory.bulk.transferred', { number: done.number, units: formatUnits(units), branch: sourceName }));
                    setIdempotencyKey(crypto.randomUUID());
                    onTransferred(transferLines.map((l) => l.variant_id));
                },
                onError: (error) => {
                    // Nothing moved on a 4xx: the next attempt may use a fresh key.
                    if (error instanceof ApiError && error.status < 500) setIdempotencyKey(crypto.randomUUID());
                    notify(error instanceof ApiError ? (error.problem.detail ?? error.problem.title) : t('error.title'), 'danger');
                },
            },
        );
    }

    function openPo() {
        if (!current || poLines.length === 0) return;
        const byId = new Map(rows.map((r) => [r.variant_id, r]));
        const lines = poLines.flatMap((l) => {
            const row = byId.get(l.variant_id);
            return row ? [{ row, quantity: l.order_quantity }] : [];
        });
        // One line: the form's own `?sku=` search works today; every line travels as router state.
        const only = lines.length === 1 ? `?sku=${encodeURIComponent(lines[0]!.row.sku)}` : '';
        navigate(`/purchasing/new${only}`, { state: { restock: { location_id: current.location_id, lines } } });
    }

    const showTransfer = multi && canTransfer;

    return (
        <div
            role="region"
            aria-label={t('inventory.bulk.label')}
            className="fixed inset-x-0 bottom-0 z-40 flex flex-wrap items-center gap-x-4 gap-y-2.5 rounded-t-lg border border-line-strong bg-surface-raised px-4 pt-3 pb-4 shadow-e4 lg:inset-x-auto lg:start-[calc(50%+7.75rem)] lg:bottom-6 lg:w-[min(70rem,calc(100%-18.5rem))] lg:-translate-x-1/2 lg:flex-nowrap lg:rounded-md lg:py-3 lg:ps-4 lg:pe-3"
        >
            <div className="flex min-w-0 flex-col">
                <p className="t-admin-body-strong whitespace-nowrap text-fg-primary" aria-live="polite">
                    {t('inventory.bulk.selected', { count: formatUnits(rows.length) })}
                </p>
                {selectAll && (
                    <button type="button" onClick={selectAll.onSelect} className="self-start t-admin-caption text-fg-link hover:underline">
                        {selectAll.label}
                    </button>
                )}
            </div>
            {(context || onOrderNote) && (
                <p className="min-w-0 t-admin-caption text-fg-secondary max-lg:basis-full max-lg:order-last" aria-live="polite">
                    {[context, onOrderNote].filter(Boolean).join(' · ')}
                </p>
            )}
            <span aria-hidden className="hidden flex-1 lg:block" />
            <div className="flex flex-wrap items-center gap-2 max-lg:ms-auto">
                {canCreatePo && (
                    <Button onClick={openPo} disabled={poLines.length === 0}>
                        <PlusCircleIcon size={16} aria-hidden />
                        {t('inventory.bulk.createPo')}
                    </Button>
                )}
                {showTransfer && (
                    <Button
                        variant="outline"
                        onClick={sendTransfer}
                        disabled={transferLines.length === 0 || transfer.isPending}
                        title={source ? t('inventory.bulk.transferHint', { units: formatUnits(transferLines.reduce((s, l) => s + l.quantity, 0)), branch: sourceName, location: here }) : undefined}
                    >
                        <ArrowsLeftRightIcon size={16} aria-hidden />
                        {transfer.isPending ? t('inventory.bulk.transferring') : t('inventory.bulk.transfer')}
                    </Button>
                )}
                <a href={exportHref('xlsx')} download title={t('inventory.bulk.exportHint')} className={buttonClass('outline')}>
                    <ExportIcon size={16} aria-hidden />
                    {t('inventory.bulk.exportXlsx')}
                </a>
                <a href={exportHref('csv')} download title={t('inventory.bulk.exportHint')} className={buttonClass('outline')}>
                    <ExportIcon size={16} aria-hidden />
                    {t('inventory.bulk.export')}
                </a>
            </div>
            <span aria-hidden className="hidden h-8 w-px bg-line-default lg:block" />
            <IconButton aria-label={t('inventory.bulk.clear')} onClick={onClear} className="max-lg:absolute max-lg:end-2 max-lg:top-2">
                <XIcon size={18} aria-hidden />
            </IconButton>
        </div>
    );
}
