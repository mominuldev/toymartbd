// Bangla half of messages.ai.ts: its own module so the Bangla catalog loads only when a session
// uses Bangla (AUDIT F-3). The key types come from the English half, so a missing key is a
// compile error.
import type { aiEn } from './messages.ai';

export const aiBn: Record<keyof typeof aiEn, string> = {
    'ai.byline': '{model} লিখেছে। প্রতিটি সংখ্যা আপনার রিপোর্ট থেকে — কাজের আগে যাচাই করে নিন।',
    'ai.problem.not_configured.title': 'এর জন্য AI চালু করা হয়নি',
    'ai.problem.not_configured.body': 'ইন্টিগ্রেশন › AI সহকারী থেকে একটি AI প্রোভাইডার যুক্ত করে এই ফিচারের জন্য বেছে নিন।',
    'ai.problem.cap_reached.title': 'এ মাসের AI বাজেট শেষ',
    'ai.problem.cap_reached.body': 'ইন্টিগ্রেশন › AI সহকারী থেকে মাসিক সীমা বাড়ান, অথবা 1 তারিখ পর্যন্ত অপেক্ষা করুন।',
    'ai.problem.not_shared.title': 'এটি AI-এর সাথে শেয়ার করা নেই',
    'ai.problem.not_shared.body': 'এই ফিচারের দরকারি সংখ্যা বা তথ্য ইন্টিগ্রেশন › AI সহকারী › AI কী দেখতে পারে-তে বন্ধ করা আছে।',
    'ai.problem.no_quota.title': 'এই মডেলটি আপনার AI প্ল্যানে নেই',
    'ai.problem.no_quota.body': 'প্রোভাইডার এই কী-তে বেছে নেওয়া মডেলের জন্য কোনো কোটা দেয় না — ফ্রি Gemini কী-তে Pro মডেলের কোটা থাকে না। ইন্টিগ্রেশন › AI সহকারী থেকে এই ফিচারের জন্য একটি Flash মডেল বেছে নিন, অথবা প্রোভাইডারের কাছে বিলিং চালু করুন।',
    'ai.problem.unavailable.title': 'AI এই মুহূর্তে উত্তর দিতে পারেনি',
    'ai.problem.unavailable.body': 'প্রোভাইডার ব্যবহারযোগ্য উত্তর দেয়নি। কিছুই বদলানো হয়নি। একটু পরে আবার চেষ্টা করুন।',
    'ai.problem.other.title': 'কিছু একটা সমস্যা হয়েছে',
    'ai.problem.other.body': 'কিছুই বদলানো হয়নি। একটু পরে আবার চেষ্টা করুন।',
    'ai.problem.openSettings': 'AI সেটিংস খুলুন',
    'ai.problem.retry': 'আবার চেষ্টা করুন',
};
