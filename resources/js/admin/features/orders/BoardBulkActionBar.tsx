import { useEffect, useId, useRef, useState, type ReactNode } from 'react';
import {
    CheckCircleIcon,
    CheckIcon,
    DotsThreeIcon,
    PackageIcon,
    PrinterIcon,
    ShieldWarningIcon,
    TruckIcon,
    WarningCircleIcon,
    XIcon,
    TagIcon,
} from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import { Button } from '@/components/ui/Button';
import { IconButton } from '@/components/ui/IconButton';
import type { BulkResult } from './api';
import type { FulfilMove } from './fulfilmentApi';

// The order board's floating BulkActionBar 193:740 and its overflow menu (split out of OrdersPage, AUDIT F-14).

/**
 * Figma BulkActionBar 193:740 (board instance 241:31951): one 64-high row floating 24 above
 * the viewport bottom at 1440/1024 — count, context, then Confirm · Mark packed · Book courier
 * (Phase 6: disabled, with a tooltip) · Print invoices · the ⋯ overflow (Mark shipped /
 * delivered, manual until couriers, P5) · divider · close. Docked to the bottom at 768
 * (Figma 229:21704): summary + Clear, then equal-width actions. Each action shows only with
 * its permission. The result is always two numbers, never "done": the failures stay selected
 * and are listed with the server's reason.
 */
export function BulkActionBar({
    docked,
    count,
    highRisk,
    pending,
    packing,
    shipping,
    delivering,
    printing,
    canConfirm,
    canPack,
    canFulfil,
    canPrint,
    canLabel,
    labelling,
    onLabels,
    canBook,
    result,
    onConfirm,
    onPack,
    onFulfil,
    onPrint,
    onBook,
    onClear,
}: {
    docked: boolean;
    count: number;
    highRisk: number;
    pending: boolean;
    packing: boolean;
    shipping: boolean;
    delivering: boolean;
    printing: boolean;
    canConfirm: boolean;
    canPack: boolean;
    canFulfil: boolean;
    canPrint: boolean;
    /** The Confirmed, Processing and Ready to ship tabs: their orders can get a courier label. */
    canLabel: boolean;
    labelling: boolean;
    onLabels: () => void;
    canBook: boolean;
    result: { done: number; failed: BulkResult[] } | null;
    onConfirm: () => void;
    onPack: () => void;
    onFulfil: (move: FulfilMove) => void;
    onPrint: () => void;
    onBook: () => void;
    onClear: () => void;
}) {
    const { t } = useI18n();
    const grow = docked ? 'min-w-0 flex-1' : '';

    const confirm = canConfirm && (
        <Button onClick={onConfirm} disabled={count === 0 || pending} className={grow}>
            <CheckIcon size={16} aria-hidden />
            {pending ? t('orders.bulk.confirming', { count }) : t('orders.bulk.confirm', { count })}
        </Button>
    );
    const packButton = canPack && (
        <Button variant="outline" onClick={onPack} disabled={count === 0 || packing} className={grow}>
            <PackageIcon size={16} aria-hidden />
            {packing ? t('orders.bulk.packing', { count }) : t('orders.bulk.pack')}
        </Button>
    );
    const print = canPrint && (
        <Button variant="outline" onClick={onPrint} disabled={count === 0 || printing} aria-busy={printing || undefined} className={grow}>
            <PrinterIcon size={16} aria-hidden />
            {printing ? t('orders.invoice.printing') : docked ? t('orders.bulk.print') : t('orders.bulk.printInvoices')}
        </Button>
    );
    const labels = canLabel && (
        <Button variant="outline" onClick={onLabels} disabled={count === 0 || labelling} aria-busy={labelling || undefined} className={grow}>
            <TagIcon size={16} aria-hidden />
            {labelling ? t('courierLabel.printing') : t('courierLabel.bulk')}
        </Button>
    );
    const more = canFulfil && (
        <MoreMenu
            label={t('orders.bulk.more')}
            items={[
                { key: 'ship', icon: <TruckIcon size={18} aria-hidden />, label: shipping ? t('orders.bulk.shipping', { count }) : t('orders.bulk.ship'), disabled: count === 0 || shipping, onSelect: () => onFulfil('ship') },
                { key: 'deliver', icon: <CheckCircleIcon size={18} aria-hidden />, label: delivering ? t('orders.bulk.delivering', { count }) : t('orders.bulk.deliver'), disabled: count === 0 || delivering, onSelect: () => onFulfil('deliver') },
            ]}
        />
    );

    const resultView = result && (
        <div className="flex flex-col gap-1.5 border-t border-line-default pt-3" aria-live="polite">
            <p className="flex flex-wrap items-center gap-x-4 gap-y-1 t-admin-body text-fg-primary">
                <span className="inline-flex items-center gap-1.5">
                    <CheckCircleIcon size={16} aria-hidden className="text-feedback-success" />
                    {t('orders.bulk.done', { count: result.done })}
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <WarningCircleIcon size={16} aria-hidden className="text-feedback-danger" />
                    {t('orders.bulk.failed', { count: result.failed.length })}
                </span>
            </p>
            {result.failed.length > 0 && (
                <ul className="flex flex-col gap-1">
                    {result.failed.map((failure) => (
                        <li key={failure.order_id} className="t-admin-caption text-fg-secondary">
                            <span className="t-admin-mono-sm text-fg-primary">{failure.number ?? `#${failure.order_id}`}</span>
                            {' · '}
                            {failure.detail ?? t(failure.outcome === 'not_found' ? 'orders.bulk.notFound' : 'orders.bulk.conflict')}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );

    if (docked) {
        return (
            <div role="region" aria-label={t('orders.bulk.label')} className="fixed inset-x-0 bottom-0 z-40 flex flex-col gap-2.5 rounded-t-lg border border-line-strong bg-surface-raised px-4 pt-3 pb-4 shadow-e4">
                <div className="flex items-center gap-2">
                    <p className="min-w-0 flex-1 t-admin-body-strong text-fg-primary" aria-live="polite">
                        {t('orders.bulk.selectedShort', { count })}
                        {highRisk > 0 && ` · ${t('orders.bulk.highRisk', { count: highRisk })}`}
                    </p>
                    <Button variant="ghost" size="sm" onClick={onClear}>
                        {t('orders.bulk.clearShort')}
                    </Button>
                </div>
                <div className="flex items-center gap-2">
                    {confirm}
                    {packButton}
                    {labels}
                    {print}
                    {more}
                </div>
                {resultView}
            </div>
        );
    }

    return (
        <div
            role="region"
            aria-label={t('orders.bulk.label')}
            className="fixed bottom-6 start-[calc(50%+7.75rem)] z-40 flex w-[min(70rem,calc(100%-18.5rem))] -translate-x-1/2 flex-col gap-3 rounded-md border border-line-strong bg-surface-raised py-3 ps-4 pe-3 shadow-e4"
        >
            <div className="flex flex-wrap items-center gap-4">
                <div className="flex flex-col">
                    <p className="t-admin-body-strong whitespace-nowrap text-fg-primary" aria-live="polite">
                        {t('orders.bulk.selected', { count })}
                    </p>
                    <button type="button" onClick={onClear} className="self-start t-admin-caption text-fg-link hover:underline">
                        {t('orders.bulk.clear')}
                    </button>
                </div>
                {highRisk > 0 && (
                    <p className="flex items-center gap-1.5 t-admin-caption-strong whitespace-nowrap text-fg-primary">
                        <ShieldWarningIcon size={14} aria-hidden className="text-feedback-danger" />
                        {t('orders.bulk.highRisk', { count: highRisk })}
                    </p>
                )}
                <div className="ms-auto flex flex-wrap items-center justify-end gap-2">
                    {confirm}
                    {packButton}
                    {canBook && (
                        <Button variant="outline" onClick={onBook} disabled={count === 0}>
                            <TruckIcon size={16} aria-hidden />
                            {t('orders.bulk.bookCourier')}
                        </Button>
                    )}
                    {labels}
                    {print}
                    {more}
                </div>
                <span aria-hidden className="h-8 w-px bg-line-default" />
                <IconButton aria-label={t('orders.bulk.clear')} onClick={onClear}>
                    <XIcon size={18} aria-hidden />
                </IconButton>
            </div>
            {resultView}
        </div>
    );
}

export type MenuItem = { key: string; icon: ReactNode; label: string; disabled: boolean; onSelect: () => void };

/** The bar's ⋯ overflow (AdminIconButton outline + a surface-raised e3 menu, opening upwards). */
export function MoreMenu({ label, items }: { label: string; items: MenuItem[] }) {
    const [open, setOpen] = useState(false);
    const menuId = useId();
    const root = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!open) return;
        const close = (event: MouseEvent | KeyboardEvent) => {
            if (event instanceof KeyboardEvent ? event.key === 'Escape' : !root.current?.contains(event.target as Node)) setOpen(false);
        };
        document.addEventListener('mousedown', close);
        document.addEventListener('keydown', close);
        return () => {
            document.removeEventListener('mousedown', close);
            document.removeEventListener('keydown', close);
        };
    }, [open]);

    return (
        <div ref={root} className="relative">
            <IconButton variant="outline" aria-label={label} aria-haspopup="menu" aria-expanded={open} aria-controls={open ? menuId : undefined} onClick={() => setOpen((value) => !value)}>
                <DotsThreeIcon size={18} aria-hidden />
            </IconButton>
            {open && (
                <div id={menuId} role="menu" aria-label={label} className="absolute end-0 bottom-full z-50 mb-1 min-w-52 rounded-sm border border-line-default bg-surface-raised p-1 shadow-e3">
                    {items.map((item, index) => (
                        <button
                            key={item.key}
                            type="button"
                            role="menuitem"
                            autoFocus={index === 0}
                            disabled={item.disabled}
                            onClick={() => {
                                setOpen(false);
                                item.onSelect();
                            }}
                            className="flex h-9 w-full items-center gap-2 rounded-xs px-3 t-admin-body whitespace-nowrap text-fg-primary hover:bg-subtle disabled:text-fg-disabled"
                        >
                            {item.icon}
                            {item.label}
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}
