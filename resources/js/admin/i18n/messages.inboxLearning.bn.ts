// Bangla half of messages.inboxLearning.ts: its own module so the Bangla catalog loads only when a session
// uses Bangla (AUDIT F-3). The key types come from the English half, so a missing key is a
// compile error.
import type { inboxLearningEn } from './messages.inboxLearning';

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
