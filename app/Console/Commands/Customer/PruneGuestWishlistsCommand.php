<?php

declare(strict_types=1);

namespace App\Console\Commands\Customer;

use App\Domain\Customer\Actions\PruneGuestWishlists;
use Illuminate\Console\Command;

/** Expired guest wishlist cleanup: scheduled hourly, bounded per run. */
final class PruneGuestWishlistsCommand extends Command
{
    protected $signature = 'toymart:wishlists:prune {--limit=5000 : At most this many guest wishlists per run}';

    protected $description = 'Delete guest wishlists whose sliding expiry has passed (60 days after the last save or remove)';

    public function handle(PruneGuestWishlists $prune): int
    {
        $deleted = $prune->handle(max(1, (int) $this->option('limit')));
        $this->info("Deleted {$deleted} expired guest wishlists.");

        return self::SUCCESS;
    }
}
