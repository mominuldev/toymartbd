<?php

declare(strict_types=1);

// Loyalty (Figma B · 49–51) — server messages. Western digits in both languages (rule 36).
return [
    'adjust_over_limit' => 'Staff can adjust up to :limit points at a time. Ask the owner to make a larger adjustment.',
    'adjust_below_zero' => 'This would take the balance below zero. The customer has :balance points.',
    'first_tier_from_zero' => 'The first tier must qualify from ৳0.',
    'tiers_ascending' => 'Each tier must qualify from more than the one before it.',
    'multiplier_range' => 'The multiplier must be between 1 and 10.',
];
