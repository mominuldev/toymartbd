<?php

declare(strict_types=1);

// Admin order create / edit messages (P4-ORD-06/07). Keys mirror lang/bn/orders.php.
return [
    'compose' => [
        'no_lines' => 'Add at least one product.',
        'coupon_lost' => "This order's coupon can no longer be applied to these items.",
        'landmark_required' => 'Add a landmark — riders navigate by landmarks.',
    ],
    'rto' => [
        'return_charge_set_by_rate_card' => "This courier's rate card already sets the return charge (:amount). Leave the courier's return charge empty.",
        'return_charge_max' => "The courier's return charge can be at most :max.",
    ],
    'unfinished' => [
        'closed' => 'This checkout is already closed — the customer placed it, or it expired. Refresh the list.',
        'callback_required' => 'Pick when to call back.',
    ],
];
