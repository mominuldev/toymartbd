import { useState, type ComponentType } from 'react';
import { Link } from 'react-router';
import {
    ArrowCounterClockwiseIcon,
    ChatCircleTextIcon,
    EnvelopeSimpleIcon,
    MessengerLogoIcon,
    NotePencilIcon,
    PushPinIcon,
    ReceiptIcon,
    TruckIcon,
    WalletIcon,
    WhatsappLogoIcon,
    XCircleIcon,
    type IconProps,
} from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { Button } from '@/components/ui/Button';
import { QueryError } from '@/components/ui/QueryError';
import { SegmentedControl } from '@/components/ui/SegmentedControl';
import { StatusChip } from '@/components/ui/StatusChip';
import { useCustomerActivity, type ActivityEvent, type ActivityGroup } from './api';
import { activityTime, count, takaText } from './format';
import { CardHead, sectionCard } from './CustomerSections';

type T = ReturnType<typeof useI18n>['t'];
type Look = { icon: ComponentType<IconProps>; tile: string };

const channelIcons: Record<string, ComponentType<IconProps>> = { whatsapp: WhatsappLogoIcon, messenger: MessengerLogoIcon, web_form: EnvelopeSimpleIcon };

/** Each line's 32px round tile (Figma 704:60428 …): the shape and the title say what it is, the pastel only groups. */
function look(e: ActivityEvent): Look {
    switch (e.type) {
        case 'conversation':
            return { icon: (e.channel && channelIcons[e.channel]) || ChatCircleTextIcon, tile: 'bg-tile-mint' };
        case 'order_delivered':
            return { icon: TruckIcon, tile: 'bg-tile-sky' };
        case 'order_placed':
            return { icon: ReceiptIcon, tile: 'bg-tile-lavender' };
        case 'order_cancelled':
            return { icon: XCircleIcon, tile: 'bg-tile-pink' };
        case 'refund':
            return { icon: WalletIcon, tile: 'bg-tile-mint' };
        case 'return':
            return { icon: ArrowCounterClockwiseIcon, tile: 'bg-tile-peach' };
        case 'note':
            return { icon: e.pinned ? PushPinIcon : NotePencilIcon, tile: 'bg-tile-butter' };
    }
}

const method = (value: string | null, t: T): string | null => (value ? t(`orders.method.${value}` as MessageKey) : null);

function title(e: ActivityEvent, t: T): string {
    const number = e.order?.number ?? '';
    switch (e.type) {
        case 'conversation':
            return t('customerDetail.activity.message', { channel: t(`inbox.channel.${e.channel ?? 'live_chat'}` as MessageKey) });
        case 'order_delivered':
            return t('customerDetail.activity.delivered', { number });
        case 'order_placed':
            return t('customerDetail.activity.placed', { number });
        case 'order_cancelled':
            return t('customerDetail.activity.cancelled', { number });
        case 'refund':
            return t('customerDetail.activity.refund', { number });
        case 'return':
            return t('customerDetail.activity.return', { status: t(`returns.status.${e.status ?? 'requested'}` as MessageKey), number });
        case 'note':
            return e.actor ? t(e.pinned ? 'customerDetail.activity.notePinnedBy' : 'customerDetail.activity.noteBy', { name: e.actor }) : t(e.pinned ? 'customerDetail.activity.notePinned' : 'customerDetail.activity.note');
    }
}

function detail(e: ActivityEvent, t: T): string | null {
    const parts = (...xs: (string | null | undefined)[]) => xs.filter(Boolean).join(' · ') || null;
    switch (e.type) {
        case 'conversation':
        case 'note':
            return e.body ? `“${e.body}”` : null;
        case 'order_placed':
            return parts(
                e.source ? t(`orders.source.${e.source}` as MessageKey) : null,
                method(e.payment_method, t),
                e.items_count !== null ? t(e.items_count === 1 ? 'customerDetail.activity.itemsOne' : 'customerDetail.activity.items', { count: count(e.items_count) }) : null,
                e.amount ? takaText(e.amount) : null,
            );
        case 'order_delivered':
            return parts(method(e.payment_method, t), e.amount ? t('customerDetail.activity.orderTotal', { amount: takaText(e.amount) }) : null);
        case 'order_cancelled':
            return e.reason ? t(`orders.cancelReason.${e.reason}` as MessageKey) : null;
        case 'refund':
            return parts(e.reference, e.amount ? takaText(e.amount) : null, method(e.payment_method, t), e.actor ? t('customerDetail.activity.by', { name: e.actor }) : null);
        case 'return':
            return parts(e.reason ? t(`returns.reason.${e.reason}` as MessageKey) : null, e.reference);
    }
}

/**
 * Activity (Figma 704:60410): orders, messages, returns and notes on one line, Dhaka time, with
 * the group filter. The server merges and pages the feed (cursor); this only draws it. Loyalty
 * lines arrive with the loyalty work.
 */
export function ActivityCard({ customerId, canInbox, preview }: { customerId: number; canInbox: boolean; preview?: { limit: number; onAll: () => void } }) {
    const { t, locale } = useI18n();
    const [group, setGroup] = useState<ActivityGroup | ''>('');
    const feed = useCustomerActivity(customerId, group);
    const events = feed.data?.pages.flatMap((p) => p.data) ?? [];
    const shown = preview ? events.slice(0, preview.limit) : events;
    const options = [
        { value: '' as const, label: t('customerDetail.activity.filter.all') },
        { value: 'orders' as const, label: t('customerDetail.activity.filter.orders') },
        ...(canInbox ? [{ value: 'messages' as const, label: t('customerDetail.activity.filter.messages') }] : []),
        { value: 'returns' as const, label: t('customerDetail.activity.filter.returns') },
        { value: 'notes' as const, label: t('customerDetail.activity.filter.notes') },
    ];

    return (
        <section aria-labelledby="customer-activity" className={`${sectionCard} gap-3 px-6 pt-5 pb-6 max-sm:p-4`}>
            <CardHead
                id="customer-activity"
                title={t('customerDetail.activity.title')}
                caption={t(canInbox ? 'customerDetail.activity.caption' : 'customerDetail.activity.captionNoInbox')}
                className="flex-wrap"
                action={<SegmentedControl label={t('customerDetail.activity.filterLabel')} options={options} value={group} onChange={setGroup} className="max-w-full overflow-x-auto" />}
            />
            {feed.isError ? (
                <QueryError error={feed.error} onRetry={() => void feed.refetch()} />
            ) : !feed.data ? (
                <p aria-busy="true" className="t-admin-body text-fg-tertiary">
                    {t('common.loading')}
                </p>
            ) : shown.length === 0 ? (
                <p className="t-admin-body text-fg-tertiary">{t('customerDetail.activity.empty')}</p>
            ) : (
                <ol className="flex flex-col" aria-label={t('customerDetail.activity.title')}>
                    {shown.map((e, i) => {
                        const { icon: Icon, tile } = look(e);
                        const text = detail(e, t);
                        const last = i === shown.length - 1;
                        const heading = title(e, t);
                        return (
                            <li key={e.key} className="flex items-stretch gap-3.5">
                                <span className="flex shrink-0 flex-col items-center gap-1">
                                    <span aria-hidden className={`grid size-8 place-items-center rounded-full text-fg-primary ${tile}`}>
                                        <Icon size={16} />
                                    </span>
                                    {!last && <span aria-hidden className="w-0.5 min-h-3 flex-1 bg-line-default" />}
                                </span>
                                <div className={`flex min-w-0 flex-1 flex-col gap-0.5 pt-1 ${last ? '' : 'pb-3'}`}>
                                    <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        {e.type === 'conversation' && e.conversation_id !== null && canInbox ? (
                                            <Link to={`/inbox/${e.conversation_id}`} className="t-admin-body-strong text-fg-primary hover:text-fg-link hover:underline">
                                                {heading}
                                            </Link>
                                        ) : e.order && e.type !== 'note' ? (
                                            <Link to={`/orders/${e.order.id}`} className="t-admin-body-strong text-fg-primary hover:text-fg-link hover:underline">
                                                {heading}
                                            </Link>
                                        ) : (
                                            <p className="t-admin-body-strong text-fg-primary">{heading}</p>
                                        )}
                                        {e.type === 'conversation' && e.status && (
                                            <StatusChip tone={e.status === 'resolved' ? 'success' : 'info'} label={t(`customerDetail.conversationStatus.${e.status}` as MessageKey)} />
                                        )}
                                        <time dateTime={e.occurred_at} className="ms-auto t-admin-caption tabular whitespace-nowrap text-fg-tertiary">
                                            {activityTime(e.occurred_at, locale)}
                                        </time>
                                    </div>
                                    {text && <p className="t-admin-caption tabular text-fg-secondary">{text}</p>}
                                </div>
                            </li>
                        );
                    })}
                </ol>
            )}
            {preview && events.length > preview.limit && (
                <Button variant="ghost" size="sm" onClick={preview.onAll} className="self-start">
                    {t('customerDetail.activity.all')}
                </Button>
            )}
            {!preview && feed.hasNextPage && (
                <Button variant="outline" size="sm" onClick={() => void feed.fetchNextPage()} disabled={feed.isFetchingNextPage} className="self-start">
                    {t('customerDetail.activity.more')}
                </Button>
            )}
        </section>
    );
}
