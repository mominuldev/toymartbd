<?php

declare(strict_types=1);

namespace App\Console\Commands\Catalog;

use App\Domain\Catalog\Services\ListingStats;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Checks the listing projection `product_listing_stats` against variants and stock (audit
 * A-2); with --repair, rebuilds every row that differs. Scheduled nightly with --repair in
 * routes/console.php. Drift means a write reached variants or stock without the observer or
 * StockLevelChanged — a bulk SQL write, or a refresh that exhausted its retries.
 */
final class ListingStatsCommand extends Command
{
    protected $signature = 'toymart:catalog:listing-stats {--repair : rebuild the rows that differ}';

    protected $description = 'Check product_listing_stats against variants and stock; --repair rebuilds what differs';

    public function handle(ListingStats $stats): int
    {
        $drift = $stats->drift();

        if ($drift === []) {
            $this->info('Listing stats match variants and stock.');

            return self::SUCCESS;
        }

        $sample = array_slice($drift, 0, 20);
        $this->warn(count($drift).' product(s) differ from variants and stock.');
        $this->table(['product', 'expected', 'stored'], array_map(static fn (array $d): array => [
            $d['product_id'],
            $d['expected'] === null ? '—' : "{$d['expected']['price_min']} · in stock {$d['expected']['in_stock']}",
            $d['actual'] === null ? '—' : "{$d['actual']['price_min']} · in stock {$d['actual']['in_stock']}",
        ], $sample));

        if (! $this->option('repair')) {
            return self::FAILURE;
        }

        $changed = $stats->rebuild();
        Log::warning('Listing stats drift repaired.', ['products' => count($drift), 'product_ids' => array_column($sample, 'product_id')]);
        $this->info("Repaired {$changed} product(s).");

        return self::SUCCESS;
    }
}
