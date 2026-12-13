<?php

declare(strict_types=1);

/*
 * Unfinished orders (docs/api/unfinished-orders.md): checkouts that captured a phone (or a
 * signed-in customer) and have items, but never became an order. Staff call them.
 */
return [
    // A cart must be idle this long before it is listed — nobody is called mid-checkout.
    'idle_minutes' => (int) env('UNFINISHED_ORDERS_IDLE_MINUTES', 30),

    // How far back the list and its figures look, by the cart's last change.
    'window_days' => (int) env('UNFINISHED_ORDERS_WINDOW_DAYS', 7),
];
