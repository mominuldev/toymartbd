<?php

declare(strict_types=1);

namespace App\Console\Commands\Database;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Audit D-23: the reference columns that got their foreign key in the `2026_12_30_4xxxxx`
 * migrations. Run it on an existing database BEFORE migrating: an orphan makes that ALTER fail
 * (and on MySQL an FK is added with a table copy). Counts orphans per column; read-only, never
 * changes a row. Exits 1 when any column has orphans.
 */
final class ReportOrphansCommand extends Command
{
    /** child table, column, parent table */
    public const array REFERENCES = [
        ['coupon_usages', 'order_id', 'orders'],
        ['coupon_usages', 'customer_id', 'customers'],
        ['promotion_usages', 'customer_id', 'customers'],
        ['carts', 'customer_id', 'customers'],
        ['carts', 'order_id', 'orders'],
        ['carts', 'recovered_order_id', 'orders'],
        ['carts', 'shipping_address_id', 'addresses'],
        ['carts', 'merged_into_cart_id', 'carts'],
        ['cart_recoveries', 'customer_id', 'customers'],
        ['automation_sends', 'customer_id', 'customers'],
        ['automation_sends', 'coupon_id', 'coupons'],
        ['automation_sends', 'notification_log_id', 'notification_logs'],
        ['notification_preferences', 'customer_id', 'customers'],
        ['customers', 'user_id', 'users'],
        ['shipments', 'courier_location_id', 'courier_locations'],
        ['invoices', 'order_event_id', 'order_events'],
        ['slug_history', 'user_id', 'users'],
        ['expenses', 'shipment_id', 'shipments'],
        ['retargeting_sends', 'customer_id', 'customers'],
        ['retargeting_sends', 'cart_id', 'carts'],
        ['retargeting_sends', 'notification_log_id', 'notification_logs'],
        ['retargeting_campaigns', 'coupon_id', 'coupons'],
        ['inbox_unanswered_questions', 'last_message_id', 'inbox_messages'],
    ];

    protected $signature = 'toymart:db:orphans';

    protected $description = 'Count reference values with no parent row, for the columns that have no foreign key yet (read-only)';

    public function handle(): int
    {
        $rows = [];
        $total = 0;
        foreach (self::REFERENCES as [$child, $column, $parent]) {
            $orphans = DB::table($child)
                ->whereNotNull("{$child}.{$column}")
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from($parent)->whereColumn("{$parent}.id", "{$child}.{$column}"))
                ->count();
            $total += $orphans;
            $rows[] = ["{$child}.{$column}", $parent, $orphans];
        }

        $this->table(['column', 'references', 'orphans'], $rows);
        if ($total === 0) {
            $this->info('No orphans: every listed column can take its foreign key.');

            return self::SUCCESS;
        }
        $this->warn("{$total} orphaned value(s). Decide per column (null them or restore the parent) before adding its foreign key.");

        return self::FAILURE;
    }
}
