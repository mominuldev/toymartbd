<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A purchase receipt moved the weighted-average cost of these variants at the receiving
 * location (ReceivePurchasedStock). Catalog sets each variant's `cost_price` — its current
 * replacement cost, DATABASE-DESIGN §3.1 — from it (rule 2: Catalog's table is written by
 * Catalog, AUDIT C-9).
 *
 * Deliberately NOT ShouldDispatchAfterCommit: the listener runs synchronously inside the
 * receipt's transaction, so the cost and the stock commit or roll back together, exactly as
 * when Inventory wrote the column itself.
 */
final readonly class ReplacementCostsChanged
{
    use Dispatchable;

    /** @param  array<int, string>  $costs  variant id → new cost, 2 dp decimal string */
    public function __construct(public array $costs) {}
}
