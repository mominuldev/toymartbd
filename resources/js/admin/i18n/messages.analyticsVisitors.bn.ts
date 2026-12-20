// Bangla half of messages.analyticsVisitors.ts: its own module so the Bangla catalog loads only when a session
// uses Bangla (AUDIT F-3). The key types come from the English half, so a missing key is a
// compile error.
import type { analyticsVisitorsEn } from './messages.analyticsVisitors';

export const analyticsVisitorsBn: Record<keyof typeof analyticsVisitorsEn, string> = {
    'analyticsVisitors.tab': 'ভিজিটর ও ফানেল',
    'analyticsVisitors.title': 'ভিজিটর ও ফানেল',
    'analyticsVisitors.subtitle': 'ক্রেতারা ভিজিট থেকে অর্ডার পর্যন্ত কীভাবে এগোন — শুধু যাঁরা অ্যানালিটিক্স ট্র্যাকিংয়ের অনুমতি দিয়েছেন তাঁদের গোনা হয়েছে।',
    'analyticsVisitors.period': 'সময়কাল',
    'analyticsVisitors.from': 'শুরু',
    'analyticsVisitors.to': 'শেষ',
    'analyticsVisitors.range.today': 'আজ',
    'analyticsVisitors.range.7d': 'গত 7 দিন',
    'analyticsVisitors.range.30d': 'গত 30 দিন',
    'analyticsVisitors.range.this_month': 'এই মাস',
    'analyticsVisitors.range.last_month': 'গত মাস',
    'analyticsVisitors.range.custom': 'নিজের মতো সময়',
    'analyticsVisitors.loading': 'ভিজিটরের তথ্য আসছে…',

    'analyticsVisitors.empty': 'এই সময়ে কোনো ভিজিট রেকর্ড হয়নি',
    'analyticsVisitors.emptyBody':
        '{range} সময়ে কিছু রেকর্ড হয়নি। হয় ট্র্যাকিং বন্ধ আছে (সেটিংস › ট্র্যাকিংয়ে Google Analytics ID লাগবে), নয়তো কোনো ক্রেতা কুকি ব্যানারে অ্যানালিটিক্স ট্র্যাকিংয়ের অনুমতি দেননি।',

    'analyticsVisitors.plain.label': 'সহজ কথায় · {range}',
    'analyticsVisitors.plain.orders': '{visits} জন ক্রেতা ভিজিট করেছেন, {placed} জন অর্ডার দিয়েছেন — ভিজিটের {rate}%।',
    'analyticsVisitors.plain.ordersUp': '{visits} জন ক্রেতা ভিজিট করেছেন, {placed} জন অর্ডার দিয়েছেন — ভিজিটের {rate}%, আগে ছিল {previous}%।',
    'analyticsVisitors.plain.ordersDown': '{visits} জন ক্রেতা ভিজিট করেছেন, {placed} জন অর্ডার দিয়েছেন — ভিজিটের {rate}%, আগে ছিল {previous}%।',
    'analyticsVisitors.plain.drop': 'সবচেয়ে বড় পতন {from} → {to}: {before} জন {from} পর্যন্ত এসেছেন, {after} জন {to} পর্যন্ত গেছেন ({percent}% হারিয়েছে)।',
    'analyticsVisitors.plain.noDrop': 'এই সময়ে কোনো ধাপে ক্রেতা কমেনি।',
    'analyticsVisitors.plain.counted': 'গোনা হয়েছে: শুধু যাঁরা কুকি ব্যানারে অ্যানালিটিক্স ট্র্যাকিংয়ের অনুমতি দিয়েছেন, তাই আসল ভিজিট আরও বেশি।',
    'analyticsVisitors.plain.noPageViews': 'ভিজিট মানে ক্রেতা অন্তত একটি পণ্য খুলেছেন, কার্টে যোগ করেছেন বা চেকআউট শুরু করেছেন — শুধু পেজ দেখা রেকর্ড হয় না।',

    'analyticsVisitors.vsPrevious': 'আগের সময়ের তুলনায়',
    'analyticsVisitors.points': ' পয়েন্ট',
    'analyticsVisitors.stat.visits': 'ভিজিট',
    'analyticsVisitors.stat.visitsHint': 'যাঁরা ট্র্যাকিংয়ের অনুমতি দিয়েছেন',
    'analyticsVisitors.stat.orderRate': 'অর্ডারের হার',
    'analyticsVisitors.stat.orderRateHint': '{visits} ভিজিট থেকে {placed}টি অর্ডার',
    'analyticsVisitors.stat.cartToOrder': 'কার্ট থেকে অর্ডার',
    'analyticsVisitors.stat.cartToOrderHint': '{carts}টি কার্টের {placed}টি অর্ডার হয়েছে',
    'analyticsVisitors.stat.delivered': 'ডেলিভারির হার',
    'analyticsVisitors.stat.deliveredHint': 'এ পর্যন্ত {delivered}টি ডেলিভারি · {open}টি পথে',

    'analyticsVisitors.funnel.title': 'ভিজিট থেকে অর্ডার',
    'analyticsVisitors.funnel.subtitle': 'প্রতিটি ধাপে অন্তত একবার পৌঁছানো ক্রেতাদের গোনা হয়েছে',
    'analyticsVisitors.funnel.ofVisits': 'ভিজিটের {percent}%',
    'analyticsVisitors.funnel.dropLabel': 'আগের ধাপের চেয়ে {percent}% কম',
    'analyticsVisitors.funnel.insight': 'সবচেয়ে বড় পতন: {from} → {to} ({percent}%)।',
    'analyticsVisitors.funnel.oldRange': '{days} দিনের পুরোনো অর্ডার আর ভিজিটের সঙ্গে মেলানো যায় না, তাই এই সময়ের অর্ডারের ধাপগুলো কম দেখাচ্ছে।',

    'analyticsVisitors.step.visited': 'ভিজিট করেছেন',
    'analyticsVisitors.step.viewed_product': 'পণ্য দেখেছেন',
    'analyticsVisitors.step.added_to_cart': 'কার্টে যোগ করেছেন',
    'analyticsVisitors.step.reached_checkout': 'চেকআউটে পৌঁছেছেন',
    'analyticsVisitors.step.placed_order': 'অর্ডার দিয়েছেন',
    'analyticsVisitors.step.delivered': 'ডেলিভারি হয়েছে',
    'analyticsVisitors.short.visited': 'ভিজিট',
    'analyticsVisitors.short.viewed_product': 'পণ্য দেখা',
    'analyticsVisitors.short.added_to_cart': 'কার্ট',
    'analyticsVisitors.short.reached_checkout': 'চেকআউট',
    'analyticsVisitors.short.placed_order': 'অর্ডার',
    'analyticsVisitors.short.delivered': 'ডেলিভারি',

    'analyticsVisitors.daily.title': 'দিনে কত ভিজিট',
    'analyticsVisitors.daily.subtitle': 'ঢাকার তারিখ · একই দিনের অর্ডার',
    'analyticsVisitors.daily.orders': '{orders} অর্ডার',
    'analyticsVisitors.daily.row': '{day}: {visits} ভিজিট, {orders} অর্ডার',

    'analyticsVisitors.products.title': 'সবচেয়ে বেশি দেখা পণ্য',
    'analyticsVisitors.products.subtitle': 'দেখা → কার্টে যোগ',
    'analyticsVisitors.products.views': '{views} বার দেখা',
    'analyticsVisitors.products.carts': '{carts} কার্ট',
    'analyticsVisitors.products.empty': 'এই সময়ে কোনো পণ্য দেখা রেকর্ড হয়নি।',

    'analyticsVisitors.note.title': 'ডিভাইস ও জায়গা রেকর্ড হয় না',
    'analyticsVisitors.note.body': 'ভিজিটরদের ডিভাইস বা লোকেশনের কোনো তথ্য আমরা রাখি না — শুধু ওপরের ধাপগুলো, যাঁরা ট্র্যাকিংয়ের অনুমতি দিয়েছেন তাঁদের।',
    'analyticsVisitors.note.unlinked': '{count}টি ইভেন্টের ভিজিট আইডি নেই — ক্রেতা শুধু বিজ্ঞাপন ট্র্যাকিংয়ের অনুমতি দিয়েছেন, বা Google Analytics সেট করা নেই — তাই এখানে গোনা হয়নি।',
};
