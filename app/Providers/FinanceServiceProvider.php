<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Finance\Contracts\Ledger;
use App\Domain\Finance\Listeners\Orders\RecognizeRevenueOnDelivery;
use App\Domain\Finance\Services\EloquentLedger;
use App\Domain\Finance\Services\OrderLedgerSources;
use App\Domain\Ordering\Events\OrderDelivered;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Finance wiring (Phase 5): the Ledger contract every domain's Finance listener writes
 * through, and the listeners that turn other domains' events into ledger entries (rule 2).
 * Listeners for another area live under app/Domain/Finance/Listeners/<Area>/ and are
 * registered here.
 */
final class FinanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(OrderLedgerSources::class);
        $this->app->bind(Ledger::class, EloquentLedger::class);
    }

    public function boot(): void
    {
        // Orders: revenue recognised on delivery (§4.3). Cancel before delivery: nothing to do.
        Event::listen(OrderDelivered::class, RecognizeRevenueOnDelivery::class);

        // Online payments: gateway_fee (recognised, not cash) once captured AND delivered (§7.6).
        Event::listen(OrderDelivered::class, \App\Domain\Finance\Listeners\Payments\RecordGatewayFee::class);
        Event::listen(\App\Domain\Payment\Events\PaymentStatusChanged::class, \App\Domain\Finance\Listeners\Payments\RecordGatewayFee::class);

        // Return to origin for an order shipped outside the system: the staff-typed courier
        // return charge, booked as a courier return charge (§4.4, owner decision 2026-11-29).
        Event::listen(\App\Domain\Ordering\Events\ManualReturnChargeEntered::class, \App\Domain\Finance\Listeners\Courier\RecordManualReturnChargeInLedger::class);

        // Courier COD settlement (§4.5): confirmed lines → cod_received + unbooked courier costs.
        Event::listen(\App\Domain\Finance\Events\CourierSettlementReconciled::class, \App\Domain\Finance\Listeners\Settlement\BookCourierSettlement::class);
        \Illuminate\Support\Facades\Gate::policy(\App\Domain\Finance\Models\CourierSettlement::class, \App\Policies\CourierSettlementPolicy::class);
        \Illuminate\Support\Facades\Gate::policy(\App\Domain\Finance\Models\CourierSettlementItem::class, \App\Policies\CourierSettlementPolicy::class);
    }
}
