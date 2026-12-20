// Bangla half of messages.aiInbox.ts: its own module so the Bangla catalog loads only when a session
// uses Bangla (AUDIT F-3). The key types come from the English half, so a missing key is a
// compile error.
import type { aiInboxEn } from './messages.aiInbox';

export const aiInboxBn: Record<keyof typeof aiInboxEn, string> = {
    'aiInbox.draftWithAi': 'AI দিয়ে খসড়া',
    'aiInbox.title': 'প্রস্তাবিত উত্তর',
    'aiInbox.lang.bn': 'বাংলা',
    'aiInbox.lang.en': 'English',
    'aiInbox.meta': '{model} · {seconds} সে.',
    'aiInbox.drafting': 'এই কথোপকথন ও গ্রাহকের অর্ডার দেখে উত্তর লেখা হচ্ছে…',
    'aiInbox.basedOn': 'যার ভিত্তিতে',
    'aiInbox.use': 'খসড়া ব্যবহার করুন',
    'aiInbox.shorter': 'আরও ছোট',
    'aiInbox.inEnglish': 'ইংরেজিতে',
    'aiInbox.inBangla': 'বাংলায়',
    'aiInbox.discard': 'বাদ দিন',
    'aiInbox.windowClosed': '24 ঘণ্টার সময়সীমা শেষ, তাই সাধারণ উত্তর পাঠানো যাবে না। এর বদলে অনুমোদিত টেমপ্লেট পাঠান।',
    'aiInbox.footnote': 'প্রতিটি মেসেজ আপনিই পাঠান। AI কখনো মেসেজ পাঠায় না, আর গ্রাহকের ফোন নম্বর বা ঠিকানা কখনো দেখে না।',
};
