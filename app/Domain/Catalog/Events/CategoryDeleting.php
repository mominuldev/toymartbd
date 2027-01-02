<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * An empty category is about to be deleted for good. Fired INSIDE the Action's transaction,
 * before the row goes, so each domain can drop what it holds on it (SEO fields) and a failure
 * rolls everything back. Listeners must be synchronous. After commit, CategoryChanged follows
 * as for any other category write.
 */
final readonly class CategoryDeleting
{
    use Dispatchable;

    public function __construct(public int $categoryId) {}
}
