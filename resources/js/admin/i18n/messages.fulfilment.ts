/**
 * Manual fulfilment strings (P5, until Phase 6 courier booking): "Mark shipped" with an
 * optional courier name / tracking reference, "Mark delivered", and their bulk variants
 * on the order board. Spread into `en` / `bn` in messages.ts.
 *
 * NEEDS NATIVE-SPEAKER REVIEW, like the rest of the Bangla UI copy. Digits stay Western (rule 36).
 */
export const fulfilmentEn = {
    'orders.ship.action': 'Mark shipped',
    'orders.ship.title': 'Mark {number} shipped',
    'orders.ship.body': 'The parcel has left the shop — with a courier booked outside the system, or your own rider. Its stock is taken off the shelf now.',
    'orders.ship.courier': 'Courier',
    'orders.ship.courierHint': 'For example Pathao, Steadfast or own rider',
    'orders.ship.tracking': 'Tracking reference',
    'orders.ship.trackingHint': 'The consignment or tracking number on the courier receipt',
    'orders.ship.note': 'Note',
    'orders.ship.submit': 'Mark shipped',
    'orders.ship.done': '{number} marked shipped.',
    'orders.deliver.action': 'Mark delivered',
    'orders.deliver.title': 'Mark {number} delivered',
    'orders.deliver.body': 'The customer has the parcel. Revenue is recognised now; a cash-on-delivery payment is marked collected by the courier — the cash counts only when the courier pays it to you.',
    'orders.deliver.submit': 'Mark delivered',
    'orders.deliver.done': '{number} marked delivered.',
    'orders.bulk.ship': 'Mark shipped',
    'orders.bulk.shipping': 'Marking {count} shipped…',
    'orders.bulk.shippedAll': '{count} orders marked shipped.',
    'orders.bulk.deliver': 'Mark delivered',
    'orders.bulk.delivering': 'Marking {count} delivered…',
    'orders.bulk.deliveredAll': '{count} orders marked delivered.',
    'orders.rto.action': 'Returned to shop',
    'orders.rto.title': '{number} came back to the shop',
    'orders.rto.body': 'Delivery failed and the parcel is back with you. Its stock goes back on the shelf, an unpaid cash-on-delivery payment is cancelled and no revenue is recorded. For a courier booking, the courier’s return charge is booked as a cost.',
    'orders.rto.reason': 'Why delivery failed',
    'orders.rto.reasonPlaceholder': 'Choose a reason',
    'orders.rto.reasonRequired': 'Choose why delivery failed.',
    'orders.rto.reasons.customer_refused': 'Customer refused the parcel',
    'orders.rto.reasons.customer_unreachable': 'Customer could not be reached',
    'orders.rto.reasons.wrong_address': 'Wrong or incomplete address',
    'orders.rto.reasons.customer_cancelled': 'Customer cancelled at the door',
    'orders.rto.reasons.damaged': 'Damaged in transit',
    'orders.rto.reasons.other': 'Other',
    'orders.rto.submit': 'Record return',
    'orders.rto.charge': 'Courier’s return charge',
    'orders.rto.chargeHint': 'What the courier charged to bring the parcel back, from their bill. It is recorded as a courier cost. Leave empty if there was none.',
    'orders.rto.chargeInvalid': 'Enter an amount in taka, such as 60 or 60.50.',
    'orders.rto.chargeEntered': 'courier’s return charge {amount}',
    'orders.rto.done': '{number} recorded as returned to the shop.',
} as const;
