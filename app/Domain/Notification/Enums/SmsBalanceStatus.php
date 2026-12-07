<?php

declare(strict_types=1);

namespace App\Domain\Notification\Enums;

/**
 * What a balance check found. Only `available` carries a figure. Every other state is shown as
 * that state and never as a zero balance, because "৳0" would tell the owner to top up for no reason.
 */
enum SmsBalanceStatus: string
{
    /** The provider returned a balance we could read. */
    case Available = 'available';
    /** The driver has no provider account behind it (log, null) or no balance API (sms_net_bd). */
    case Unsupported = 'unsupported';
    /** The driver needs credentials that are not saved yet. */
    case NotConfigured = 'not_configured';
    /** The provider was unreachable, refused the credentials, or answered in a shape we cannot read. */
    case Unavailable = 'unavailable';
}
