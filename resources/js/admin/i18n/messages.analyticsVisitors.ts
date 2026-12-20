/**
 * Analytics › Visitors & funnel (Figma B · 24 premium pass 518:78370). Spread into `en` / `bn` in messages.ts.
 *
 * NEEDS NATIVE-SPEAKER REVIEW, like the rest of the Bangla UI copy. Digits stay Western (rule 36).
 */
export const analyticsVisitorsEn = {
    'analyticsVisitors.tab': 'Visitors & funnel',
    'analyticsVisitors.title': 'Visitors & funnel',
    'analyticsVisitors.subtitle': 'How shoppers move from a visit to an order — counted only for shoppers who allowed analytics tracking.',
    'analyticsVisitors.period': 'Period',
    'analyticsVisitors.from': 'From',
    'analyticsVisitors.to': 'To',
    'analyticsVisitors.range.today': 'Today',
    'analyticsVisitors.range.7d': 'Last 7 days',
    'analyticsVisitors.range.30d': 'Last 30 days',
    'analyticsVisitors.range.this_month': 'This month',
    'analyticsVisitors.range.last_month': 'Last month',
    'analyticsVisitors.range.custom': 'Custom range',
    'analyticsVisitors.loading': 'Loading visitors…',

    'analyticsVisitors.empty': 'No visits recorded in this period',
    'analyticsVisitors.emptyBody':
        'Nothing was recorded for {range}. Either tracking is switched off (Settings › Tracking needs a Google Analytics ID), or no shopper allowed analytics tracking on the cookie banner.',

    'analyticsVisitors.plain.label': 'In plain words · {range}',
    'analyticsVisitors.plain.orders': '{visits} shoppers visited and {placed} placed an order — {rate}% of visits.',
    'analyticsVisitors.plain.ordersUp': '{visits} shoppers visited and {placed} placed an order — {rate}% of visits, up from {previous}%.',
    'analyticsVisitors.plain.ordersDown': '{visits} shoppers visited and {placed} placed an order — {rate}% of visits, down from {previous}%.',
    'analyticsVisitors.plain.drop': 'The biggest drop is {from} → {to}: {before} reached {from}, {after} went on to {to} ({percent}% lost).',
    'analyticsVisitors.plain.noDrop': 'No step lost shoppers in this period.',
    'analyticsVisitors.plain.counted': 'Counted: only shoppers who allowed analytics tracking on the cookie banner, so real visits are higher.',
    'analyticsVisitors.plain.noPageViews': 'A visit means the shopper at least opened a product, added to cart or started checkout — plain page views aren’t recorded.',

    'analyticsVisitors.vsPrevious': 'vs previous period',
    'analyticsVisitors.points': ' pts',
    'analyticsVisitors.stat.visits': 'Visits',
    'analyticsVisitors.stat.visitsHint': 'Shoppers who allowed tracking',
    'analyticsVisitors.stat.orderRate': 'Order rate',
    'analyticsVisitors.stat.orderRateHint': '{placed} orders from {visits} visits',
    'analyticsVisitors.stat.cartToOrder': 'Cart to order',
    'analyticsVisitors.stat.cartToOrderHint': '{placed} of {carts} carts became orders',
    'analyticsVisitors.stat.delivered': 'Delivered rate',
    'analyticsVisitors.stat.deliveredHint': '{delivered} delivered so far · {open} still on the way',

    'analyticsVisitors.funnel.title': 'From visit to order',
    'analyticsVisitors.funnel.subtitle': 'Each step counts shoppers who reached it at least once',
    'analyticsVisitors.funnel.ofVisits': '{percent}% of visits',
    'analyticsVisitors.funnel.dropLabel': '{percent}% fewer than the step before',
    'analyticsVisitors.funnel.insight': 'Biggest drop: {from} → {to} ({percent}%).',
    'analyticsVisitors.funnel.oldRange': 'Orders older than {days} days can no longer be linked to a visit, so the order steps undercount for this period.',

    'analyticsVisitors.step.visited': 'Visited',
    'analyticsVisitors.step.viewed_product': 'Viewed a product',
    'analyticsVisitors.step.added_to_cart': 'Added to cart',
    'analyticsVisitors.step.reached_checkout': 'Reached checkout',
    'analyticsVisitors.step.placed_order': 'Placed an order',
    'analyticsVisitors.step.delivered': 'Delivered',
    'analyticsVisitors.short.visited': 'visit',
    'analyticsVisitors.short.viewed_product': 'product view',
    'analyticsVisitors.short.added_to_cart': 'cart',
    'analyticsVisitors.short.reached_checkout': 'checkout',
    'analyticsVisitors.short.placed_order': 'order',
    'analyticsVisitors.short.delivered': 'delivery',

    'analyticsVisitors.daily.title': 'Visits per day',
    'analyticsVisitors.daily.subtitle': 'Dhaka dates · orders on the same days',
    'analyticsVisitors.daily.orders': '{orders} ord',
    'analyticsVisitors.daily.row': '{day}: {visits} visits, {orders} orders',

    'analyticsVisitors.products.title': 'Most viewed products',
    'analyticsVisitors.products.subtitle': 'Views → added to cart',
    'analyticsVisitors.products.views': '{views} views',
    'analyticsVisitors.products.carts': '{carts} carts',
    'analyticsVisitors.products.empty': 'No product views recorded in this period.',

    'analyticsVisitors.note.title': 'Devices and places aren’t recorded',
    'analyticsVisitors.note.body': 'We keep no device or location data for visitors — only the steps above, for shoppers who allowed tracking.',
    'analyticsVisitors.note.unlinked': '{count} events have no visit id — the shopper allowed only ads tracking, or Google Analytics isn’t set up — so they aren’t counted here.',
} as const;
