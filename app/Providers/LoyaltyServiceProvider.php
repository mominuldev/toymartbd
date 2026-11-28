<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Loyalty\Listeners\EarnPointsOnDelivery;
use App\Domain\Loyalty\Listeners\ReversePointsOnRefund;
use App\Domain\Loyalty\Listeners\ReversePointsOnReturn;
use App\Domain\Loyalty\Models\LoyaltyAccount;
use App\Domain\Loyalty\Models\LoyaltyTransaction;
use App\Domain\Loyalty\Services\LoyaltySettings;
use App\Domain\Ordering\Events\OrderDelivered;
use App\Domain\Ordering\Events\OrderReturned;
use App\Domain\Ordering\Events\RefundApproved;
use App\Policies\LoyaltyPolicy;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Loyalty wiring (Figma B · 49–51; owner decision 2026-11-28: earn only). Loyalty listens to
 * Ordering's events and writes only its own tables (rule 2): points on delivery, taken back
 * on a refund or a return. Both its models share LoyaltyPolicy (rule 21).
 */
final class LoyaltyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(LoyaltySettings::class);
    }

    public function boot(): void
    {
        Event::listen(OrderDelivered::class, EarnPointsOnDelivery::class);
        Event::listen(RefundApproved::class, ReversePointsOnRefund::class);
        Event::listen(OrderReturned::class, ReversePointsOnReturn::class);

        Gate::policy(LoyaltyAccount::class, LoyaltyPolicy::class);
        Gate::policy(LoyaltyTransaction::class, LoyaltyPolicy::class);
    }
}
