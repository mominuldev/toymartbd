<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Ai\Inbox\AutoReply\ScheduleAutoReply;
use App\Domain\Catalog\Contracts\AvailableStockQuery;
use App\Domain\Catalog\Events\BrandChanged;
use App\Domain\Catalog\Events\CategoryChanged;
use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Catalog\Media\Contracts\MediaUsageProvider;
use App\Domain\Catalog\Media\Services\MediaUsages;
use App\Domain\Catalog\Services\ProductImageMediaUsages;
use App\Domain\Content\Listeners\RevalidateBrandPages;
use App\Domain\Content\Listeners\RevalidateCategoryPages;
use App\Domain\Content\Listeners\RevalidateProductPages;
use App\Domain\Content\Listeners\RevalidateStockPages;
use App\Domain\Customer\Contracts\CustomerLifetimeValues;
use App\Domain\Customer\Contracts\CustomerOrderHistory;
use App\Domain\Customer\Listeners\RefreshAggregatesOnOrderChange;
use App\Domain\Customer\Listeners\RefreshLifetimeValueOnFinancials;
use App\Domain\Finance\Events\OrderFinancialsRefreshed;
use App\Domain\Finance\Queries\LedgerCustomerLifetimeValues;
use App\Domain\Fulfilment\Contracts\FreeShippingPromotion;
use App\Domain\Inbox\Events\CustomerMessageReceived;
use App\Domain\Inbox\Listeners\RecordBroadcastOptOutOnReply;
use App\Domain\Inbox\Listeners\WelcomeCustomer;
use App\Domain\Inventory\Events\StockLevelChanged;
use App\Domain\Inventory\Listeners\ForgetLowStockCount;
use App\Domain\Inventory\Services\StockAvailability;
use App\Domain\Ordering\Events\OrderPlaced;
use App\Domain\Ordering\Events\OrderStatusTransition;
use App\Domain\Ordering\Listeners\SyncPaymentStatusOnPaymentChange;
use App\Domain\Ordering\Queries\EloquentCustomerOrderHistory;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Events\PaymentStatusChanged;
use App\Domain\Payment\Gateways\CashOnDeliveryGateway;
use App\Domain\Payment\Services\PaymentGatewayRegistry;
use App\Support\ProductionSafety;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Catalog declares what it reads from Inventory; Inventory implements it (deptrac).
        $this->app->bind(AvailableStockQuery::class, StockAvailability::class);
        // One pending set per request/job, shared by the variant observer and the listeners (audit A-2).
        $this->app->scoped(\App\Domain\Catalog\Services\ListingStats::class);
        // P7: one flash-sale lookup per request, shared by every card and the product page.
        $this->app->scoped(\App\Domain\Marketing\Services\FlashSaleLookup::class);

        // DATABASE-DESIGN §5.1 step 1: free-shipping coupons and free-delivery promotions (P7) answer Fulfilment's seam.
        $this->app->bind(FreeShippingPromotion::class, \App\Domain\Marketing\Services\MarketingFreeShipping::class);

        // Customer declares what it reads from orders; Ordering implements it (deptrac).
        $this->app->bind(CustomerOrderHistory::class, EloquentCustomerOrderHistory::class);
        $this->app->bind(CustomerLifetimeValues::class, LedgerCustomerLifetimeValues::class);
        // Reviews ask Ordering whether a line is a delivered purchase (P4-CAT-12, deptrac).
        $this->app->bind(\App\Domain\Catalog\Reviews\Contracts\DeliveredPurchases::class, \App\Domain\Ordering\Queries\EloquentDeliveredPurchases::class);
        // The product import writes rows through the product FormRequests (P4-CAT-10).
        $this->app->bind(\App\Domain\Catalog\Import\Contracts\ProductRowWriter::class, \App\Http\Imports\FormRequestProductRowWriter::class);
        // first_order_only coupons read real order history (replaces NoCustomerOrderHistory).
        $this->app->bind(\App\Domain\Marketing\Contracts\CustomerOrderHistory::class, \App\Domain\Ordering\Queries\PhoneOrderHistory::class);
        // Birthday-reminder offers (P8 batch 3): Notification mints a personal coupon through this seam.
        $this->app->bind(\App\Domain\Marketing\Contracts\PersonalCouponIssuer::class, \App\Domain\Marketing\Actions\IssuePersonalCoupon::class);
        // The Inbox restarts a closed WhatsApp conversation with an approved template it reads through this seam (P10).
        $this->app->bind(\App\Domain\Notification\Contracts\WhatsAppTemplateLibrary::class, \App\Domain\Notification\Queries\ApprovedWhatsAppTemplates::class);
        // Retargeting audiences use Reporting's segment SQL (one definition with the Customers list).
        $this->app->bind(\App\Domain\Notification\Contracts\CustomerSegmentScope::class, \App\Domain\Reporting\Queries\Customers\CustomerSegmentScopeQuery::class);
        // The nightly stock reconciliation checks reserved against open orders (§7 invariant 5).
        $this->app->bind(\App\Domain\Inventory\Contracts\OpenOrderReservations::class, \App\Domain\Ordering\Queries\EloquentOpenOrderReservations::class);
        // A replenishment order quantity subtracts units already on open POs (owner decision 2026-11-29).
        $this->app->bind(\App\Domain\Inventory\Contracts\IncomingPurchases::class, \App\Domain\Purchasing\Services\IncomingStock::class);
        // Saved replies fill their shop blanks (store name, hotline, rate card) through this seam (F1).
        $this->app->bind(\App\Domain\Inbox\Contracts\ReplyShopFacts::class, \App\Http\Inbox\SettingsReplyShopFacts::class);
        // Facebook Page comments (F6): the Messenger channel's Page token when its driver is `messenger`, else the log driver (rule 5).
        $this->app->bind(\App\Domain\Inbox\Contracts\CommentsDriver::class, static fn ($app): \App\Domain\Inbox\Contracts\CommentsDriver => $app->make(\App\Domain\Inbox\Services\InboxChannelSettings::class)->driver(\App\Domain\Inbox\Enums\InboxChannel::Messenger) === 'messenger'
            ? new \App\Domain\Inbox\Drivers\MessengerCommentsDriver($app->make(\App\Domain\Inbox\Services\InboxChannelSettings::class))
            : new \App\Domain\Inbox\Drivers\LogCommentsDriver);
        // Instagram comments (2026-12-18): the same Page token, only when the Page is connected AND the Instagram
        // channel is on with its account id saved; else the log driver. Picked per post by CommentsDrivers.
        $this->app->bind(\App\Domain\Inbox\Services\CommentsDrivers::INSTAGRAM, static function ($app): \App\Domain\Inbox\Contracts\CommentsDriver {
            $settings = $app->make(\App\Domain\Inbox\Services\InboxChannelSettings::class);

            return $settings->driver(\App\Domain\Inbox\Enums\InboxChannel::Messenger) === 'messenger'
                && $settings->driver(\App\Domain\Inbox\Enums\InboxChannel::Instagram) === 'instagram'
                && $settings->isSet(\App\Domain\Inbox\Enums\InboxChannel::Instagram, 'account_id')
                ? new \App\Domain\Inbox\Drivers\InstagramCommentsDriver($settings)
                : new \App\Domain\Inbox\Drivers\LogCommentsDriver;
        });

        // Media usage resolver (docs/api/media-library.md): every place a media row can be
        // referenced is a tagged provider. Blog covers, pages and banners add a line here.
        $this->app->tag([ProductImageMediaUsages::class], MediaUsageProvider::TAG);
        $this->app->tag([\App\Domain\Catalog\Services\ProductVideoMediaUsages::class], MediaUsageProvider::TAG);
        // The category image (Catalog › Categories, the home tile art) cannot be deleted while chosen.
        $this->app->tag([\App\Domain\Catalog\Services\CategoryImageMediaUsages::class], MediaUsageProvider::TAG);
        // P9: the invoice logo chosen in Settings → Invoice details cannot be deleted while chosen.
        $this->app->tag([\App\Domain\Invoicing\Services\InvoiceLogoMediaUsages::class], MediaUsageProvider::TAG);
        // P10: the dark logo, store icon and share image chosen in Settings → Site & branding.
        $this->app->tag([\App\Domain\Invoicing\Services\BrandingMediaUsages::class], MediaUsageProvider::TAG);
        // P10 F1b: a photo in a saved reply cannot be deleted while a reply sends it.
        $this->app->tag([\App\Domain\Inbox\Services\SavedReplyMediaUsages::class], MediaUsageProvider::TAG);
        $this->app->bind(MediaUsages::class, static fn ($app): MediaUsages => new MediaUsages($app->tagged(MediaUsageProvider::TAG)));

        // Payment drivers (rule 5): a new gateway is a driver class plus one line here.
        $this->app->singleton(PaymentGatewayRegistry::class, static function ($app): PaymentGatewayRegistry {
            $registry = new PaymentGatewayRegistry($app);
            $registry->register(PaymentMethod::Cod, CashOnDeliveryGateway::class);
            // Offered only while its payment_gateways row is active, configured and (in
            // production) verified — OnlineGateways (P4-PAY-02).
            $registry->register(PaymentMethod::Sslcommerz, \App\Domain\Payment\Gateways\Sslcommerz\SslcommerzGateway::class);
            $registry->register(PaymentMethod::Paystation, \App\Domain\Payment\Gateways\Paystation\PaystationGateway::class);
            // bKash Tokenized Checkout (P10): no merchant account yet — the row stays unverified.
            $registry->register(PaymentMethod::Bkash, \App\Domain\Payment\Gateways\Bkash\BkashGateway::class);

            return $registry;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // APP_DEBUG can never be on in production (P9 security review).
        ProductionSafety::enforce($this->app->isProduction(), $this->app->make('config'), $this->app->make('log'));

        // Domain event → listener wiring. Listeners outside app/Listeners are not
        // auto-discovered, so each is registered here.
        // The welcome (F3) first: with an inline queue it is then written before the answer.
        Event::listen(CustomerMessageReceived::class, WelcomeCustomer::class);
        // A STOP reply opts the chat out of broadcasts (F9).
        Event::listen(CustomerMessageReceived::class, RecordBroadcastOptOutOnReply::class);
        Event::listen(CustomerMessageReceived::class, ScheduleAutoReply::class);
        Event::listen(BrandChanged::class, RevalidateBrandPages::class);
        Event::listen(CategoryChanged::class, RevalidateCategoryPages::class);
        // Listing projection (audit A-2): refreshed after every variant or stock write; a row that
        // changes fires ProductListingChanged, the only stock-driven purge of `products` (A-3).
        \App\Domain\Catalog\Models\ProductVariant::observe(\App\Domain\Catalog\Observers\ListingStatsObserver::class);
        Event::listen(StockLevelChanged::class, [\App\Domain\Catalog\Listeners\RefreshListingStatsOnChange::class, 'onStock']);
        // A purchase receipt's new average cost → the variant's cost_price, inside the receipt's transaction (C-9).
        Event::listen(\App\Domain\Inventory\Events\ReplacementCostsChanged::class, \App\Domain\Catalog\Listeners\UpdateVariantCostPrice::class);
        Event::listen(ProductChanged::class, [\App\Domain\Catalog\Listeners\RefreshListingStatsOnChange::class, 'onProduct']);
        Event::listen(\App\Domain\Catalog\Events\ProductListingChanged::class, \App\Domain\Content\Listeners\RevalidateListings::class);
        Event::listen(ProductChanged::class, RevalidateProductPages::class);
        Event::listen(\App\Domain\Catalog\Events\ProductPageChanged::class, [RevalidateProductPages::class, 'onPage']);
        Event::listen(StockLevelChanged::class, RevalidateStockPages::class);
        Event::listen(StockLevelChanged::class, ForgetLowStockCount::class);

        // Orders → customer aggregate projection (P4-ORD-10); every status transition
        // event implements OrderStatusTransition. Payments → order payment_status.
        Event::listen(OrderPlaced::class, RefreshAggregatesOnOrderChange::class);
        Event::listen(OrderStatusTransition::class, RefreshAggregatesOnOrderChange::class);
        Event::listen(OrderFinancialsRefreshed::class, RefreshLifetimeValueOnFinancials::class);
        Event::listen(PaymentStatusChanged::class, SyncPaymentStatusOnPaymentChange::class);
        // P7 marketing: a cancelled order gives back its coupon/promotion usage (flash units too);
        // promotion saves and start/end boundaries revalidate the storefront; a reminded cart
        // that becomes an order is recovered.
        Event::listen(\App\Domain\Ordering\Events\OrderCancelled::class, \App\Domain\Marketing\Listeners\ReverseUsageOnOrderCancelled::class);
        // P8 batch 2: an invoiced order cancelled, or a refund paid on one, gets a credit note.
        Event::listen(\App\Domain\Ordering\Events\OrderCancelled::class, \App\Domain\Invoicing\Listeners\IssueCreditNoteOnOrderCancelled::class);
        Event::listen(\App\Domain\Ordering\Events\RefundPaid::class, \App\Domain\Invoicing\Listeners\IssueCreditNoteOnRefundPaid::class);
        // P8 batch 3: an edit after issue gets a credit note / supplementary invoice; a courier return (RTO) a credit note.
        Event::listen(\App\Domain\Ordering\Events\OrderEdited::class, \App\Domain\Invoicing\Listeners\IssueDocumentsOnOrderEdited::class);
        Event::listen(\App\Domain\Ordering\Events\OrderReturned::class, \App\Domain\Invoicing\Listeners\IssueCreditNoteOnOrderReturned::class);
        Event::listen(\App\Domain\Catalog\Events\ProductDeleting::class, \App\Domain\Cart\Listeners\DropDeletedProductLines::class);
        Event::listen(\App\Domain\Catalog\Events\ProductDeleting::class, \App\Domain\Marketing\Listeners\DropDeletedProductFromFlashSales::class);
        Event::listen(\App\Domain\Marketing\Events\PromotionChanged::class, \App\Domain\Content\Listeners\RevalidatePromotionPages::class);
        Event::listen(\App\Domain\Catalog\Events\ProductCopurchasesRebuilt::class, \App\Domain\Content\Listeners\RevalidateCopurchasePages::class);
        Event::listen(OrderPlaced::class, \App\Domain\Notification\Listeners\MarkCartRecoveredOnOrderPlaced::class);
        // Retargeting (B · 52): an order within the attribution window credits the campaign message.
        Event::listen(OrderPlaced::class, \App\Domain\Notification\Listeners\MarkRetargetingRecoveredOnOrderPlaced::class);
        // P10 recommendations (rule 25d): each order line placed from a recommendation is a `purchased` funnel event.
        Event::listen(OrderPlaced::class, \App\Domain\Catalog\Listeners\RecordRecommendationPurchasesOnOrderPlaced::class);
        // A payment flagged for review (rule 19) holds its order for a human (P4-PAY-03).
        Event::listen(\App\Domain\Payment\Events\PaymentFlaggedForReview::class, \App\Domain\Ordering\Listeners\HoldOrderOnPaymentReview::class);
        // Audit C-1: money taken on an order never delivered (cancelled, returned to origin, or
        // paid after close) gets a `requested` refund for staff to approve and pay.
        Event::listen([
            \App\Domain\Ordering\Events\OrderCancelled::class,
            \App\Domain\Ordering\Events\OrderReturned::class,
            \App\Domain\Payment\Events\PaymentFlaggedForReview::class,
        ], \App\Domain\Ordering\Listeners\OpenRefundForUndeliveredOrder::class);

        // Private broadcast channels (Reverb). Their auth route is POST /api/v1/admin/broadcasting/auth,
        // inside the admin session group — never Laravel's default web /broadcasting/auth.
        require base_path('routes/channels.php');
    }
}
