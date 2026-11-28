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
};

export const inboxViewsBn: Record<keyof typeof inboxViewsEn, string> = {
    'inbox.tab.waiting': 'অপেক্ষায়',
    'inbox.tab.unread': 'না-পড়া',
    'inbox.tab.open': 'খোলা',
    'inbox.tab.done': 'শেষ',
    'inboxViews.longestFirst': 'সবচেয়ে বেশি অপেক্ষা আগে',
    'inboxViews.waiting': 'অপেক্ষা {age}',
    'inboxViews.notCustomer': 'গ্রাহক নন',
    'inboxViews.empty.waiting': 'কেউ অপেক্ষায় নেই',
    'inboxViews.empty.waitingBody': 'সব গ্রাহক উত্তর পেয়েছেন। নতুন মেসেজ আগে এখানে আসবে।',

    'inboxViews.hint.label': 'কিবোর্ড শর্টকাট',
    'inboxViews.hint.move': 'সরান',
    'inboxViews.hint.open': 'খুলুন',
    'inboxViews.hint.done': 'শেষ',
    'inboxViews.hint.search': 'খুঁজুন',
    'inboxViews.hint.shortcuts': 'শর্টকাট',

    'inboxViews.dialog.title': 'কিবোর্ড শর্টকাট',
    'inboxViews.dialog.close': 'বন্ধ করুন',
    'inboxViews.dialog.footer': 'কোনো বক্সে লেখার সময় শর্টকাট বন্ধ থাকে।',
    'inboxViews.dialog.or': 'অথবা',
    'inboxViews.key.next': 'পরের কথোপকথন',
    'inboxViews.key.previous': 'আগের কথোপকথন',
    'inboxViews.key.open': 'খুলুন',
    'inboxViews.key.done': 'শেষ করুন',
    'inboxViews.key.unread': 'না-পড়া করুন',
    'inboxViews.key.reply': 'উত্তর দিন',
    'inboxViews.key.search': 'খুঁজুন',
    'inboxViews.key.back': 'তালিকায় ফিরুন',
    'inboxViews.key.help': 'এই তালিকা',

    'inboxViews.more': 'আরও',
    'inboxViews.menu.assignToMe': 'আমাকে দিন',
    'inboxViews.menu.notCustomer': 'গ্রাহক নন হিসেবে চিহ্নিত করুন',
    'inboxViews.menu.customer': 'গ্রাহক হিসেবে চিহ্নিত করুন',
    'inboxViews.menu.unread': 'না-পড়া করুন',
    'inboxViews.strip.caption': 'এই চ্যাটে স্বাগত মেসেজ, ফলো-আপ বা অপেক্ষার গণনা নেই।',
    'inboxViews.strip.undo': 'ফিরিয়ে নিন',

    'inboxViews.toast.unread': 'না-পড়া করা হয়েছে',
    'inboxViews.toast.notCustomer': 'গ্রাহক নন হিসেবে চিহ্নিত হয়েছে',
    'inboxViews.toast.customer': 'গ্রাহক হিসেবে চিহ্নিত হয়েছে',
    'inboxViews.toast.alreadyDone': 'এই কথোপকথন আগেই শেষ হয়েছে',

    'inbox.system.not_customer': '{by} চ্যাটটিকে গ্রাহক নন হিসেবে চিহ্নিত করেছেন',
    'inbox.system.customer_again': '{by} চ্যাটটিকে আবার গ্রাহক হিসেবে চিহ্নিত করেছেন',
};
