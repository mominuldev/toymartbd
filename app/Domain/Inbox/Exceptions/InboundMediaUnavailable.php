<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Exceptions;

use RuntimeException;

/** A customer's file that cannot be copied, ever: `gone`, `too_large`, `not_configured` or `refused` (F1c). */
final class InboundMediaUnavailable extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('Inbound media unavailable: '.$reason);
    }
}
