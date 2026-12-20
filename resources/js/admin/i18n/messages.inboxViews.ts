/**
 * Inbox views, keyboard shortcuts and "Not a customer" (F5, docs/_design/10-inbox-free-replies.md),
 * spread into `en` / `bn` in messages.ts.
 *
 * NEEDS NATIVE-SPEAKER REVIEW, like the rest of the Bangla UI copy. Digits stay Western (rule 36).
 */
export const inboxViewsEn = {
    'inbox.tab.waiting': 'Waiting',
    'inbox.tab.unread': 'Unread',
    'inbox.tab.open': 'Open',
    'inbox.tab.done': 'Done',
    'inboxViews.longestFirst': 'Longest wait first',
    'inboxViews.waiting': 'Waiting {age}',
    'inboxViews.notCustomer': 'Not a customer',
    'inboxViews.empty.waiting': 'Nobody is waiting',
    'inboxViews.empty.waitingBody': 'Every customer has an answer. New messages show up here first.',

    'inboxViews.hint.label': 'Keyboard shortcuts',
    'inboxViews.hint.move': 'move',
    'inboxViews.hint.open': 'open',
    'inboxViews.hint.done': 'done',
    'inboxViews.hint.search': 'search',
    'inboxViews.hint.shortcuts': 'shortcuts',

    'inboxViews.dialog.title': 'Keyboard shortcuts',
    'inboxViews.dialog.close': 'Close',
    'inboxViews.dialog.footer': 'Shortcuts are off while you type in a box.',
    'inboxViews.dialog.or': 'or',
    'inboxViews.key.next': 'Next conversation',
    'inboxViews.key.previous': 'Previous conversation',
    'inboxViews.key.open': 'Open it',
    'inboxViews.key.done': 'Mark done',
    'inboxViews.key.unread': 'Mark unread',
    'inboxViews.key.reply': 'Reply',
    'inboxViews.key.search': 'Search',
    'inboxViews.key.back': 'Back to the list',
    'inboxViews.key.help': 'This list',

    'inboxViews.more': 'More',
    'inboxViews.menu.assignToMe': 'Assign to me',
    'inboxViews.menu.notCustomer': 'Mark as not a customer',
    'inboxViews.menu.customer': 'Mark as a customer',
    'inboxViews.menu.unread': 'Mark unread',
    'inboxViews.strip.caption': 'No welcome, follow-ups or Waiting count for this chat.',
    'inboxViews.strip.undo': 'Undo',

    'inboxViews.toast.unread': 'Marked unread',
    'inboxViews.toast.notCustomer': 'Marked as not a customer',
    'inboxViews.toast.customer': 'Marked as a customer',
    'inboxViews.toast.alreadyDone': 'This conversation is already done',

    'inbox.system.not_customer': '{by} marked this chat as not a customer',
    'inbox.system.customer_again': '{by} marked this chat as a customer',
    'inbox.system.customer_linked': '{by} linked this chat to a customer',
    'inbox.system.customer_unlinked': '{by} unlinked this chat from its customer',
    'inbox.link.label': 'Customer phone',
    'inbox.link.hint': 'Link this chat to the customer, and their order updates can be sent here on Messenger.',
    'inbox.link.submit': 'Link',
    'inbox.link.placeholder': '01XXXXXXXXX',
    'inbox.link.unlink': 'Unlink customer',
    'inbox.link.linked': 'Chat linked to the customer',
    'inbox.link.unlinked': 'Chat unlinked',
    'inbox.link.failed': 'Could not link the chat',
};
