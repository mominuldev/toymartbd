<?php

declare(strict_types=1);

// Catalog refusals shown to staff.
return [
    'delete_blocked' => [
        'orders' => 'This product is in past orders, so it cannot be deleted. Archive it instead.',
        'stock' => 'This product has stock history, so it cannot be deleted. Archive it instead.',
        'purchases' => 'This product is on a purchase order, so it cannot be deleted. Archive it instead.',
        'reviews' => 'This product has customer reviews, so it cannot be deleted. Archive it instead.',
        'flash_sales' => 'This product is in a flash sale, so it cannot be deleted. Archive it instead.',
        'carts' => 'This product is in a shopper\'s cart, so it cannot be deleted. Archive it instead.',
    ],
];
