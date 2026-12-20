<?php

declare(strict_types=1);

// Shipping label PDF (P6, resources/views/labels). Keys mirror lang/bn/labels.php.
// The sender's name and hotline come from Settings › Business details (CompanyDetails).
return [
    'from' => 'From',
    'to' => 'To',
    'phone' => 'Phone',
    'landmark' => 'Landmark',
    'consignment' => 'Consignment',
    'tracking' => 'Tracking code',
    'shipment' => 'Shipment',
    'order' => 'Order',
    'collect' => 'Collect on delivery',
    'prepaid' => 'Prepaid — collect nothing',
    'items' => ':count items',
    'item' => '1 item',
    'weight' => 'Weight',
    'note' => 'Note',
    'hotline_value' => 'Hotline: :phone',
    'courier' => 'Courier',
    'not_booked' => 'Not booked yet',
    'booked' => 'Booked',
];
