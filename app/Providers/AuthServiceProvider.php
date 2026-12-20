<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Catalog\Media\Models\Media;
use App\Domain\Catalog\Media\Models\MediaFolder;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAttribute;
use App\Domain\Catalog\Models\ProductAttributeValue;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductRelation;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Customer\Models\Address;
use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Models\CustomerOtp;
use App\Domain\Customer\Models\WishlistItem;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockAdjustmentItem;
use App\Domain\Inventory\Models\StockLevel;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Marketing\Models\CouponUsage;
use App\Domain\Marketing\Models\Promotion;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Models\OrderEvent;
use App\Domain\Ordering\Models\OrderFinancial;
use App\Domain\Ordering\Models\OrderItem;
use App\Domain\Ordering\Models\OrderNote;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\Refund;
use App\Domain\Payment\Models\RefundItem;
use App\Domain\Seo\Models\Redirect;
use App\Domain\Seo\Models\SeoMeta;
use App\Domain\Seo\Models\SlugHistory;
use App\Domain\Staff\Services\TwoFactor;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use App\Policies\Attributes\NeverAllowed;
use App\Policies\BrandPolicy;
use App\Policies\CartPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\CouponPolicy;
use App\Policies\CustomerOtpPolicy;
use App\Policies\CustomerPolicy;
use App\Policies\MediaFolderPolicy;
use App\Policies\MediaPolicy;
use App\Policies\OrderFinancialPolicy;
use App\Policies\OrderPartPolicy;
use App\Policies\OrderPolicy;
use App\Policies\PaymentPolicy;
use App\Policies\ProductAttributePolicy;
use App\Policies\ProductAttributeValuePolicy;
use App\Policies\ProductPartPolicy;
use App\Policies\ProductPolicy;
use App\Policies\PromotionPolicy;
use App\Policies\RedirectPolicy;
use App\Policies\RefundPolicy;
use App\Policies\SeoPolicy;
use App\Policies\StockPolicy;
use App\Policies\UserPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Horizon\Horizon;

class AuthServiceProvider extends ServiceProvider
{
    /** The Horizon dashboard gate (audit S-13). */
    public const string VIEW_HORIZON = 'viewHorizon';

    /**
     * Every model has a Policy (CLAUDE.md rule 21). Registered explicitly rather
     * than left to auto-discovery, so a missing one is visible in review.
     *
     * @var array<class-string, class-string>
     */
    private const array POLICIES = [
        User::class => UserPolicy::class,
        Brand::class => BrandPolicy::class,
        Category::class => CategoryPolicy::class,
        ProductAttribute::class => ProductAttributePolicy::class,
        ProductAttributeValue::class => ProductAttributeValuePolicy::class,
        Product::class => ProductPolicy::class,
        ProductVariant::class => ProductPartPolicy::class,
        ProductImage::class => ProductPartPolicy::class,
        ProductRelation::class => ProductPartPolicy::class,
        Media::class => MediaPolicy::class,
        MediaFolder::class => MediaFolderPolicy::class,
        StockLevel::class => StockPolicy::class,
        StockMovement::class => StockPolicy::class,
        StockLocation::class => StockPolicy::class,
        Customer::class => CustomerPolicy::class,
        Address::class => CustomerPolicy::class,
        \App\Domain\Customer\Models\CustomerNote::class => CustomerPolicy::class,
        // A customer's children (P8 batch 3): manageChildren = customers.update + customers.view_pii.
        \App\Domain\Customer\Models\CustomerChild::class => CustomerPolicy::class,
        // Customer analytics (P8) has no model; the query class is the policy subject.
        \App\Domain\Reporting\Queries\Customers\CustomerAnalytics::class => \App\Policies\CustomerAnalyticsPolicy::class,
        // Storefront customers reach their own wishlist through the `customer` guard, scoped by query.
        WishlistItem::class => CustomerPolicy::class,
        // Guest wishlists are reached by their opaque token through the storefront server, never by staff.
        \App\Domain\Customer\Models\GuestWishlist::class => CustomerPolicy::class,
        \App\Domain\Customer\Models\GuestWishlistItem::class => CustomerPolicy::class,
        CustomerOtp::class => CustomerOtpPolicy::class,
        Order::class => OrderPolicy::class,
        OrderItem::class => OrderPartPolicy::class,
        OrderEvent::class => OrderPartPolicy::class,
        OrderNote::class => OrderPartPolicy::class,
        OrderFinancial::class => OrderFinancialPolicy::class,
        Payment::class => PaymentPolicy::class,
        \App\Domain\Fulfilment\Models\CourierProvider::class => \App\Policies\CourierProviderPolicy::class,
        \App\Domain\Payment\Models\PaymentProvider::class => \App\Policies\PaymentProviderPolicy::class,
        \App\Domain\Fulfilment\Models\CourierLocation::class => \App\Policies\CourierLocationPolicy::class,
        Refund::class => RefundPolicy::class,
        RefundItem::class => RefundPolicy::class,
        Cart::class => CartPolicy::class,
        CartItem::class => CartPolicy::class,
        Coupon::class => CouponPolicy::class,
        CouponUsage::class => CouponPolicy::class,
        Promotion::class => PromotionPolicy::class,
        \App\Domain\Marketing\Models\FlashSaleItem::class => PromotionPolicy::class,
        \App\Domain\Marketing\Models\PromotionUsage::class => PromotionPolicy::class,
        \App\Domain\Notification\Models\CartRecovery::class => \App\Policies\CartRecoveryPolicy::class,
        \App\Domain\Notification\Models\ShortLink::class => \App\Policies\NotificationLogPolicy::class,
        \App\Domain\Notification\Models\RetargetingCampaign::class => \App\Policies\RetargetingCampaignPolicy::class,
        \App\Domain\Notification\Models\RetargetingSend::class => \App\Policies\RetargetingCampaignPolicy::class,
        StockAdjustment::class => StockPolicy::class,
        StockAdjustmentItem::class => StockPolicy::class,
        SeoMeta::class => SeoPolicy::class,
        SlugHistory::class => SeoPolicy::class,
        Redirect::class => RedirectPolicy::class,
        \App\Domain\Catalog\Import\Models\ProductImport::class => \App\Policies\ProductImportPolicy::class,
        \App\Domain\Catalog\Import\Models\ProductImportError::class => \App\Policies\ProductImportPolicy::class,
        \App\Domain\Catalog\Reviews\Models\Review::class => \App\Policies\ReviewPolicy::class,
        // Finance reports have no model; FinanceReport is the policy subject (P5 reports).
        \App\Domain\Finance\Reports\FinanceReport::class => \App\Policies\FinanceReportPolicy::class,
        // Admin dashboard (P8) has no model; the report class is the policy subject.
        \App\Domain\Reporting\Queries\Dashboard\DashboardReport::class => \App\Policies\DashboardPolicy::class,
        // Courier performance report (P6) has no model; the report class is the policy subject.
        \App\Domain\Fulfilment\Reports\CourierPerformanceReport::class => \App\Policies\CourierPerformanceReportPolicy::class,
        // P8 sales analytics (no model; the query is the policy subject) and report schedules.
        \App\Domain\Reporting\Queries\Sales\SalesAnalytics::class => \App\Policies\SalesAnalyticsPolicy::class,
        \App\Domain\Reporting\Models\ReportSchedule::class => \App\Policies\ReportSchedulePolicy::class,
        // Finance ledger, expenses, COD receipts, daily rollup (P5 finance).
        \App\Domain\Finance\Models\FinancialTransaction::class => \App\Policies\FinancialTransactionPolicy::class,
        \App\Domain\Finance\Models\Expense::class => \App\Policies\ExpensePolicy::class,
        \App\Domain\Finance\Models\ExpenseCategory::class => \App\Policies\ExpenseCategoryPolicy::class,
        \App\Domain\Finance\Models\ManualCodReceipt::class => \App\Policies\ManualCodReceiptPolicy::class,
        \App\Domain\Finance\Models\CapitalEntry::class => \App\Policies\CapitalEntryPolicy::class,
        \App\Domain\Finance\Models\CapitalHolder::class => \App\Policies\CapitalHolderPolicy::class,
        \App\Domain\Finance\Models\DailyFinancialSummary::class => \App\Policies\DailyFinancialSummaryPolicy::class,
        // Server-side tracking diagnostics (P7, K-03): read-only, settings.view.
        \App\Domain\Tracking\Models\TrackingEvent::class => \App\Policies\TrackingEventPolicy::class,
        \App\Domain\Tracking\Models\OrderTrackingContext::class => \App\Policies\TrackingEventPolicy::class,
        // Invoices (P8, N-13): customer → orders.view (+ view_pii to print); supplier → purchasing.view + catalog.view_cost.
        \App\Domain\Invoicing\Models\Invoice::class => \App\Policies\InvoicePolicy::class,
        // Credit notes (P8 batch 2): customer invoices only — orders.view (+ view_pii to print).
        \App\Domain\Invoicing\Models\CreditNote::class => \App\Policies\CreditNotePolicy::class,
        // Unified inbox (P10, B · 22): inbox.view reads, inbox.reply writes.
        \App\Domain\Inbox\Models\Conversation::class => \App\Policies\ConversationPolicy::class,
        \App\Domain\Inbox\Models\ConversationMessage::class => \App\Policies\ConversationPolicy::class,
        \App\Domain\Inbox\Models\InboxInboundMedia::class => \App\Policies\ConversationPolicy::class,
        \App\Domain\Inbox\Models\InboxWebhookReceipt::class => \App\Policies\ConversationPolicy::class,
        \App\Domain\Inbox\Models\KnowledgeEntry::class => \App\Policies\KnowledgeEntryPolicy::class,
        \App\Domain\Inbox\Models\SavedReply::class => \App\Policies\SavedReplyPolicy::class,
        \App\Domain\Inbox\Models\SavedReplyMessage::class => \App\Policies\SavedReplyPolicy::class,
        // F4 learning loop: inbox.view reads, inbox.manage_saved_replies acts.
        \App\Domain\Inbox\Models\UnansweredQuestion::class => \App\Policies\UnansweredQuestionPolicy::class,
        // A live-chat visitor is read as part of their conversation (inbox.view); only the storefront writes it.
        \App\Domain\Inbox\Models\LiveChatSession::class => \App\Policies\ConversationPolicy::class,
        // A follow-up plan (F8) is read as part of the inbox (inbox.view); only the runner writes it.
        \App\Domain\Inbox\Models\InboxFollowUp::class => \App\Policies\ConversationPolicy::class,
        // Broadcasts (F9): inbox.view reads; marketing.send_campaigns AND inbox.reply write and send. A recipient row is read with its broadcast.
        \App\Domain\Inbox\Models\InboxBroadcast::class => \App\Policies\InboxBroadcastPolicy::class,
        \App\Domain\Inbox\Models\InboxBroadcastRecipient::class => \App\Policies\InboxBroadcastPolicy::class,
        // Facebook comments (F6): inbox.view reads, inbox.reply acts, inbox.manage_saved_replies writes the rules.
        \App\Domain\Inbox\Models\InboxComment::class => \App\Policies\InboxCommentPolicy::class,
        \App\Domain\Inbox\Models\InboxPost::class => \App\Policies\InboxCommentPolicy::class,
        // Unfinished orders (B · 02b): orders.view reads the list and call log, orders.update logs a call.
        \App\Domain\Ordering\Models\CartFollowUp::class => \App\Policies\CartFollowUpPolicy::class,
    ];

    /**
     * super_admin — and only super_admin — passes every gate and policy check
     * (SYSTEM-ARCHITECTURE security table), except a policy method marked
     * #[NeverAllowed]: an invariant ("versions are immutable"), which holds for it too (audit S-6). Returning null for everyone else defers
     * to spatie/laravel-permission and the model policies.
     * Deactivated staff never get this far: EnsureActiveStaffSession refuses them
     * on every admin route.
     */
    public function boot(): void
    {
        foreach (self::POLICIES as $model => $policy) {
            Gate::policy($model, $policy);
        }

        // A policy method marked #[NeverAllowed] encodes an invariant, not a permission: the
        // owner gets its `false` too (audit S-6).
        Gate::before(static function (mixed $user, string $ability, array $arguments = []): ?bool {
            if (! $user instanceof User || ! $user->hasRole(Role::SuperAdmin)) {
                return null;
            }

            return NeverAllowed::covers($ability, array_values($arguments)) ? null : true;
        });

        // The Horizon dashboard (audit S-13): an active staff member with settings.view who has met
        // the two-factor requirement — the same bar as the admin's own screens. Without this,
        // Horizon's default lets only APP_ENV=local in, so production could never open it.
        Gate::define(self::VIEW_HORIZON, static function (User $user): bool {
            return $user->checkPermissionTo(Permission::SettingsView->value);
        });
        Horizon::auth(static function (Request $request): bool {
            if (app()->environment('local')) {
                return true;
            }
            $user = $request->user();

            return $user instanceof User
                && $user->is_active
                && ($user->hasTwoFactor() || ! app(TwoFactor::class)->requiredFor($user))
                && Gate::forUser($user)->allows(self::VIEW_HORIZON);
        });
    }
}
