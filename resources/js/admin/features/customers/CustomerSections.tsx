import type { ComponentType, ReactNode } from 'react';
import { Link, useNavigate } from 'react-router';
import {
    ArrowRightIcon,
    BuildingsIcon,
    CalendarBlankIcon,
    CaretRightIcon,
    ChatCircleTextIcon,
    CoinsIcon,
    HandCoinsIcon,
    HouseIcon,
    MapPinIcon,
    PlusIcon,
    ReceiptIcon,
    TruckIcon,
    type IconProps,
} from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { can, type Me } from '@/features/auth/api';
import { buttonClass } from '@/components/ui/Button';
import { dataTable } from '@/components/ui/DataTable';
import { QueryError } from '@/components/ui/QueryError';
import { StatusChip, type StatusTone } from '@/components/ui/StatusChip';
import { timeAgo } from '@/lib/format';
import type { CustomerConversation, CustomerProfile } from './api';
import { Taka, activityTime, count, dhakaDay, hiddenPhone, percentText, takaText } from './format';
import { ordersBoardPath } from './CustomerHero';

type Order = CustomerProfile['orders'][number];

export const outcomeTone = (status: Order['status']): StatusTone => {
    if (status === 'delivered' || status === 'completed') return 'success';
    if (status === 'returned') return 'danger';
    if (status === 'partially_returned') return 'warning';
    if (status === 'cancelled') return 'neutral';
    return 'info';
};

/** A main-column card (Figma 704:60295 / 704:60410 / 704:60679): surface, radius/md, e1. */
export const sectionCard = 'flex flex-col rounded-md border border-line-default bg-surface shadow-e1';

/** Card title + caption, with an optional action on the right (Figma CardHeader). */
export function CardHead({ id, title, caption, action, className = '' }: { id: string; title: ReactNode; caption?: ReactNode; action?: ReactNode; className?: string }) {
    return (
        <div className={`flex items-center gap-3 ${className}`}>
            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                <h2 id={id} className="t-admin-card-title text-fg-primary">
                    {title}
                </h2>
                {caption && <p className="t-admin-caption text-fg-secondary">{caption}</p>}
            </div>
            {action}
        </div>
    );
}

const kpiTiles = { brand: 'bg-brand-subtle text-fg-brand', info: 'bg-info-subtle text-feedback-info', neutral: 'bg-subtle text-fg-secondary' } as const;

/**
 * Figma KpiCard 363:2852 as B · 55 uses it (704:60196), with the 390 frame's 2-up form (706:60545):
 * below 640 the tile and shadow go and the figure steps down to num-md. A shortcut card ends its
 * caption with a caret.
 */
function Kpi({ label, value, hint, icon: Icon, tone = 'neutral', onClick, className = '' }: { label: string; value: ReactNode; hint: ReactNode; icon: ComponentType<IconProps>; tone?: keyof typeof kpiTiles; onClick?: () => void; className?: string }) {
    const frame = `flex min-w-0 flex-col gap-2 rounded-md border border-line-default bg-surface p-4 text-start shadow-e1 max-sm:gap-1 max-sm:rounded-sm-plus max-sm:p-3 max-sm:shadow-none ${className}`;
    const body = (
        <>
            <span className="flex items-center gap-2">
                <span className="min-w-0 flex-1 t-admin-overline text-fg-secondary max-sm:text-fg-tertiary">{label}</span>
                <span aria-hidden className={`grid size-8 shrink-0 place-items-center rounded-xs-plus max-sm:hidden ${kpiTiles[tone]}`}>
                    <Icon size={16} />
                </span>
            </span>
            <span className="t-admin-num-lg tabular whitespace-nowrap text-fg-primary max-sm:t-admin-num-md">{value}</span>
            <span className="flex min-w-0 items-center gap-2 t-admin-caption tabular text-fg-secondary">
                <span className="min-w-0 flex-1">{hint}</span>
                {onClick && <CaretRightIcon size={16} aria-hidden className="shrink-0 text-fg-tertiary group-hover:text-fg-primary max-sm:hidden" />}
            </span>
        </>
    );
    if (!onClick) return <div className={frame}>{body}</div>;
    return (
        <button type="button" onClick={onClick} className={`group ${frame} cursor-pointer transition-shadow duration-150 ease-standard hover:shadow-e2`}>
            {body}
        </button>
    );
}

/** Five KPIs (Figma 704:60196): orders, delivery success, lifetime value, average order, last order. Every figure is the server's (rule 1). */
export function CustomerKpis({ customer: c, onOrders }: { customer: CustomerProfile; onOrders: () => void }) {
    const { t, locale } = useI18n();
    const navigate = useNavigate();
    const s = c.stats;
    const finished = s.delivered_orders_count + s.returned_orders_count;
    const last = c.orders[0];
    const none = <span className="text-fg-tertiary">{t('customers.none')}</span>;

    return (
        <div role="group" aria-label={t('customerDetail.kpis')} className="grid grid-cols-2 gap-4 max-sm:gap-2 lg:grid-cols-3 xl:grid-cols-5">
            <Kpi
                label={t('customerDetail.kpi.orders')}
                value={count(s.orders_count)}
                hint={t('customerDetail.kpi.ordersHint', { delivered: count(s.delivered_orders_count), returned: count(s.returned_orders_count), cancelled: count(s.cancelled_orders_count) })}
                icon={ReceiptIcon}
                tone="brand"
                onClick={s.orders_count + s.cancelled_orders_count > 0 ? onOrders : undefined}
            />
            <Kpi
                label={t('customerDetail.kpi.delivery')}
                value={s.delivery_success_rate === null ? none : percentText(s.delivery_success_rate)}
                hint={t('customerDetail.kpi.deliveryHint', { delivered: count(s.delivered_orders_count), total: count(finished) })}
                icon={TruckIcon}
            />
            <Kpi
                label={t('customerDetail.kpi.ltv')}
                value={<Taka amount={s.lifetime_value} signClass="t-admin-currency-num-lg" />}
                hint={t('customerDetail.kpi.ltvHint', { amount: takaText(s.refunds) })}
                icon={HandCoinsIcon}
            />
            <Kpi
                label={t('customerDetail.kpi.aov')}
                value={s.average_order_value === null ? none : <Taka amount={s.average_order_value} signClass="t-admin-currency-num-lg" />}
                hint={t('customerDetail.kpi.aovHint')}
                icon={CoinsIcon}
                className="max-sm:hidden"
            />
            <Kpi
                label={t('customerDetail.kpi.last')}
                value={c.last_order_at ? dhakaDay(c.last_order_at, locale) : none}
                hint={c.last_order_at ? [timeAgo(c.last_order_at, locale), last?.number].filter(Boolean).join(' · ') : t('customerDetail.kpi.lastNone')}
                icon={CalendarBlankIcon}
                tone="info"
                onClick={last ? () => void navigate(`/orders/${last.id}`) : undefined}
            />
        </div>
    );
}

/** Items an order has beyond the ones the profile lists (a count, not money). */
const extraItems = (o: Order): number => Math.max(0, o.items_count - o.items.length);

/** "Paid · bKash" — the payment status, with the method when it is not cash on delivery. */
function paymentText(o: Order, t: ReturnType<typeof useI18n>['t']): string {
    const status = t(`orders.payment.${o.payment_status}` as MessageKey);
    return o.payment_method && o.payment_method !== 'cod' ? `${status} · ${t(`orders.method.${o.payment_method}` as MessageKey)}` : status;
}

/**
 * Recent orders (Figma 704:60295; 390: 706:60580): number and date, items, a payment chip, a
 * status chip and the total as charged. The 390 frame keeps number, date, status and total.
 */
export function RecentOrdersCard({ customer: c, limit, me }: { customer: CustomerProfile; limit?: number; me: Me | null | undefined }) {
    const { t, locale } = useI18n();
    const orders = limit === undefined ? c.orders : c.orders.slice(0, limit);
    const total = c.stats.orders_count + c.stats.cancelled_orders_count;
    const status = (o: Order) => (
        <StatusChip
            tone={outcomeTone(o.status)}
            label={(o.status === 'delivered' || o.status === 'completed') && o.delivered_at ? t('customers.orders.deliveredOn', { date: dhakaDay(o.delivered_at, locale) }) : t(`orders.status.${o.status}` as MessageKey)}
        />
    );
    const items = (o: Order) => o.items.map((i) => `${locale === 'bn' && i.name_bn ? i.name_bn : i.name}${i.variant ? ` · ${i.variant}` : ''}${i.quantity > 1 ? ` × ${i.quantity}` : ''}`).join(', ');

    return (
        <section aria-labelledby="customer-orders" className={`${sectionCard} pt-5 pb-2 max-sm:px-4 max-sm:pt-4`}>
            <CardHead
                id="customer-orders"
                title={t('customerDetail.orders.title')}
                caption={<span className="max-sm:hidden">{t('customerDetail.orders.caption')}</span>}
                className="px-6 pb-4 max-sm:px-0 max-sm:pb-0"
                action={
                    can(me, 'orders.view') && total > 0 ? (
                        <Link to={ordersBoardPath(c)} className={`${buttonClass('ghost', 'sm')} max-sm:hidden`}>
                            <ArrowRightIcon size={16} aria-hidden />
                            {t('customerDetail.orders.all', { count: count(total) })}
                        </Link>
                    ) : undefined
                }
            />
            <div className="overflow-x-auto max-sm:hidden">
                <table className={dataTable.table}>
                    <thead className={dataTable.head}>
                        <tr>
                            <th scope="col" className={`${dataTable.th} ps-6`}>
                                {t('customers.orders.col.order')}
                            </th>
                            <th scope="col" className={dataTable.th}>
                                {t('customers.orders.col.items')}
                            </th>
                            <th scope="col" className={dataTable.th}>
                                {t('customerDetail.orders.col.payment')}
                            </th>
                            <th scope="col" className={dataTable.th}>
                                {t('customerDetail.orders.col.status')}
                            </th>
                            <th scope="col" className={`${dataTable.th} pe-6 text-end`}>
                                {t('customers.orders.col.total')}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {orders.map((o) => (
                            <tr key={o.id} className={dataTable.row}>
                                <td className={`${dataTable.td} ps-6 whitespace-nowrap`}>
                                    <Link to={`/orders/${o.id}`} className="block t-admin-mono-sm text-fg-link hover:underline">
                                        {o.number}
                                    </Link>
                                    <span className="t-admin-caption tabular text-fg-secondary">{o.placed_at ? dhakaDay(o.placed_at, locale) : t('customers.none')}</span>
                                </td>
                                <td className={`${dataTable.td} t-admin-body`}>
                                    {items(o)}
                                    {extraItems(o) > 0 && <span className="block t-admin-caption text-fg-secondary">{t('customers.orders.itemsMore', { count: extraItems(o) })}</span>}
                                </td>
                                <td className={dataTable.td}>
                                    <StatusChip label={paymentText(o, t)} showIcon={false} />
                                </td>
                                <td className={dataTable.td}>{status(o)}</td>
                                <td className={`${dataTable.td} pe-6 text-end t-admin-num`}>
                                    <Taka amount={o.grand_total} />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {/* 390 (706:60582): number + date, the status chip and the total. */}
            <ul className="sm:hidden">
                {orders.map((o) => (
                    <li key={o.id} className="flex items-center gap-2 border-t border-line-default py-3">
                        <span className="flex min-w-0 flex-1 flex-col">
                            <Link to={`/orders/${o.id}`} className="t-admin-body-strong text-fg-link">
                                {o.number}
                            </Link>
                            <span className="t-admin-caption tabular text-fg-secondary">{o.placed_at ? dhakaDay(o.placed_at, locale) : t('customers.none')}</span>
                        </span>
                        <StatusChip tone={outcomeTone(o.status)} label={t(`orders.status.${o.status}` as MessageKey)} />
                        <span className="t-admin-num">
                            <Taka amount={o.grand_total} />
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}

/** Figma 706:60341 — a new customer: no orders yet, and nothing shown as a zero score. */
export function NoOrdersCard({ customerId, me }: { customerId: number; me: Me | null | undefined }) {
    const { t } = useI18n();
    return (
        <section className={`${sectionCard} items-center gap-2 px-6 pt-8 pb-6 text-center`}>
            <span aria-hidden className="grid size-11 place-items-center rounded-sm-plus bg-tile-sky text-fg-primary">
                <ReceiptIcon size={22} />
            </span>
            <h2 className="t-admin-card-title text-fg-primary">{t('customers.orders.empty')}</h2>
            <p className="t-admin-caption text-fg-secondary">{t('customerDetail.orders.emptyBody')}</p>
            {can(me, 'orders.create') && (
                <Link to={`/orders/new?customer_id=${customerId}`} className={buttonClass('primary')}>
                    <PlusIcon size={16} aria-hidden />
                    {t('customerDetail.orders.create')}
                </Link>
            )}
        </section>
    );
}

const addressIcons: Record<string, ComponentType<IconProps>> = { home: HouseIcon, office: BuildingsIcon };

/**
 * Addresses (Figma 704:60679): division › district › upazila › area, the line, the landmark
 * highlighted (it materially reduces failed deliveries, rule 31) and the recipient. Without
 * customers.view_pii the server sends no line, landmark or recipient (rule 20).
 */
export function AddressesCard({ customer: c }: { customer: CustomerProfile }) {
    const { t, locale } = useI18n();
    return (
        <section aria-labelledby="customer-addresses" className={`${sectionCard} gap-3 px-6 pt-5 pb-6 max-sm:p-4`}>
            <CardHead id="customer-addresses" title={t('customers.addresses.title')} caption={t('customers.addresses.count', { count: count(c.addresses.length) })} />
            {c.addresses.length === 0 ? (
                <p className="t-admin-body text-fg-tertiary">{t('customers.addresses.empty')}</p>
            ) : (
                <ul className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    {c.addresses.map((a) => {
                        const Icon = addressIcons[a.type] ?? MapPinIcon;
                        const district = locale === 'bn' && a.district_bn ? a.district_bn : a.district;
                        const path = [a.division, district, a.upazila, a.area].filter((part): part is string => Boolean(part));
                        const phone = c.pii_masked ? a.phone : hiddenPhone(a.phone);
                        return (
                            <li key={a.id} className={`flex flex-col gap-2 rounded-sm-plus border px-3.5 py-3 ${a.is_default_shipping ? 'border-line-brand' : 'border-line-default'}`}>
                                <div className="flex items-center gap-2">
                                    <Icon size={16} aria-hidden className="shrink-0 text-fg-secondary" />
                                    <p className="t-admin-body-strong text-fg-primary">{a.label ?? t(`customers.addressType.${a.type}` as MessageKey)}</p>
                                    {a.is_default_shipping && <StatusChip label={t('customerDetail.address.default')} showIcon={false} />}
                                </div>
                                <ol aria-label={t('customerDetail.address.path')} className="flex flex-wrap items-center gap-1 t-admin-caption-strong text-fg-secondary">
                                    {path.map((part, i) => (
                                        <li key={`${part}-${i}`} className="inline-flex items-center gap-1">
                                            {i > 0 && <CaretRightIcon size={10} aria-hidden />}
                                            <span className={i === path.length - 1 ? 'text-fg-primary' : undefined}>{part}</span>
                                        </li>
                                    ))}
                                </ol>
                                {a.address_line ? (
                                    <p className="t-admin-body text-fg-primary">{a.address_line}</p>
                                ) : (
                                    c.pii_masked && <p className="t-admin-caption text-fg-tertiary">{t('customers.addresses.masked')}</p>
                                )}
                                {a.landmark && (
                                    <p className="flex items-center gap-1.5 rounded-xs-plus bg-subtle px-2 py-1.5 t-admin-caption text-fg-primary">
                                        <MapPinIcon size={14} aria-hidden className="shrink-0 text-fg-secondary" />
                                        {t('customerDetail.address.landmark', { landmark: a.landmark })}
                                    </p>
                                )}
                                <p className="t-admin-caption tabular text-fg-secondary">{[a.recipient_name ?? t('customerDetail.address.recipientHidden'), phone].join(' · ')}</p>
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}

/** The Conversations tab: the customer's Inbox threads (inbox.view), newest first. */
export function ConversationsCard({ conversations }: { conversations: { data?: { data: CustomerConversation[] }; isError: boolean; error: unknown; refetch: () => unknown } }) {
    const { t, locale } = useI18n();
    if (conversations.isError) return <QueryError error={conversations.error} onRetry={() => void conversations.refetch()} />;
    const rows = conversations.data?.data;
    return (
        <section aria-labelledby="customer-conversations" className={`${sectionCard} gap-3 px-6 pt-5 pb-6 max-sm:p-4`}>
            <CardHead id="customer-conversations" title={t('customerDetail.conversations.title')} caption={t('customerDetail.conversations.caption')} />
            {!rows ? (
                <p className="t-admin-body text-fg-tertiary">{t('common.loading')}</p>
            ) : rows.length === 0 ? (
                <p className="t-admin-body text-fg-tertiary">{t('customerDetail.conversations.empty')}</p>
            ) : (
                <ul className="flex flex-col">
                    {rows.map((c) => (
                        <li key={c.id} className="border-t border-line-default first:border-t-0">
                            <Link to={`/inbox/${c.id}`} className="flex items-start gap-3 py-3 hover:bg-subtle">
                                <span aria-hidden className="grid size-8 shrink-0 place-items-center rounded-full bg-tile-mint text-fg-primary">
                                    <ChatCircleTextIcon size={16} />
                                </span>
                                <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                                    <span className="flex flex-wrap items-center gap-2">
                                        <span className="t-admin-body-strong text-fg-primary">{t(`inbox.channel.${c.channel}` as MessageKey)}</span>
                                        <StatusChip tone={c.status === 'resolved' ? 'success' : 'info'} label={t(`customerDetail.conversationStatus.${c.status}` as MessageKey)} />
                                        <span className="ms-auto t-admin-caption tabular text-fg-tertiary">{c.last_message_at ? activityTime(c.last_message_at, locale) : ''}</span>
                                    </span>
                                    {c.last_message_preview && <span className="truncate t-admin-caption text-fg-secondary">{c.last_message_preview}</span>}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
