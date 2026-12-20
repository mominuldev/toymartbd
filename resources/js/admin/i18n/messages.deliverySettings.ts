/**
 * Store settings › Delivery areas & timing, spread into `en` / `bn` in messages.ts. Own file so parallel work on other screens
 * does not collide.
 *
 * NEEDS NATIVE-SPEAKER REVIEW, like the rest of the Bangla UI copy. Digits stay Western.
 */
export const deliverySettingsEn = {
    'deliverySettings.nav': 'Delivery areas & timing',
    'deliverySettings.title': 'Delivery areas & timing',
    'deliverySettings.placeholders':
        'Placeholder values until the owner confirms them: the cut-off, delivery days, which districts count as Dhaka metro or suburb, the not-serviced list and the COD advance. Every delivery quote and checkout uses what is saved here.',
    'deliverySettings.needsRates': 'Saving these also needs the courier rates permission, because they change what every delivery quote charges and promises.',
    'deliverySettings.saved': 'Delivery areas & timing saved',
    'deliverySettings.timing.title': 'Order cut-off & delivery time',
    'deliverySettings.timing.description': 'When an order leaves, and how many working days it takes to arrive in each zone.',
    'deliverySettings.cutoff.label': 'Order cut-off',
    'deliverySettings.cutoff.hint': 'Dhaka time ({timezone}). Orders placed at or after it leave the next working day.',
    'deliverySettings.eta.min': '{zone}: fastest, in working days',
    'deliverySettings.eta.max': '{zone}: slowest, in working days',
    'deliverySettings.eta.days': 'days',
    'deliverySettings.eta.caption': 'Working days after dispatch; Fridays and published holidays are skipped. 0 means same day.',
    'deliverySettings.zones.title': 'Delivery zones',
    'deliverySettings.zones.description': 'Which districts are charged as Inside Dhaka or Dhaka suburbs. Every other district is Outside Dhaka.',
    'deliverySettings.zones.metro': 'Inside Dhaka (city districts)',
    'deliverySettings.zones.metroHint': 'Every address in these districts, with or without an upazila, is charged as Inside Dhaka.',
    'deliverySettings.zones.suburb': 'Dhaka suburbs (whole districts)',
    'deliverySettings.zones.suburbHint': 'Every address in these districts is charged as Dhaka suburbs.',
    'deliverySettings.zones.inMetro': 'Inside Dhaka',
    'deliverySettings.zones.inSuburb': 'Suburb',
    'deliverySettings.zones.upazilaFlags':
        'Some upazilas are marked metro or suburb on the upazila itself (geography data) and are not changed here. In an Inside Dhaka district that mark is ignored: the whole district is Inside Dhaka.',
    'deliverySettings.notServiced.title': 'Areas we do not deliver to',
    'deliverySettings.notServiced.description': 'Customers there see “not serviced” instead of a charge and cannot check out to that address.',
    'deliverySettings.notServiced.label': 'Not-serviced upazilas',
    'deliverySettings.notServiced.hint': 'Search by upazila or district, in English or Bangla.',
    'deliverySettings.cod.title': 'COD advance',
    'deliverySettings.cod.description': 'Large cash-on-delivery orders in chosen zones are held until an advance is arranged by phone.',
    'deliverySettings.cod.toggle': 'Require a COD advance',
    'deliverySettings.cod.off': 'Off: no COD order needs an advance.',
    'deliverySettings.cod.zones': 'Zones',
    'deliverySettings.cod.threshold': 'Order subtotal above',
    'deliverySettings.cod.thresholdHint': 'COD orders above this subtotal need the advance.',
    'deliverySettings.cod.amount': 'Advance amount',
    'deliverySettings.cod.amountHint': 'Less than the subtotal threshold.',
    'deliverySettings.picker.chosen': 'Chosen: {label}',
    'deliverySettings.picker.none': 'None chosen',
    'deliverySettings.picker.remove': 'Remove {name}',
    'deliverySettings.picker.search': 'Search {label}',
    'deliverySettings.picker.searchPlaceholder': 'Search by name',
    'deliverySettings.picker.noMatch': 'No match',
    'deliverySettings.error.days': 'Enter whole days from 0 to 30.',
    'deliverySettings.error.money': 'Enter an amount like 5000 or 200.50.',
    'deliverySettings.checkoutLink': 'Zones, delivery days and the COD advance: Delivery areas & timing',
} as const;
