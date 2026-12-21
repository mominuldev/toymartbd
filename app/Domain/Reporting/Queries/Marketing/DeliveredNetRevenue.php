<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Queries\Marketing;

use Illuminate\Database\Query\Builder;

/**
 * One definition of what a coupon or promotion "brought", shared by Marketing analytics and the
 * coupon/promotion usage report so one deal never shows two figures (audit FU-Q1, FU-Q2):
 *
 *   delivered    the order reached the customer: `orders.delivered_at` is set. A return to origin
 *                (refused at the door, never delivered) never sets it, so it never counts — its
 *                status (`returned`) alone would.
 *   net revenue  `order_financials.revenue − refund_amount`: recognised product revenue after
 *                discounts, without delivery, less what was refunded (rule 10: revenue comes from
 *                the ledger, through the Finance projection) — the customer lifetime value's
 *                definition. Zero for an order not delivered.
 */
final class DeliveredNetRevenue
{
    /** Left-joins `order_financials as {$alias}` on the orders alias. */
    public static function join(Builder $query, string $orders, string $alias = 'ofin'): Builder
    {
        return $query->leftJoin("order_financials as {$alias}", "{$alias}.order_id", '=', "{$orders}.id");
    }

    /** SQL: 1 for a delivered order, else 0. */
    public static function deliveredFlag(string $orders): string
    {
        return "CASE WHEN {$orders}.delivered_at IS NOT NULL THEN 1 ELSE 0 END";
    }

    /** SQL: the order's net revenue when delivered, else 0. */
    public static function netRevenue(string $orders, string $alias = 'ofin'): string
    {
        return "CASE WHEN {$orders}.delivered_at IS NOT NULL THEN COALESCE({$alias}.revenue, 0) - COALESCE({$alias}.refund_amount, 0) ELSE 0 END";
    }
}
