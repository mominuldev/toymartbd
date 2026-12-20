/**
 * Analytics › Live (Figma B · 24 premium pass 522:81629 / 522:82129). Spread into `en` / `bn` in messages.ts.
 *
 * NEEDS NATIVE-SPEAKER REVIEW, like the rest of the Bangla UI copy. Digits stay Western (rule 36).
 */
export const analyticsLiveEn = {
    "analyticsLive.tab": "Live",
    "analyticsLive.title": "Live",
    "analyticsLive.subtitle":
        "What is happening in the shop right now. Updates every minute.",
    "analyticsLive.status.live": "Live · updated {time}",
    "analyticsLive.status.paused": "Paused · updated {time}",
    "analyticsLive.pause": "Pause",
    "analyticsLive.resume": "Resume",
    "analyticsLive.loading": "Loading what is happening now…",

    "analyticsLive.plain.label": "In plain words · right now",
    "analyticsLive.plain.shoppers":
        "{active} shoppers are on the shop now; {checkout} of them are at checkout.",
    "analyticsLive.plain.shoppersOne":
        "1 shopper is on the shop now; {checkout} of them at checkout.",
    "analyticsLive.plain.noShoppers":
        "No shoppers who allowed tracking are on the shop right now.",
    "analyticsLive.plain.trackingOff":
        "Shopper counts are off: no tracking is switched on.",
    "analyticsLive.plain.ordersMore":
        "{orders} orders today so far for {value} — {difference} more than this time yesterday.",
    "analyticsLive.plain.ordersFewer":
        "{orders} orders today so far for {value} — {difference} fewer than this time yesterday.",
    "analyticsLive.plain.ordersSame":
        "{orders} orders today so far for {value} — the same as this time yesterday.",
    "analyticsLive.plain.noOrders":
        "No orders yet today — {yesterday} by this time yesterday.",
    "analyticsLive.plain.lastOrder": "The last order came {ago}.",
    "analyticsLive.plain.lastOrderFrom":
        "The last order came {ago} from {district}.",
    "analyticsLive.plain.lastOrderProduct":
        "The last order came {ago} ({product}).",
    "analyticsLive.plain.lastOrderFromProduct":
        "The last order came {ago} from {district} ({product}).",

    "analyticsLive.kpi.now": "On the shop now",
    "analyticsLive.kpi.nowHint": "Active in the last {minutes} minutes",
    "analyticsLive.kpi.checkout": "At checkout",
    "analyticsLive.kpi.checkoutHint": "Started checkout, not ordered yet",
    "analyticsLive.kpi.orders": "Orders today",
    "analyticsLive.kpi.ordersHint": "{value} placed",
    "analyticsLive.kpi.last": "Last order",
    "analyticsLive.kpi.lastValue": "{minutes} min",
    "analyticsLive.kpi.lastNone": "No orders yet",

    "analyticsLive.ago.now": "just now",
    "analyticsLive.ago.minutes": "{minutes} min ago",
    "analyticsLive.ago.hours": "{hours} h ago",
    "analyticsLive.ago.days": "{days} d ago",
    "analyticsLive.ago.plainMinutes": "{minutes} minutes ago",
    "analyticsLive.ago.plainMinute": "1 minute ago",

    "analyticsLive.feed.title": "What is happening",
    "analyticsLive.feed.subtitle":
        "Newest first · shoppers who allowed tracking, and every order",
    "analyticsLive.feed.subtitleOrders":
        "Newest first · orders only (tracking is off)",
    "analyticsLive.feed.empty":
        "Nothing yet. Orders and shopper activity from the last 24 hours show here.",
    "analyticsLive.feed.order": "Order placed",
    "analyticsLive.feed.view_item": "Viewing",
    "analyticsLive.feed.add_to_cart": "Added to cart",
    "analyticsLive.feed.begin_checkout": "Started checkout",
    "analyticsLive.feed.items": "{count} items",
    "analyticsLive.feed.item": "1 item",

    "analyticsLive.viewing.title": "Being viewed now",
    "analyticsLive.viewing.subtitle": "Products · last {minutes} minutes",
    "analyticsLive.viewing.shoppers": "{count} shoppers",
    "analyticsLive.viewing.shopper": "1 shopper",
    "analyticsLive.viewing.empty":
        "Nobody who allowed tracking is looking at a product right now.",
    "analyticsLive.viewing.noPages":
        "Pages are not counted — the shop records product views only.",

    "analyticsLive.hourly.title": "Orders today by hour",
    "analyticsLive.hourly.subtitle": "Dhaka time",
    "analyticsLive.hourly.bar": "{hour}: {orders} orders",

    "analyticsLive.note.consent":
        "Shopper counts, activity and product views cover shoppers who allowed tracking. Orders cover every order.",
    "analyticsLive.note.noGa4":
        "Shoppers are counted by their Google Analytics session, so the counts stay at 0 until Google Analytics 4 is switched on in Settings › Tracking.",
    "analyticsLive.note.off":
        "Tracking is switched off, so only orders show here. Switch on Google Analytics 4 or Meta in Settings › Tracking to see shoppers.",
} as const;
