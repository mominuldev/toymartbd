<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Exceptions;

use App\Domain\Fulfilment\Enums\ShipmentStatus;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * A manual return to origin on a shipment no courier holds for a dispatched order (pending,
 * failed, cancelled, delivered, already returned) — a 409 `conflict`.
 */
final class ShipmentNotReturnable extends ConflictHttpException
{
    public static function for(string $number, ShipmentStatus $status): self
    {
        return new self("Shipment {$number} is {$status->value}: it cannot be recorded as returned to the shop.");
    }
}
