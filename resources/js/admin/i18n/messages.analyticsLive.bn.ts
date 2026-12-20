// Bangla half of messages.analyticsLive.ts: its own module so the Bangla catalog loads only when a session
// uses Bangla (AUDIT F-3). The key types come from the English half, so a missing key is a
// compile error.
import type { analyticsLiveEn } from './messages.analyticsLive';

export const analyticsLiveBn: Record<keyof typeof analyticsLiveEn, string> = {
    "analyticsLive.tab": "লাইভ",
    "analyticsLive.title": "লাইভ",
    "analyticsLive.subtitle":
        "এই মুহূর্তে দোকানে কী হচ্ছে। প্রতি মিনিটে হালনাগাদ হয়।",
    "analyticsLive.status.live": "লাইভ · হালনাগাদ {time}",
    "analyticsLive.status.paused": "থামানো · হালনাগাদ {time}",
    "analyticsLive.pause": "থামান",
    "analyticsLive.resume": "আবার চালু করুন",
    "analyticsLive.loading": "এখনকার তথ্য আনা হচ্ছে…",

    "analyticsLive.plain.label": "সহজ কথায় · এখন",
    "analyticsLive.plain.shoppers":
        "এখন দোকানে {active} জন ক্রেতা আছেন; তাঁদের {checkout} জন চেকআউটে।",
    "analyticsLive.plain.shoppersOne":
        "এখন দোকানে 1 জন ক্রেতা আছেন; চেকআউটে {checkout} জন।",
    "analyticsLive.plain.noShoppers":
        "ট্র্যাকিংয়ে সম্মতি দেওয়া কোনো ক্রেতা এখন দোকানে নেই।",
    "analyticsLive.plain.trackingOff":
        "ক্রেতার সংখ্যা বন্ধ: কোনো ট্র্যাকিং চালু নেই।",
    "analyticsLive.plain.ordersMore":
        "আজ এ পর্যন্ত {orders}টি অর্ডার, মোট {value} — গতকাল এই সময়ের চেয়ে {difference}টি বেশি।",
    "analyticsLive.plain.ordersFewer":
        "আজ এ পর্যন্ত {orders}টি অর্ডার, মোট {value} — গতকাল এই সময়ের চেয়ে {difference}টি কম।",
    "analyticsLive.plain.ordersSame":
        "আজ এ পর্যন্ত {orders}টি অর্ডার, মোট {value} — গতকাল এই সময়ের সমান।",
    "analyticsLive.plain.noOrders":
        "আজ এখনো কোনো অর্ডার নেই — গতকাল এই সময়ে ছিল {yesterday}টি।",
    "analyticsLive.plain.lastOrder": "শেষ অর্ডারটি এসেছে {ago}।",
    "analyticsLive.plain.lastOrderFrom":
        "শেষ অর্ডারটি এসেছে {ago}, {district} থেকে।",
    "analyticsLive.plain.lastOrderProduct":
        "শেষ অর্ডারটি এসেছে {ago} ({product})।",
    "analyticsLive.plain.lastOrderFromProduct":
        "শেষ অর্ডারটি এসেছে {ago}, {district} থেকে ({product})।",

    "analyticsLive.kpi.now": "এখন দোকানে",
    "analyticsLive.kpi.nowHint": "গত {minutes} মিনিটে সক্রিয়",
    "analyticsLive.kpi.checkout": "চেকআউটে",
    "analyticsLive.kpi.checkoutHint": "চেকআউট শুরু করেছেন, এখনো অর্ডার করেননি",
    "analyticsLive.kpi.orders": "আজকের অর্ডার",
    "analyticsLive.kpi.ordersHint": "{value} দেওয়া হয়েছে",
    "analyticsLive.kpi.last": "শেষ অর্ডার",
    "analyticsLive.kpi.lastValue": "{minutes} মিনিট",
    "analyticsLive.kpi.lastNone": "এখনো কোনো অর্ডার নেই",

    "analyticsLive.ago.now": "এইমাত্র",
    "analyticsLive.ago.minutes": "{minutes} মিনিট আগে",
    "analyticsLive.ago.hours": "{hours} ঘণ্টা আগে",
    "analyticsLive.ago.days": "{days} দিন আগে",
    "analyticsLive.ago.plainMinutes": "{minutes} মিনিট আগে",
    "analyticsLive.ago.plainMinute": "1 মিনিট আগে",

    "analyticsLive.feed.title": "কী হচ্ছে",
    "analyticsLive.feed.subtitle":
        "নতুনগুলো আগে · ট্র্যাকিংয়ে সম্মতি দেওয়া ক্রেতা, আর সব অর্ডার",
    "analyticsLive.feed.subtitleOrders":
        "নতুনগুলো আগে · শুধু অর্ডার (ট্র্যাকিং বন্ধ)",
    "analyticsLive.feed.empty":
        "এখনো কিছু নেই। গত 24 ঘণ্টার অর্ডার আর ক্রেতাদের কাজ এখানে দেখা যাবে।",
    "analyticsLive.feed.order": "অর্ডার দেওয়া হয়েছে",
    "analyticsLive.feed.view_item": "দেখছেন",
    "analyticsLive.feed.add_to_cart": "কার্টে যোগ করেছেন",
    "analyticsLive.feed.begin_checkout": "চেকআউট শুরু করেছেন",
    "analyticsLive.feed.items": "{count}টি পণ্য",
    "analyticsLive.feed.item": "1টি পণ্য",

    "analyticsLive.viewing.title": "এখন যা দেখা হচ্ছে",
    "analyticsLive.viewing.subtitle": "পণ্য · গত {minutes} মিনিট",
    "analyticsLive.viewing.shoppers": "{count} জন ক্রেতা",
    "analyticsLive.viewing.shopper": "1 জন ক্রেতা",
    "analyticsLive.viewing.empty":
        "ট্র্যাকিংয়ে সম্মতি দেওয়া কেউ এখন কোনো পণ্য দেখছেন না।",
    "analyticsLive.viewing.noPages":
        "পেজ গোনা হয় না — দোকান শুধু পণ্য দেখার হিসাব রাখে।",

    "analyticsLive.hourly.title": "আজ ঘণ্টা অনুযায়ী অর্ডার",
    "analyticsLive.hourly.subtitle": "ঢাকার সময়",
    "analyticsLive.hourly.bar": "{hour}: {orders}টি অর্ডার",

    "analyticsLive.note.consent":
        "ক্রেতার সংখ্যা, কাজ আর পণ্য দেখা — এগুলো শুধু ট্র্যাকিংয়ে সম্মতি দেওয়া ক্রেতাদের। অর্ডারে সব অর্ডার আছে।",
    "analyticsLive.note.noGa4":
        "ক্রেতাদের Google Analytics সেশন দিয়ে গোনা হয়, তাই সেটিংস › ট্র্যাকিং-এ Google Analytics 4 চালু না করা পর্যন্ত সংখ্যা 0 থাকবে।",
    "analyticsLive.note.off":
        "ট্র্যাকিং বন্ধ, তাই এখানে শুধু অর্ডার দেখা যাচ্ছে। ক্রেতাদের দেখতে সেটিংস › ট্র্যাকিং-এ Google Analytics 4 বা Meta চালু করুন।",
};
