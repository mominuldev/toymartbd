import { useEffect, useId, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { Link } from 'react-router';
import { ColumnsIcon, WarningIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { ActionMenu, type ActionMenuItem } from '@/components/ui/ActionMenu';
import { CountBadge } from '@/components/ui/CountBadge';
import { dataTable } from '@/components/ui/DataTable';
import { IconButton } from '@/components/ui/IconButton';
import { Select } from '@/components/ui/Select';
import { TabList, tabClass } from '@/components/ui/Tabs';
import type { BoardTab, OrderRow } from './api';
import { Taka, ageLabel, dhakaParts, isZeroAmount } from './format';
import { OrderStatusBadge, PaymentChip, RiskPill, sourceLabel } from './parts';
import { CourierDeliveryLine } from '@/features/risk/CourierFraudCheck';
import { tabs, quietTabs, preShip, optionalColumns, type OptionalColumn, tabLabel } from './boardModel';

// The order board's pieces (split out of OrdersPage, AUDIT F-14): tabs, the column picker, the row and card views.

/** Below 1024 the board switches to the 768 layout (Figma 229:21429); jsdom has no matchMedia and lays out as 1440. */
export function useDesktop(): boolean {
    const query = '(min-width: 64rem)';
    const read = () => typeof window === 'undefined' || typeof window.matchMedia !== 'function' || window.matchMedia(query).matches;
    const [desktop, setDesktop] = useState(read);
    useEffect(() => {
        if (typeof window.matchMedia !== 'function') return;
        const list = window.matchMedia(query);
        const update = () => setDesktop(list.matches);
        list.addEventListener('change', update);
        return () => list.removeEventListener('change', update);
    }, []);
    return desktop;
}

/**
 * The column picker (AdminIconButton 370:66905 at the end of the filter bar): a checkbox per
 * optional column, remembered per staff member in this browser.
 */
export function ColumnPicker({ hidden, onToggle }: { hidden: Set<OptionalColumn>; onToggle: (column: OptionalColumn) => void }) {
    const { t } = useI18n();
    const [open, setOpen] = useState(false);
    const panelId = useId();
    const root = useRef<HTMLDivElement>(null);
    const button = useRef<HTMLButtonElement>(null);

    useEffect(() => {
        if (!open) return;
        const close = (event: MouseEvent | KeyboardEvent) => {
            if (event instanceof KeyboardEvent) {
                if (event.key !== 'Escape') return;
                setOpen(false);
                button.current?.focus();
            } else if (!root.current?.contains(event.target as Node)) setOpen(false);
        };
        document.addEventListener('mousedown', close);
        document.addEventListener('keydown', close);
        return () => {
            document.removeEventListener('mousedown', close);
            document.removeEventListener('keydown', close);
        };
    }, [open]);

    return (
        <div ref={root} className="relative ms-auto">
            <IconButton ref={button} variant="outline" aria-label={t('orders.columns')} aria-expanded={open} aria-controls={open ? panelId : undefined} onClick={() => setOpen((value) => !value)}>
                <ColumnsIcon size={18} aria-hidden />
            </IconButton>
            {open && (
                <fieldset id={panelId} className="absolute end-0 top-full z-30 mt-1 flex min-w-52 flex-col rounded-sm border border-line-default bg-surface-raised p-1 shadow-e3">
                    <legend className="sr-only">{t('orders.columns')}</legend>
                    <p aria-hidden className="px-3 pt-2 pb-1 t-admin-overline text-fg-secondary">
                        {t('orders.columns')}
                    </p>
                    {optionalColumns.map((column) => (
                        <label key={column} className="flex h-9 cursor-pointer items-center gap-3 rounded-xs px-3 t-admin-body whitespace-nowrap text-fg-primary hover:bg-subtle">
                            <input type="checkbox" checked={!hidden.has(column)} onChange={() => onToggle(column)} className="size-4 accent-brand" />
                            {t(`orders.col.${column}` as MessageKey)}
                        </label>
                    ))}
                </fieldset>
            )}
        </div>
    );
}

/**
 * The 1440 status tabs (Figma AdminTabs 370:66878): Figma's nine in one row, never clipped. Tabs
 * that do not fit the row's width — and On hold and Processing, which the frame leaves out —
 * move behind a ⋯ menu at the row's end with their server counts; the open tab always stays in
 * the row. Widths come from an invisible measuring copy, so the split never oscillates.
 */
export function StatusTabs({ tab, counts, onPick }: { tab: BoardTab; counts: Partial<Record<string, number>>; onPick: (tab: BoardTab) => void }) {
    const { t } = useI18n();
    const box = useRef<HTMLDivElement>(null);
    const measure = useRef<HTMLDivElement>(null);
    const [fit, setFit] = useState<number | null>(null);
    const candidates = tabs.filter((value) => !quietTabs.has(value) || tab === value);

    useLayoutEffect(() => {
        const update = () => {
            const width = box.current?.clientWidth ?? 0;
            const items = Array.from(measure.current?.children ?? []) as HTMLElement[];
            // jsdom (and a box not laid out yet) measures 0: show every tab.
            if (width === 0 || items.length === 0) {
                setFit(null);
                return;
            }
            const room = width - 40;
            let used = 0;
            let count = 0;
            for (const [index, item] of items.entries()) {
                used += item.offsetWidth + (index > 0 ? 2 : 0);
                if (used > room) break;
                count += 1;
            }
            setFit(count);
        };
        update();
        const observer = typeof ResizeObserver === 'function' ? new ResizeObserver(update) : null;
        if (box.current) observer?.observe(box.current);
        return () => observer?.disconnect();
    }, [counts, candidates.length, t]);

    let shown = fit === null ? candidates : candidates.slice(0, fit);
    if (!shown.includes(tab) && candidates.includes(tab)) shown = [...shown.slice(0, Math.max(0, shown.length - 1)), tab];
    const overflow = [...candidates.filter((value) => !shown.includes(value)), ...[...quietTabs].filter((value) => !candidates.includes(value))];
    const button = (value: BoardTab, measuring = false) => (
        <button
            key={value}
            type="button"
            tabIndex={measuring ? -1 : undefined}
            aria-pressed={measuring ? undefined : tab === value}
            onClick={() => onPick(value)}
            className={tabClass(tab === value)}
        >
            {t(tabLabel(value))}
            <CountBadge count={counts[value] ?? 0} />
        </button>
    );

    return (
        <div ref={box} className="relative flex min-w-0 flex-1 items-center overflow-hidden">
            <div ref={measure} aria-hidden inert className="invisible absolute flex gap-0.5">
                {candidates.map((value) => button(value, true))}
            </div>
            <TabList label={t('orders.tabs')} className="min-w-0 gap-0.5 border-b-0">
                {shown.map((value) => button(value))}
            </TabList>
            {overflow.length > 0 && (
                <ActionMenu
                    label={t('orders.tab.more')}
                    items={overflow.map((value) => ({ key: value, label: t('orders.tab.withCount', { tab: t(tabLabel(value)), count: counts[value] ?? 0 }), onSelect: () => onPick(value) }))}
                />
            )}
        </div>
    );
}

/**
 * 768 status tabs (Figma 229:21477): a scrolling row of chips — the active one brand-bordered,
 * Anomalies warning-tinted — with empty statuses left out and All last.
 */
export function ChipTabs({ tab, counts, onPick }: { tab: BoardTab; counts: Partial<Record<string, number>>; onPick: (tab: BoardTab) => void }) {
    const { t } = useI18n();
    const order: BoardTab[] = [...tabs.filter((value) => value !== 'all').flatMap((value) => (value === 'pending' ? [value, 'anomalies' as BoardTab] : [value])), 'all'];
    const shown = order.filter((value) => value === 'all' || value === tab || (counts[value] ?? 0) > 0);
    return (
        <div role="group" aria-label={t('orders.tabs')} className="flex gap-2 overflow-x-auto">
            {shown.map((value) => {
                const active = tab === value;
                const anomalies = value === 'anomalies';
                const look = active ? 'border-2 border-brand bg-brand-subtle' : anomalies ? 'border border-transparent bg-warning-subtle' : 'border border-line-default bg-surface hover:bg-subtle';
                return (
                    <button
                        key={value}
                        type="button"
                        aria-pressed={active}
                        onClick={() => onPick(active && value !== 'all' ? 'all' : value)}
                        className={`inline-flex shrink-0 items-center gap-1 rounded-xs px-2.5 py-1 t-admin-caption-strong whitespace-nowrap text-fg-primary ${look}`}
                    >
                        {anomalies && <WarningIcon size={14} aria-hidden className="text-feedback-warning" />}
                        {t(tabLabel(value))}
                        <span className="tabular">{counts[value] ?? 0}</span>
                    </button>
                );
            })}
        </div>
    );
}

/** The verify-first flag: a warning-tinted chip (no edge), the same in the card and the courier cell. */
export function VerifyFirst() {
    const { t } = useI18n();
    return (
        <span className="inline-flex h-5.5 items-center gap-1 rounded-xs bg-warning-subtle px-2 t-admin-caption-strong whitespace-nowrap text-fg-primary">
            <WarningIcon size={14} aria-hidden className="shrink-0 text-feedback-warning" />
            {t('orders.courier.verifyFirst')}
        </span>
    );
}

/**
 * Figma OrderCard 228:1891: order + money, customer, then the workflow chip, our RiskPill and
 * only the exceptions. Selected = bg/brand-subtle.
 */
export function OrderCardView({ row, selectable, selected, onToggle }: { row: OrderRow; selectable: boolean; selected: boolean; onToggle: () => void }) {
    const { t } = useI18n();
    const verify = row.verification_status === 'pending';
    return (
        <li className={`flex flex-col gap-2 rounded-md border border-line-default p-4 ${selected ? 'bg-brand-subtle' : 'bg-surface'}`}>
            <div className="flex items-center gap-2.5">
                {selectable && (
                    <label className="-my-3 -ms-1 grid size-11 shrink-0 place-items-center">
                        <input type="checkbox" checked={selected} onChange={onToggle} aria-label={t('orders.select', { number: row.number })} className="size-5 accent-brand" />
                    </label>
                )}
                <Link to={`/orders/${row.id}`} className="min-w-0 flex-1 truncate t-admin-mono text-fg-primary hover:text-fg-link hover:underline">
                    {row.number}
                </Link>
                <p className="t-admin-num tabular whitespace-nowrap text-fg-primary">
                    <Taka amount={row.grand_total} />
                </p>
            </div>
            <p className="truncate t-admin-caption tabular text-fg-secondary">{[row.customer_name, row.customer_phone_masked, row.district].filter(Boolean).join(' · ')}</p>
            <OrderStatusBadge
                form="compact"
                order={{ ...row, paid: row.paid_total, refunded: row.refunded_total }}
                extra={
                    <>
                        <RiskPill level={row.risk_level} score={row.risk_score} />
                        <CourierDeliveryLine delivery={row.courier_delivery} />
                        {verify && <VerifyFirst />}
                    </>
                }
            />
        </li>
    );
}

export function FilterSelect({ label, value, onChange, all, children }: { label: string; value: string; onChange: (value: string) => void; all: string; children: ReactNode }) {
    return (
        <label className="flex">
            <span className="sr-only">{label}</span>
            <Select className="w-36 [&_select]:h-9" value={value} onChange={(e) => onChange(e.target.value)}>
                <option value="">{all}</option>
                {children}
            </Select>
        </label>
    );
}

export function OrderRowView({
    row,
    shows,
    selectable,
    selected,
    onToggle,
    menu,
}: {
    row: OrderRow;
    shows: (column: OptionalColumn) => boolean;
    selectable: boolean;
    selected: boolean;
    onToggle: () => void;
    menu: ActionMenuItem[];
}) {
    const { t, locale } = useI18n();
    const placed = row.placed_at ?? row.created_at;
    const at = placed ? dhakaParts(placed, locale) : null;
    const age = placed ? ageLabel(placed) : null;
    const verify = row.verification_status === 'pending';
    const partlyPaid = !isZeroAmount(row.paid_total) && !isZeroAmount(row.due_total);
    const cell = `${dataTable.td.replace('h-15', 'h-auto')} py-3`;

    return (
        <tr className={selected ? `${dataTable.row.replace('hover:bg-subtle', '')} bg-brand-subtle` : dataTable.row} aria-selected={selectable ? selected : undefined}>
            <td className={`${cell} w-10 px-0 text-center`}>
                {selectable && <input type="checkbox" checked={selected} onChange={onToggle} aria-label={t('orders.select', { number: row.number })} className="size-5 accent-brand" />}
            </td>
            <td className={cell}>
                <Link to={`/orders/${row.id}`} className="block t-admin-mono whitespace-nowrap text-fg-primary hover:text-fg-link hover:underline">
                    {row.number}
                </Link>
                <p className="truncate t-admin-caption tabular text-fg-tertiary">
                    {t(sourceLabel(row.source))} · {t(row.items_count === 1 ? 'orders.row.item' : 'orders.row.items', { count: row.items_count })}
                </p>
            </td>
            {shows('placed') && (
                <td className={cell}>
                    {at && (
                        <>
                            <p className="t-admin-body-strong tabular whitespace-nowrap text-fg-primary">{at.day}</p>
                            <p className="t-admin-caption tabular text-fg-tertiary">{age ? t(age.key, age.vars) : at.time}</p>
                        </>
                    )}
                </td>
            )}
            <td className={`min-w-0 ${cell}`}>
                <p className="truncate t-admin-body-strong text-fg-primary">{row.customer_name}</p>
                <p className="truncate t-admin-caption tabular text-fg-tertiary">{[row.customer_phone_masked, row.district].filter(Boolean).join(' · ')}</p>
            </td>
            <td className={`${cell} text-end`}>
                <p className="t-admin-num tabular whitespace-nowrap text-fg-primary">
                    <Taka amount={row.grand_total} />
                </p>
                {partlyPaid && (
                    <p className="t-admin-caption tabular whitespace-nowrap text-fg-tertiary">
                        {t('orders.duePrefix')}
                        <Taka amount={row.due_total} signClass="t-admin-currency-caption" />
                    </p>
                )}
                {/* Below 1280 the Payment column folds in here, under the amount. */}
                {shows('payment') && (
                    <span className="mt-1 flex justify-end xl:hidden">
                        <PaymentChip method={row.payment_method} />
                    </span>
                )}
            </td>
            {shows('payment') && (
                <td className={`${cell} hidden xl:table-cell`}>
                    <PaymentChip method={row.payment_method} />
                </td>
            )}
            <td className={cell}>
                <OrderStatusBadge order={{ ...row, paid: row.paid_total, refunded: row.refunded_total }} />
            </td>
            {shows('risk') && (
                <td className={cell}>
                    <RiskPill level={row.risk_level} score={row.risk_score} />
                    {/* Variation 2 (Figma 810:79355): the stored BD Courier rate under our pill, never blended (rule 24). */}
                    <span className="mt-1 block" title={t('fraud.title')}>
                        <CourierDeliveryLine delivery={row.courier_delivery} />
                    </span>
                    {verify && <p className="mt-1 t-admin-caption text-fg-tertiary xl:hidden">{t('orders.courier.verifyFirst')}</p>}
                </td>
            )}
            {shows('courier') && (
                <td className={`${cell} hidden xl:table-cell`}>
                    {/* Nothing booked yet: say so, never invent a consignment. */}
                    <p className="truncate t-admin-body-strong text-fg-secondary">{preShip.has(row.status) ? t('orders.courier.notBooked') : t('orders.courier.noData')}</p>
                    {verify && <p className="truncate t-admin-caption text-fg-tertiary" title={t('orders.courier.verifyFirst')}>{t('orders.courier.verifyFirst')}</p>}
                </td>
            )}
            <td className={`${cell} w-12 px-0 text-center`}>
                <ActionMenu label={t('orders.row.menu', { number: row.number })} items={menu} />
            </td>
        </tr>
    );
}

export function Th({ children, end, className = '' }: { children?: ReactNode; end?: boolean; className?: string }) {
    return (
        <th scope="col" className={`${end ? dataTable.th.replace('text-start', 'text-end') : dataTable.th} ${className}`}>
            {children}
        </th>
    );
}
