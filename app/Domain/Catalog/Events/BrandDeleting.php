<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A brand no product uses is about to be deleted for good. Fired INSIDE the Action's
 * transaction, before the row goes, so each domain can drop what it holds on it (SEO fields)
 * and a failure rolls everything back. Listeners must be synchronous. After commit,
 * BrandChanged follows as for any other brand write.
 */
final readonly class BrandDeleting
{
    use Dispatchable;

    public function __construct(public int $brandId) {}
}
