<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Pos;

use App\Domain\Customer\Support\CustomerPhoneMask;
use App\Domain\Ordering\Models\Order;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;

/**
 * A customer's number as the POS returns it (rule 20, audit FU-A1): `phone_masked` always,
 * `phone` (national, 01XXXXXXXXX) only to a viewer holding customers.view_pii — or when the
 * cashier already knows it, because they typed that exact number (an exact-number lookup, the
 * phone a resumed cart is rung up with). A pos.use-only role can still sell to anyone whose
 * number it types; it cannot harvest numbers from a name search.
 */
final class PosCustomerPhone
{
    /** @return array{phone: string|null, phone_masked: string} */
    public static function for(?string $phone, Request $request, bool $known = false): array
    {
        if ($phone === null) {
            return ['phone' => null, 'phone_masked' => ''];
        }
        $user = $request->user();
        $reveal = $known || ($user instanceof User && $user->can('viewPii', Order::class));

        return [
            'phone' => $reveal ? (PhoneNumber::tryParse($phone)?->national() ?? '') : null,
            'phone_masked' => CustomerPhoneMask::mask($phone),
        ];
    }
}
