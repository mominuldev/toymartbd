/**
 * Store settings — Checkout & delivery rules (Figma B · 38), spread into `en` / `bn` in messages.ts. Own file so parallel work on other screens
 * does not collide.
 *
 * NEEDS NATIVE-SPEAKER REVIEW, like the rest of the Bangla UI copy. Digits stay Western.
 */
export const checkoutSettingsEn = {
    'checkoutSettings.title': 'Checkout & delivery rules',
    'checkoutSettings.saved': 'Checkout & delivery rules saved',
    'checkoutSettings.alwaysOn': 'Always on',
    'checkoutSettings.notAvailable': 'Not available yet',
    'checkoutSettings.guest.label': 'Guest checkout (no account needed)',
    'checkoutSettings.guest.caption': 'Customers check out with name and phone. An account is optional, so this cannot be switched off.',
    'checkoutSettings.cod.label': 'Cash on delivery available everywhere',
    'checkoutSettings.cod.noOnline': 'Every area we deliver to. No online payment is connected yet, so COD stays on.',
    'checkoutSettings.cod.online': 'Every area we deliver to. Online payment also accepted: {methods}.',
    'checkoutSettings.cod.advance': 'COD over {threshold} in {zones} is held until a {amount} advance is arranged by phone.',
    'checkoutSettings.advance.label': 'Require advance from high-risk orders (via bKash)',
    'checkoutSettings.advance.noGateway':
        'No bKash gateway is connected, so checkout cannot take an advance. Orders scoring {score} or more are held for verification instead, never cancelled.',
    'checkoutSettings.advance.noFlow':
        'Checkout cannot take a part payment yet. Orders scoring {score} or more are held for verification instead, never cancelled.',
    'checkoutSettings.free.label': 'Free delivery on orders of {amount} or more',
    'checkoutSettings.free.labelOff': 'Free delivery above a set order value',
    'checkoutSettings.free.caption': 'Applies in every zone, not only inside Dhaka. Same setting as in Courier settings.',
    'checkoutSettings.free.amount': 'Free delivery from (৳)',
    'checkoutSettings.free.invalid': 'Enter an amount above 0, like 3000 or 2999.50.',
    'checkoutSettings.notes.label': 'Allow order notes',
    'checkoutSettings.notes.caption': 'Customers can add a note of up to {max} characters; staff see it on the order.',
    'checkoutSettings.zone.inside_dhaka_metro': 'Inside Dhaka',
    'checkoutSettings.zone.dhaka_suburb': 'Dhaka suburbs',
    'checkoutSettings.zone.outside_dhaka': 'Outside Dhaka',
    'checkoutSettings.method.sslcommerz': 'SSLCommerz',
    'checkoutSettings.method.bkash': 'bKash',
    'checkoutSettings.method.nagad': 'Nagad',
    'checkoutSettings.method.card': 'Card',
    'checkoutSettings.charges.caption':
        'Customer-facing delivery charges (placeholders to confirm), plus a per-kg step for heavy parcels. Today they come from the default courier’s rate card ({courier}).',
    'checkoutSettings.charges.noCourier': 'No courier is active, so checkout cannot quote a delivery charge.',
    'checkoutSettings.charges.none': 'Not set',
    'checkoutSettings.charges.edit': 'Edit in Courier settings',
} as const;
