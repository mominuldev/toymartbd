// Bangla half of messages.unfinished.ts: its own module so the Bangla catalog loads only when a session
// uses Bangla (AUDIT F-3). The key types come from the English half, so a missing key is a
// compile error.
import type { unfinishedEn } from './messages.unfinished';

export const unfinishedBn: Record<keyof typeof unfinishedEn, string> = {
    'nav.orders.all': 'সব অর্ডার',
    'nav.orders.unfinished': 'অসম্পূর্ণ',

    'unfinished.title': 'অসম্পূর্ণ অর্ডার',
    'unfinished.crumbSell': 'বিক্রি',
    'unfinished.crumbOrders': 'অর্ডার',
    'unfinished.subtitle': 'যেসব চেকআউটে ফোন নম্বর দেওয়া হয়েছে কিন্তু অর্ডার করা হয়নি — {minutes} মিনিট থেমে থাকার পর দেখা যায়, {days} দিন পর্যন্ত।',
    'unfinished.abandonedLink': 'অসম্পূর্ণ কার্টের রিমাইন্ডার',

    'unfinished.kpi.label': 'অসম্পূর্ণ অর্ডারের হিসাব',
    'unfinished.kpi.open': 'খোলা',
    'unfinished.kpi.openHint': 'ফোন নম্বর আছে, অর্ডার হয়নি',
    'unfinished.kpi.notContacted': 'যোগাযোগ হয়নি',
    'unfinished.kpi.oldest': 'সবচেয়ে পুরনোটি {age} — আগে এদের কল করুন',
    'unfinished.kpi.oldestDays': 'সবচেয়ে পুরনোটি {day} থেকে — আগে এদের কল করুন',
    'unfinished.kpi.allCalled': 'সবাইকে কল করা হয়েছে',
    'unfinished.kpi.recovered': 'ফিরে পাওয়া',
    'unfinished.kpi.placed': 'অর্ডার হয়েছে',
    'unfinished.kpi.delivered': 'ডেলিভারি হয়েছে',
    'unfinished.kpi.value': 'খোলা কার্টের মূল্য',
    'unfinished.kpi.valueHint': 'এখনও {count}টি চেকআউট খোলা',

    'unfinished.tabs': 'ফলো-আপের অবস্থা',
    'unfinished.tab.all': 'সব',
    'unfinished.tab.not_contacted': 'যোগাযোগ হয়নি',
    'unfinished.tab.follow_up': 'ফলো-আপ',
    'unfinished.tab.converted': 'অর্ডার হয়েছে',
    'unfinished.tab.dropped': 'বাদ',

    'unfinished.search': 'অসম্পূর্ণ অর্ডার খুঁজুন',
    'unfinished.searchPlaceholder': 'নাম বা ফোনের অঙ্ক…',

    'unfinished.col.customer': 'গ্রাহক',
    'unfinished.col.cart': 'কার্ট',
    'unfinished.col.value': 'মূল্য',
    'unfinished.col.active': 'শেষ সক্রিয়',
    'unfinished.col.history': 'আগের অর্ডার',
    'unfinished.col.followUp': 'ফলো-আপ',
    'unfinished.col.actions': 'কাজ',

    'unfinished.guest': 'অতিথি',
    'unfinished.items': '{count}টি পণ্য',
    'unfinished.item': '1টি পণ্য',
    'unfinished.more': '+{count}',
    'unfinished.history.new': 'নতুন নম্বর',
    'unfinished.history.delivered': '{count}টি ডেলিভারি হয়েছে',
    'unfinished.history.returned': '{orders}টির মধ্যে {returned}টি ফেরত',
    'unfinished.history.orders': '{count}টি অর্ডার',

    'unfinished.status.not_contacted': 'যোগাযোগ হয়নি',
    'unfinished.status.follow_up': 'ফলো-আপ',
    'unfinished.status.converted': 'অর্ডার হয়েছে',
    'unfinished.status.dropped': 'বাদ',

    'unfinished.outcome.no_answer': 'ফোন ধরেননি',
    'unfinished.outcome.switched_off': 'ফোন বন্ধ',
    'unfinished.outcome.call_back': 'পরে কল করতে হবে',
    'unfinished.outcome.will_order': 'অর্ডার করবেন',
    'unfinished.outcome.not_interested': 'আগ্রহী নন',
    'unfinished.outcome.wrong_number': 'ভুল নম্বর',

    'unfinished.callbackAt': '{when} আবার কল',
    'unfinished.by': '{name} · {when}',
    'unfinished.unassigned': 'এখনও কেউ কল করেননি',

    'unfinished.action.call': '{name}-কে কল করুন',
    'unfinished.action.callNoPii': 'পুরো নম্বর দেখতে গ্রাহকের তথ্য দেখার অনুমতি লাগে',
    'unfinished.action.create': 'অর্ডার তৈরি',
    'unfinished.action.open': '{name} খুলুন',

    'unfinished.empty.title': 'কোনো অসম্পূর্ণ অর্ডার নেই',
    'unfinished.empty.body': 'যেসব চেকআউটে ফোন নম্বর দিয়ে থেমে যাওয়া হয়, কিছুক্ষণ পর সেগুলো এখানে আসে।',
    'unfinished.empty.filtered': 'এই ট্যাব বা খোঁজে কিছু মেলেনি।',
    'unfinished.shown': '{count}টি দেখানো হচ্ছে',
    'unfinished.loadMore': 'আরও দেখুন',

    'unfinished.note': 'ফলো-আপ মানে স্টাফের ফোন কল — এই স্ক্রিন থেকে গ্রাহককে কোনো মেসেজ যায় না। প্রতি কার্টে নিজে থেকে একটিমাত্র SMS রিমাইন্ডার যায়, শুধু যাঁরা রাজি হয়েছেন তাঁদের কাছে, আর কখনও নীরব সময়ে নয় (ঢাকা 21:00–09:00)।',

    'unfinished.drawer.close': 'বন্ধ করুন',
    'unfinished.drawer.lines': 'কার্টে যা আছে',
    'unfinished.drawer.unavailable': 'আর বিক্রি করা যাবে না',
    'unfinished.drawer.stock': 'স্টকে {count}টি',
    'unfinished.drawer.value': 'কার্টের মূল্য (শেষ হিসাব, ডেলিভারি ছাড়া)',
    'unfinished.drawer.consentYes': 'একটি SMS রিমাইন্ডারে রাজি',
    'unfinished.drawer.consentNo': 'SMS রিমাইন্ডারে সম্মতি নেই',
    'unfinished.drawer.log': 'কলের তালিকা',
    'unfinished.drawer.noCalls': 'এখনও কোনো কল লেখা হয়নি।',
    'unfinished.drawer.converted': 'অর্ডার {number} হয়েছে',
    'unfinished.drawer.closed': 'এই চেকআউট বন্ধ — আর কল লেখা যাবে না।',

    'unfinished.form.title': 'কল লিখে রাখুন',
    'unfinished.form.outcome': 'ফলাফল',
    'unfinished.form.callbackAt': 'আবার কল করার সময়',
    'unfinished.form.callbackHint': 'ঢাকার সময়। “পরে কল করতে হবে” হলে দরকার।',
    'unfinished.form.note': 'নোট',
    'unfinished.form.noteHint': 'ঐচ্ছিক। গ্রাহক কী বললেন — শুধু স্টাফ দেখবেন।',
    'unfinished.form.save': 'কল সেভ করুন',
    'unfinished.form.saved': 'কল লেখা হয়েছে',
    'unfinished.form.closed': 'এই চেকআউট আর খোলা নেই — গ্রাহক নিজেই অর্ডার করেছেন অথবা মেয়াদ শেষ।',

    'unfinished.compose.from': 'অসম্পূর্ণ চেকআউট থেকে: গ্রাহকের কার্ট থেকে {count}টি লাইন যোগ হয়েছে। এই অর্ডার করলে তাঁর কার্টটি বন্ধ হয়ে যাবে।',
    'unfinished.compose.skipped': '{count}টি লাইন আর বিক্রি করা যায় না, তাই বাদ দেওয়া হয়েছে।',
};
