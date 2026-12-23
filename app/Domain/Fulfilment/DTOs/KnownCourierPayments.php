<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\DTOs;

/** What was already imported for one courier, so a driver does not fetch or report it again. */
final readonly class KnownCourierPayments
{
    /** @var array<string, true> */
    private array $references;

    /** @var array<string, true> */
    private array $consignments;

    /**
     * @param  list<string>  $references  statement references already imported
     * @param  list<string>  $consignments  parcels on a statement still under review, or booked
     */
    public function __construct(array $references = [], array $consignments = [])
    {
        $this->references = array_fill_keys($references, true);
        $this->consignments = array_fill_keys($consignments, true);
    }

    public function hasReference(string $reference): bool
    {
        return isset($this->references[$reference]);
    }

    public function hasConsignment(string $consignmentId): bool
    {
        return isset($this->consignments[$consignmentId]);
    }
}
