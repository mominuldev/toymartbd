/**
 * Unfinished orders (Figma B · 02b 789:76264; docs/api/unfinished-orders.md), spread into `en` / `bn` in messages.ts.
 *
 * NEEDS NATIVE-SPEAKER REVIEW, like the rest of the Bangla UI copy. Digits stay Western (rule 36).
 */
export const unfinishedEn = {
    'nav.orders.all': 'All orders',
    'nav.orders.unfinished': 'Unfinished',

    'unfinished.title': 'Unfinished orders',
    'unfinished.crumbSell': 'Sell',
    'unfinished.crumbOrders': 'Orders',
    'unfinished.subtitle': 'Checkouts that left a phone number but were never placed — listed after {minutes} min idle, for {days} days.',
    'unfinished.abandonedLink': 'Abandoned-cart reminders',

    'unfinished.kpi.label': 'Unfinished order figures',
    'unfinished.kpi.open': 'Open',
    'unfinished.kpi.openHint': 'Phone captured, order never placed',
    'unfinished.kpi.notContacted': 'Not contacted',
    'unfinished.kpi.oldest': 'Oldest {age} — call these first',
    'unfinished.kpi.oldestDays': 'Oldest from {day} — call these first',
    'unfinished.kpi.allCalled': 'Everyone has been called',
    'unfinished.kpi.recovered': 'Recovered',
    'unfinished.kpi.placed': 'placed',
    'unfinished.kpi.delivered': 'delivered',
    'unfinished.kpi.value': 'Cart value open',
    'unfinished.kpi.valueHint': '{count} checkouts still open',

    'unfinished.tabs': 'Follow-up status',
    'unfinished.tab.all': 'All',
    'unfinished.tab.not_contacted': 'Not contacted',
    'unfinished.tab.follow_up': 'Follow-up',
    'unfinished.tab.converted': 'Converted',
    'unfinished.tab.dropped': 'Dropped',

    'unfinished.search': 'Search unfinished orders',
    'unfinished.searchPlaceholder': 'Name or phone digits…',

    'unfinished.col.customer': 'Customer',
    'unfinished.col.cart': 'Cart',
    'unfinished.col.value': 'Value',
    'unfinished.col.active': 'Last active',
    'unfinished.col.history': 'History',
    'unfinished.col.followUp': 'Follow-up',
    'unfinished.col.actions': 'Actions',

    'unfinished.guest': 'Guest',
    'unfinished.items': '{count} items',
    'unfinished.item': '1 item',
    'unfinished.more': '+{count}',
    'unfinished.history.new': 'New phone',
    'unfinished.history.delivered': '{count} delivered',
    'unfinished.history.returned': '{returned} of {orders} returned',
    'unfinished.history.orders': '{count} orders',

    'unfinished.status.not_contacted': 'Not contacted',
    'unfinished.status.follow_up': 'Follow-up',
    'unfinished.status.converted': 'Converted',
    'unfinished.status.dropped': 'Dropped',

    'unfinished.outcome.no_answer': 'No answer',
    'unfinished.outcome.switched_off': 'Phone switched off',
    'unfinished.outcome.call_back': 'Call back',
    'unfinished.outcome.will_order': 'Will order',
    'unfinished.outcome.not_interested': 'Not interested',
    'unfinished.outcome.wrong_number': 'Wrong number',

    'unfinished.callbackAt': 'Call back {when}',
    'unfinished.by': '{name} · {when}',
    'unfinished.unassigned': 'Nobody has called yet',

    'unfinished.action.call': 'Call {name}',
    'unfinished.action.callNoPii': 'The full number needs permission to see customer details',
    'unfinished.action.create': 'Create order',
    'unfinished.action.open': 'Open {name}',

    'unfinished.empty.title': 'No unfinished orders',
    'unfinished.empty.body': 'Checkouts that leave a phone and stop show up here once they have been idle for a while.',
    'unfinished.empty.filtered': 'Nothing matches this tab or search.',
    'unfinished.shown': 'Showing {count}',
    'unfinished.loadMore': 'Load more',

    'unfinished.note': 'Follow-up is a staff phone call — nothing on this screen messages the customer. The one automatic SMS reminder per cart goes only to customers who agreed to it, and never during quiet hours (21:00–09:00 Dhaka).',

    'unfinished.drawer.close': 'Close',
    'unfinished.drawer.lines': 'In the cart',
    'unfinished.drawer.unavailable': 'Can no longer be sold',
    'unfinished.drawer.stock': '{count} in stock',
    'unfinished.drawer.value': 'Cart value (last priced, before delivery)',
    'unfinished.drawer.consentYes': 'Agreed to one SMS reminder',
    'unfinished.drawer.consentNo': 'No SMS reminder consent',
    'unfinished.drawer.log': 'Call log',
    'unfinished.drawer.noCalls': 'No calls logged yet.',
    'unfinished.drawer.converted': 'Became order {number}',
    'unfinished.drawer.closed': 'This checkout is closed — no more calls can be logged.',

    'unfinished.form.title': 'Log a call',
    'unfinished.form.outcome': 'Outcome',
    'unfinished.form.callbackAt': 'Call back at',
    'unfinished.form.callbackHint': 'Dhaka time. Required for “Call back”.',
    'unfinished.form.note': 'Note',
    'unfinished.form.noteHint': 'Optional. What the customer said — staff only.',
    'unfinished.form.save': 'Save call',
    'unfinished.form.saved': 'Call logged',
    'unfinished.form.closed': 'This checkout is already closed — the customer placed it, or it expired.',

    'unfinished.compose.from': 'From an unfinished checkout: {count} lines added from the customer’s cart. Placing this order closes their cart.',
    'unfinished.compose.skipped': '{count} lines can no longer be sold and were left out.',
} as const;
