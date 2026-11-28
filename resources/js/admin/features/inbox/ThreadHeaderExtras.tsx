import { EnvelopeSimpleIcon, UserMinusIcon, UserPlusIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import { can, useMe } from '@/features/auth/api';
import { ActionMenu, type ActionMenuItem } from '@/components/ui/ActionMenu';
import { useToast } from '@/components/ui/Toast';
import { useMarkUnread, useNotCustomer, type ConversationDetail } from './api';

/**
 * The thread header's "More" menu (F5): Assign to me, Mark as not a customer / as a customer, Mark
 * unread. Mark unread needs only inbox.view; the rest need inbox.reply.
 */
export function ThreadMoreMenu({ detail, mine, onAssignToMe }: { detail: ConversationDetail; mine: boolean; onAssignToMe: () => void }) {
    const { t } = useI18n();
    const { notify } = useToast();
    const { data: me } = useMe();
    const canReply = can(me, 'inbox.reply');
    const unread = useMarkUnread(detail.id);
    const notCustomer = useNotCustomer(detail.id);
    const failed = () => notify(t('inbox.toast.failed'), 'danger');
    const marked = detail.not_customer === true;

    const items: ActionMenuItem[] = [];
    if (canReply && !mine && me) items.push({ key: 'assign', label: t('inboxViews.menu.assignToMe'), icon: <UserPlusIcon size={16} aria-hidden />, onSelect: onAssignToMe });
    if (canReply) {
        items.push({
            key: 'not-customer',
            label: t(marked ? 'inboxViews.menu.customer' : 'inboxViews.menu.notCustomer'),
            icon: marked ? <UserPlusIcon size={16} aria-hidden /> : <UserMinusIcon size={16} aria-hidden />,
            onSelect: () => notCustomer.mutate(!marked, { onSuccess: () => notify(t(marked ? 'inboxViews.toast.customer' : 'inboxViews.toast.notCustomer')), onError: failed }),
        });
    }
    items.push({
        key: 'unread',
        label: t('inboxViews.menu.unread'),
        icon: <EnvelopeSimpleIcon size={16} aria-hidden />,
        onSelect: () => unread.mutate(undefined, { onSuccess: () => notify(t('inboxViews.toast.unread')), onError: failed }),
    });

    return <ActionMenu label={t('inboxViews.more')} items={items} />;
}

/** Under the header while the chat is marked: "Not a customer" · what that means · Undo. */
export function NotCustomerStrip({ detail }: { detail: ConversationDetail }) {
    const { t } = useI18n();
    const { notify } = useToast();
    const { data: me } = useMe();
    const undo = useNotCustomer(detail.id);
    if (detail.not_customer !== true) return null;

    return (
        <div role="status" className="flex flex-wrap items-center gap-x-2 gap-y-1 border-b border-line-default bg-canvas px-4 py-2 lg:px-5">
            <span className="inline-flex h-5.5 items-center rounded-xs bg-subtle px-1.5 t-admin-caption-strong whitespace-nowrap text-fg-primary">{t('inboxViews.notCustomer')}</span>
            <span className="min-w-0 flex-1 t-admin-caption text-fg-secondary">{t('inboxViews.strip.caption')}</span>
            {can(me, 'inbox.reply') && (
                <button
                    type="button"
                    disabled={undo.isPending}
                    onClick={() => undo.mutate(false, { onSuccess: () => notify(t('inboxViews.toast.customer')), onError: () => notify(t('inbox.toast.failed'), 'danger') })}
                    className="t-admin-caption-strong text-fg-brand underline-offset-2 hover:underline disabled:cursor-not-allowed disabled:text-fg-disabled"
                >
                    {t('inboxViews.strip.undo')}
                </button>
            )}
        </div>
    );
}
