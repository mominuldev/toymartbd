import { useId, type ComponentType, type ReactNode } from 'react';
import {
    ArrowLineDownIcon,
    ArrowLineUpIcon,
    ArrowUUpLeftIcon,
    ArrowsLeftRightIcon,
    BuildingsIcon,
    CheckCircleIcon,
    ImageIcon,
    PackageIcon,
    SlidersHorizontalIcon,
    TrashIcon,
    WarehouseIcon,
    type IconProps,
} from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { Button, type ButtonSize, type ButtonVariant } from '@/components/ui/Button';
import { StatusChip, type StatusTone } from '@/components/ui/StatusChip';
import { TakaAmount } from '@/components/ui/TakaAmount';
import { TAKA, formatCount, formatMoney as formatLakh, takaText } from '@/lib/money';
import type { InventoryLocation, MovementType, StockRow } from './api';

/* Money and counts: the admin's one formatter (lib/money — lakh grouping, owner decision 2026-11-16). */
export { TAKA };

/**
 * "1250" → "1,250.00", "2937.7371" → "2,937.74", "-100.5" → "−100.50". Money always shows two
 * decimals (04-admin-spec: unit cost 4 dp in the tooltip, 2 dp displayed), rounded half-up on
 * the server string's digits (lib/money `round`); never a float, never computed (rule 1).
 */
export const formatMoney = (decimal: string): string => formatLakh(decimal, 'round');

/** The server's figure in full ("2,937.7371"): the tooltip behind a rounded amount (lib/money `fixed`). */
export const exactMoney = (decimal: string): string => formatLakh(decimal, 'fixed');

/** Units, lakh-grouped with Western digits in both locales (lib/money, rule 36). */
export const formatUnits = formatCount;

/** "+3" / "−2" (a real minus sign, U+2212) / "0". */
export function signed(value: number): string {
    if (value > 0) return `+${formatUnits(value)}`;
    if (value < 0) return `−${formatUnits(-value)}`;
    return '0';
}

/** A Dhaka day and time ("08 Nov", "12:20 pm"), Western digits in both locales (rules 11, 36). */
export function dhakaWhen(iso: string | number, locale: string): { day: string; time: string } {
    const date = new Date(iso);
    const tag = locale === 'bn' ? 'bn-BD' : 'en-GB';
    return {
        day: new Intl.DateTimeFormat(tag, { timeZone: 'Asia/Dhaka', day: '2-digit', month: 'short', numberingSystem: 'latn' }).format(date),
        time: new Intl.DateTimeFormat(tag, { timeZone: 'Asia/Dhaka', hour: 'numeric', minute: '2-digit', hour12: true, numberingSystem: 'latn' }).format(date).toLowerCase(),
    };
}

/**
 * A taka amount as Figma sets it: the sign in the currency face, the figures in the surrounding
 * style, always two decimals. When the server's figure is more precise (a 4 dp unit cost), the
 * full figure is the tooltip.
 */
export function Taka({ amount, signClass = 't-admin-currency-num' }: { amount: string; signClass?: string }) {
    const exact = takaText(amount, 'fixed');
    return (
        <span title={exact !== takaText(amount, 'round') ? exact : undefined}>
            <TakaAmount amount={amount} places="round" signClass={signClass} />
        </span>
    );
}

/**
 * The location cards row (B · 14 Inventory 241:39526 "branches"): one card per active location,
 * each a filter for the whole page (stats, tabs, table). The selected one is brand-subtle with a
 * brand hairline and a check in place of its icon, so the choice never rests on colour alone.
 * Below 1024 the row scrolls sideways instead of stacking three tall cards above the stock.
 */
export function LocationCards({ locations, selected, showValue, onSelect }: { locations: InventoryLocation[]; selected: number; showValue: boolean; onSelect: (id: number) => void }) {
    const { t, locale } = useI18n();
    return (
        <div role="group" aria-label={t('inventory.locations')} className="scrollbar-none -mx-4 flex snap-x gap-3 overflow-x-auto px-4 py-1 md:-mx-5 md:px-5 lg:mx-0 lg:flex-wrap lg:gap-4 lg:overflow-visible lg:px-0 lg:py-0">
            {locations.map((location) => {
                const active = location.id === selected;
                const Icon = location.is_default ? WarehouseIcon : BuildingsIcon;
                return (
                    <button
                        key={location.id}
                        type="button"
                        aria-pressed={active}
                        onClick={() => onSelect(location.id)}
                        className={`flex min-w-0 shrink-0 basis-80 snap-start items-center gap-3 self-start rounded-md px-4 py-3 text-start shadow-e1 transition-colors duration-150 ease-standard lg:flex-1 ${
                            active ? 'border-2 border-line-brand bg-brand-subtle' : 'border border-line-default bg-surface hover:bg-subtle'
                        }`}
                    >
                        <span aria-hidden className={`grid size-8 shrink-0 place-items-center rounded-xs-plus ${active ? 'bg-surface text-fg-brand' : 'bg-subtle text-fg-secondary'}`}>
                            {active ? <CheckCircleIcon size={18} /> : <Icon size={18} />}
                        </span>
                        <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span className="truncate t-admin-body-strong text-fg-primary">{locale === 'bn' ? (location.name_bn ?? location.name) : location.name}</span>
                            <span className="truncate t-admin-caption text-fg-secondary">
                                {(locale === 'bn' ? (location.description_bn ?? location.description) : location.description) ??
                                    (location.is_default ? t('inventory.location.default') : location.code.toUpperCase())}
                            </span>
                        </span>
                        <span className="flex shrink-0 flex-col items-end">
                            <span className="t-admin-num tabular text-fg-primary">{t('inventory.location.units', { count: formatUnits(location.on_hand) })}</span>
                            {showValue && location.value !== undefined && (
                                <span className="t-admin-caption tabular text-fg-secondary">
                                    <Taka amount={location.value} signClass="t-admin-currency-caption" />
                                </span>
                            )}
                        </span>
                    </button>
                );
            })}
        </div>
    );
}

type VariantNames = Pick<StockRow, 'image_url' | 'product_name' | 'product_name_bn' | 'variant_name' | 'variant_name_bn' | 'sku'>;

/** "LEGO Classic Creative Bricks / 90 pcs · Box" in the current language: accessible names and tooltips. */
export function variantLabel(row: Pick<VariantNames, 'product_name' | 'product_name_bn' | 'variant_name' | 'variant_name_bn'>, locale: string): string {
    const bn = locale === 'bn';
    const product = bn ? (row.product_name_bn ?? row.product_name) : row.product_name;
    const variant = bn ? (row.variant_name_bn ?? row.variant_name) : row.variant_name;
    return variant ? `${product} / ${variant}` : product;
}

/**
 * Thumbnail + product name + the variant as its own tag + SKU (DataTable product cell). Six
 * variants of one product now read apart at a glance: the product line is the same, the tag is
 * not. The full name is the tooltip when the line is cut.
 */
export function VariantCell({ row }: { row: VariantNames }) {
    const { locale } = useI18n();
    const bn = locale === 'bn';
    const product = bn ? (row.product_name_bn ?? row.product_name) : row.product_name;
    const variant = bn ? (row.variant_name_bn ?? row.variant_name) : row.variant_name;
    return (
        <div className="flex min-w-0 items-center gap-3">
            {row.image_url ? (
                <img src={row.image_url} alt="" loading="lazy" className="size-10 shrink-0 rounded-xs-plus border border-line-default object-cover" />
            ) : (
                <span aria-hidden className="grid size-10 shrink-0 place-items-center rounded-xs-plus border border-line-default bg-subtle text-fg-tertiary">
                    <ImageIcon size={18} />
                </span>
            )}
            <div className="flex min-w-0 flex-col gap-1">
                <p className="line-clamp-2 t-admin-body-strong text-fg-primary" title={variantLabel(row, locale)}>
                    {product}
                </p>
                {/* The variant tag keeps its full width; the SKU is what gets cut. */}
                <p className="flex min-w-0 items-center gap-2">
                    {variant && (
                        <span className="max-w-full shrink-0 truncate rounded-xs border border-line-default bg-subtle px-1.5 t-admin-caption-strong text-fg-primary">{variant}</span>
                    )}
                    <span className="min-w-0 truncate t-admin-mono-sm text-fg-tertiary">{row.sku}</span>
                </p>
            </div>
        </div>
    );
}

const stockLooks: Record<'ok' | 'low' | 'out' | 'overstock', { tone: StatusTone; label: MessageKey }> = {
    ok: { tone: 'success', label: 'inventory.status.ok' },
    low: { tone: 'warning', label: 'inventory.status.low' },
    out: { tone: 'danger', label: 'inventory.status.out' },
    overstock: { tone: 'info', label: 'inventory.status.overstock' },
};

/** One status per row — In stock / Low stock / Out of stock / Overstock: icon shape + label + tint, never colour alone. The state is the server's. */
export function StockStatusChip({ state }: { state: StockRow['state'] }) {
    const { t } = useI18n();
    const look = stockLooks[state ?? 'ok'];
    return <StatusChip tone={look.tone} label={t(look.label)} />;
}

/**
 * A drawn action whose feature is not built yet (transfers, purchase orders): Figma's
 * AdminButton in its Disabled state, with the reason as a hover tooltip and as the
 * button's accessible description. It never pretends to work.
 */
export function PendingButton({ variant = 'outline', size = 'md', reason, children }: { variant?: ButtonVariant; size?: ButtonSize; reason: string; children: ReactNode }) {
    const id = useId();
    return (
        <span title={reason} className="inline-flex cursor-not-allowed">
            <Button variant={variant} size={size} disabled aria-describedby={id} className="pointer-events-none">
                {children}
            </Button>
            <span id={id} hidden>
                {reason}
            </span>
        </span>
    );
}

type TypeLook = { icon: ComponentType<IconProps>; tint: string };

/* Stock ledger 213:7516 type chips: icon shape + label; the feedback colour tints the 14px icon only. */
const typeLooks: Record<MovementType, TypeLook> = {
    purchase_in: { icon: ArrowLineDownIcon, tint: 'text-feedback-success' },
    sale_out: { icon: ArrowLineUpIcon, tint: 'text-feedback-info' },
    sale_cancelled_in: { icon: ArrowUUpLeftIcon, tint: 'text-fg-secondary' },
    customer_return_in: { icon: ArrowUUpLeftIcon, tint: 'text-feedback-danger' },
    courier_return_in: { icon: ArrowUUpLeftIcon, tint: 'text-feedback-danger' },
    adjustment_in: { icon: SlidersHorizontalIcon, tint: 'text-fg-secondary' },
    adjustment_out: { icon: SlidersHorizontalIcon, tint: 'text-fg-secondary' },
    damage_out: { icon: TrashIcon, tint: 'text-feedback-danger' },
    transfer_in: { icon: ArrowsLeftRightIcon, tint: 'text-fg-secondary' },
    transfer_out: { icon: ArrowsLeftRightIcon, tint: 'text-fg-secondary' },
    opening_balance: { icon: PackageIcon, tint: 'text-fg-secondary' },
};

export function movementTypeLabel(type: MovementType): MessageKey {
    return `movement.type.${type}` as MessageKey;
}

/** StatusChip 185:79 shape (bg/subtle, hairline, radius/xs, caption-strong) with the movement's own icon. */
export function MovementTypeChip({ type }: { type: MovementType }) {
    const { t } = useI18n();
    const { icon: Icon, tint } = typeLooks[type];
    return (
        <span className="inline-flex items-center gap-1 rounded-xs border border-line-default bg-subtle px-2 py-0.75 t-admin-caption-strong whitespace-nowrap text-fg-primary">
            <Icon size={14} aria-hidden className={`shrink-0 ${tint}`} />
            {t(movementTypeLabel(type))}
        </span>
    );
}

/*
 * Level bar colour per server state (Figma B · 48 "meter" 688:55630): the state is the server's,
 * the colour only follows it.
 */
const levelTint: Record<'ok' | 'low' | 'out' | 'overstock', string> = {
    ok: 'bg-status-in-stock',
    low: 'bg-status-low-stock',
    out: 'bg-status-out-of-stock',
    overstock: 'bg-feedback-info',
};

/**
 * The Available cell (Figma B · 48 688:55627): the figure in Admin/num-md with "reorder at N"
 * beside it, and a 120 × 4 level bar under it. The bar's length (available ÷ 2 × reorder point,
 * capped) is drawn for the eye only (06-admin-feature-checklist, Inventory premium): it decides
 * nothing, and its colour comes from the server's `state`.
 */
export function AvailableLevel({ row }: { row: Pick<StockRow, 'available' | 'reorder_point' | 'state'> }) {
    const { t } = useI18n();
    const scale = Math.max(row.reorder_point * 2, 1);
    const fill = row.available <= 0 ? 0 : Math.min(1, row.available / scale);
    return (
        <div className="flex flex-col gap-1.5">
            <p className="flex items-baseline gap-1.5 whitespace-nowrap">
                <span className="t-admin-num-md tabular text-fg-primary">{formatUnits(row.available)}</span>
                <span className="t-admin-caption tabular text-fg-tertiary">{t('inventory.reorderAt', { count: formatUnits(row.reorder_point) })}</span>
            </p>
            <span aria-hidden className="relative block h-1 w-30 max-w-full overflow-clip rounded-3xs bg-subtle">
                <span className={`absolute inset-y-0 start-0 rounded-3xs ${levelTint[row.state ?? 'ok']}`} style={{ width: `${fill * 100}%` }} />
            </span>
        </div>
    );
}

/**
 * Other branches (Figma B · 48 BranchChip 687:55310): a code + available chip per branch, the
 * full branch name as tooltip and for screen readers. The branch the server suggests a transfer
 * from (`transfer_from`) is highlighted in the brand tint.
 */
export function BranchChips({ row, locations }: { row: Pick<StockRow, 'elsewhere' | 'transfer_from'>; locations: InventoryLocation[] }) {
    const { t, locale } = useI18n();
    if (row.elsewhere.length === 0) return <span className="t-admin-caption text-fg-tertiary">{t('inventory.noOtherStock')}</span>;
    return (
        <ul className="inline-flex flex-nowrap gap-1">
            {row.elsewhere.map((e) => {
                const l = locations.find((x) => x.id === e.location_id);
                const name = l ? (locale === 'bn' ? (l.name_bn ?? l.name) : l.name) : e.code.toUpperCase();
                const full = t('inventory.branchAvailable', { name, count: formatUnits(e.available) });
                const suggested = row.transfer_from?.location_id === e.location_id;
                return (
                    <li
                        key={e.location_id}
                        title={full}
                        data-suggested={suggested || undefined}
                        className={`inline-flex items-center gap-1 rounded-2xs border px-1.5 py-px t-admin-caption-strong tabular whitespace-nowrap ${
                            suggested ? 'border-line-brand bg-brand-subtle text-fg-brand' : 'border-line-default'
                        }`}
                    >
                        <span aria-hidden className={suggested ? '' : 'text-fg-secondary'}>
                            {e.code.toUpperCase()}
                        </span>
                        <span aria-hidden className={suggested ? '' : e.available > 0 ? 'text-fg-primary' : 'text-fg-tertiary'}>
                            {formatUnits(e.available)}
                        </span>
                        <span className="sr-only">{full}</span>
                    </li>
                );
            })}
        </ul>
    );
}
