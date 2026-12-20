// Bangla half of messages.inboxViews.ts: its own module so the Bangla catalog loads only when a session
// uses Bangla (AUDIT F-3). The key types come from the English half, so a missing key is a
// compile error.
import type { inboxViewsEn } from './messages.inboxViews';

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
    'inbox.system.customer_linked': '{by} চ্যাটটিকে একজন গ্রাহকের সাথে যুক্ত করেছেন',
    'inbox.system.customer_unlinked': '{by} চ্যাটটিকে গ্রাহক থেকে আলাদা করেছেন',
    'inbox.link.label': 'গ্রাহকের ফোন নম্বর',
    'inbox.link.hint': 'চ্যাটটি গ্রাহকের সাথে যুক্ত করুন, তাহলে তার অর্ডারের আপডেট এখানে Messenger-এ পাঠানো যাবে।',
    'inbox.link.submit': 'যুক্ত করুন',
    'inbox.link.placeholder': '01XXXXXXXXX',
    'inbox.link.unlink': 'গ্রাহক থেকে আলাদা করুন',
    'inbox.link.linked': 'চ্যাটটি গ্রাহকের সাথে যুক্ত হয়েছে',
    'inbox.link.unlinked': 'চ্যাটটি আলাদা করা হয়েছে',
    'inbox.link.failed': 'চ্যাটটি যুক্ত করা যায়নি',
};
