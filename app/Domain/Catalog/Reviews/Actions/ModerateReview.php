<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Reviews\Actions;

use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Catalog\Events\ProductPageChanged;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Reviews\Enums\ReviewStatus;
use App\Domain\Catalog\Reviews\Models\Review;
use App\Domain\Catalog\Reviews\Services\RatingAggregates;
use Illuminate\Support\Facades\DB;

/**
 * Approve or reject a review (P4-CAT-12) and recompute the product's rating from its
 * approved reviews in the same transaction, so the aggregate is never out of step
 * with what the storefront lists. Moving an approved review back to rejected (or
 * the reverse) is allowed; re-applying the same status changes nothing. When the
 * card's rating or count changed, ProductChanged fires after commit (listings + PDP
 * revalidation, listing stats); when only the page's review list changed,
 * ProductPageChanged purges the product page alone (audit FU-W2).
 */
final readonly class ModerateReview
{
    public function __construct(private RatingAggregates $aggregates) {}

    public function handle(Review $review, ReviewStatus $status, int $moderatorId): Review
    {
        return DB::transaction(function () use ($review, $status, $moderatorId): Review {
            $review = Review::query()->lockForUpdate()->findOrFail($review->id);

            if ($review->status === $status) {
                return $review;
            }

            $touchesPublic = $review->status === ReviewStatus::Approved || $status === ReviewStatus::Approved;

            $review->forceFill([
                'status' => $status,
                'moderated_by' => $moderatorId,
                'moderated_at' => now(),
            ])->save();

            $cardChanged = $this->aggregates->recompute($review->product_id);

            if ($touchesPublic) {
                $slug = Product::withTrashed()->whereKey($review->product_id)->value('slug');
                if (is_string($slug)) {
                    // The card shows the rating and count: only a change to them purges the listings (audit FU-W2).
                    $cardChanged
                        ? ProductChanged::dispatch($review->product_id, $slug)
                        : ProductPageChanged::dispatch($review->product_id, $slug);
                }
            }

            return $review;
        });
    }
}
