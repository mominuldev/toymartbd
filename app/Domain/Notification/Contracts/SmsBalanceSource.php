<?php

declare(strict_types=1);

namespace App\Domain\Notification\Contracts;

use App\Domain\Notification\DTOs\SmsBalance;

/**
 * An SMS driver that can report its account balance. Optional: a driver without a balance
 * API simply does not implement this, and the admin shows "not available for this provider".
 *
 * Implementations make an external HTTP call. They are called on demand from the admin,
 * never inside a database transaction (rule 4), and must not throw for a provider-side
 * failure: they return SmsBalance::unavailable() so the screen can say what went wrong.
 * They never log a credential (rule 20).
 */
interface SmsBalanceSource
{
    public function balance(): SmsBalance;
}
