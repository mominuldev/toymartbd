/**
 * Inbox free learning loop (F4; Figma B · 48 "Questions nobody answered", B · 49 composer suggestions and
 * teach banner), spread into `en` / `bn` in messages.ts.
 *
 * NEEDS NATIVE-SPEAKER REVIEW, like the rest of the Bangla UI copy. Digits stay Western (rule 36).
 */
export const inboxLearningEn = {
    'inboxLearning.card.title': 'Questions nobody answered for free',
    'inboxLearning.card.body': 'Customer messages no saved reply matched in the last 30 days, most asked first. Add one as a line to a reply and it is answered by itself next time.',
    'inboxLearning.card.asked': 'Asked {count} times · last {relative}',
    'inboxLearning.card.askedOnce': 'Asked once · last {relative}',
    'inboxLearning.card.pick': 'Add to a reply…',
    'inboxLearning.card.option': '{name} (/{shortcut})',
    'inboxLearning.card.add': 'Add as a line',
    'inboxLearning.card.dismiss': 'Dismiss {text}',
    'inboxLearning.card.footer': 'Dismissed questions come back if customers keep asking.',
    'inboxLearning.card.empty': 'Every question was answered — nothing to teach yet.',
    'inboxLearning.ago.now': 'just now',
    'inboxLearning.ago.minutes': '{n} min ago',
    'inboxLearning.ago.hours': '{n} h ago',
    'inboxLearning.ago.days': '{n} d ago',
    'inboxLearning.toast.added': 'Added — /{shortcut} will answer it by itself.',
    'inboxLearning.toast.addedOff': 'Added. Switch on “Answer automatically” for /{shortcut} to send it by itself.',
    'inboxLearning.toast.dismissed': 'Dismissed. It comes back if customers keep asking.',
    'inboxLearning.toast.failed': 'Could not save. Try again.',
    'inboxLearning.suggested.title': 'Suggested',
    'inboxLearning.suggested.label': 'Suggested saved replies',
    'inboxLearning.teach.question': '⚡ Answer “{text}” with /{shortcut} by itself next time?',
    'inboxLearning.teach.notNow': 'Not now',
};

export const inboxLearningBn: Record<keyof typeof inboxLearningEn, string> = {
    'inboxLearning.card.title': 'যে প্রশ্নের ফ্রি উত্তর কেউ দেয়নি',
    'inboxLearning.card.body': 'গত 30 দিনে গ্রাহকের যে মেসেজের সাথে কোনো সেভ করা উত্তর মেলেনি, বেশি জিজ্ঞেস করা আগে। একটিকে কোনো উত্তরের লাইন হিসেবে যোগ করুন, পরের বার নিজে থেকেই উত্তর যাবে।',
    'inboxLearning.card.asked': '{count} বার জিজ্ঞেস করা · শেষ {relative}',
    'inboxLearning.card.askedOnce': '1 বার জিজ্ঞেস করা · শেষ {relative}',
    'inboxLearning.card.pick': 'একটি উত্তরে যোগ করুন…',
    'inboxLearning.card.option': '{name} (/{shortcut})',
    'inboxLearning.card.add': 'লাইন হিসেবে যোগ করুন',
    'inboxLearning.card.dismiss': '{text} সরিয়ে দিন',
    'inboxLearning.card.footer': 'গ্রাহকেরা বারবার জিজ্ঞেস করলে সরানো প্রশ্ন আবার ফিরে আসে।',
    'inboxLearning.card.empty': 'সব প্রশ্নের উত্তর দেওয়া হয়েছে — এখনো শেখানোর কিছু নেই।',
    'inboxLearning.ago.now': 'এইমাত্র',
    'inboxLearning.ago.minutes': '{n} মিনিট আগে',
    'inboxLearning.ago.hours': '{n} ঘণ্টা আগে',
    'inboxLearning.ago.days': '{n} দিন আগে',
    'inboxLearning.toast.added': 'যোগ হয়েছে — /{shortcut} নিজে থেকেই এর উত্তর দেবে।',
    'inboxLearning.toast.addedOff': 'যোগ হয়েছে। নিজে থেকে পাঠাতে /{shortcut}-এর “নিজে থেকে উত্তর দিন” চালু করুন।',
    'inboxLearning.toast.dismissed': 'সরানো হয়েছে। গ্রাহকেরা বারবার জিজ্ঞেস করলে আবার ফিরে আসবে।',
    'inboxLearning.toast.failed': 'সেভ করা যায়নি। আবার চেষ্টা করুন।',
    'inboxLearning.suggested.title': 'পরামর্শ',
    'inboxLearning.suggested.label': 'পরামর্শ দেওয়া সেভ করা উত্তর',
    'inboxLearning.teach.question': '⚡ পরের বার “{text}”-এর উত্তর /{shortcut} দিয়ে নিজে থেকেই দেবেন?',
    'inboxLearning.teach.notNow': 'এখন না',
};
