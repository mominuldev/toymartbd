<?php

declare(strict_types=1);

namespace App\Models\Enums;

/**
 * Every admin permission, named `resource.action`.
 *
 * Derived from the admin information architecture (docs/_design/06-admin-feature-checklist.md),
 * PRD §2 users and §3.8, and SYSTEM-ARCHITECTURE security table. Which role holds which
 * permission is defined once, in {@see Role::permissions()}.
 */
enum Permission: string
{
    case DashboardView = 'dashboard.view';

    // Orders
    case OrdersView = 'orders.view';
    case OrdersCreate = 'orders.create';
    case OrdersUpdate = 'orders.update';
    case OrdersConfirm = 'orders.confirm';
    case OrdersCancel = 'orders.cancel';
    case OrdersExport = 'orders.export';

    // Returns & refunds
    case ReturnsView = 'returns.view';
    case ReturnsManage = 'returns.manage';
    case RefundsView = 'refunds.view';
    case RefundsCreate = 'refunds.create';
    case RefundsApprove = 'refunds.approve';

    // Shipments & courier
    case ShipmentsView = 'shipments.view';
    case ShipmentsBook = 'shipments.book';
    case ShipmentsCancel = 'shipments.cancel';
    case ShipmentsManageLocations = 'shipments.manage_locations';
    case ShipmentsManageRates = 'shipments.manage_rates';

    // Fraud & risk
    case RiskView = 'risk.view';
    case RiskVerify = 'risk.verify';
    case RiskManageLists = 'risk.manage_lists';
    case RiskManageRules = 'risk.manage_rules';

    // Customers
    case CustomersView = 'customers.view';
    case CustomersCreate = 'customers.create';
    case CustomersUpdate = 'customers.update';
    /** Full phone and address. Without it, list and detail views show masked values. */
    case CustomersViewPii = 'customers.view_pii';
    case CustomersExport = 'customers.export';

    // Loyalty (Figma B · 49–51; owner decision 2026-11-28: earn only)
    /** Loyalty overview, members, the points ledger and a customer's balance. Saving the program needs settings.update. */
    case LoyaltyView = 'loyalty.view';
    /** Add or deduct a customer's points with a reason (audited). Above the program's limit, only the owner. */
    case LoyaltyAdjust = 'loyalty.adjust';

    // Inbox
    case InboxView = 'inbox.view';
    case InboxReply = 'inbox.reply';
    /**
     * Write the team's shared saved replies (docs/_design/10-inbox-free-replies.md, F1): what
     * every staff member may send with `/`. A private reply needs only inbox.reply. Default:
     * owner and manager.
     */
    case InboxManageSavedReplies = 'inbox.manage_saved_replies';

    // Catalog
    case CatalogView = 'catalog.view';
    case CatalogCreate = 'catalog.create';
    case CatalogUpdate = 'catalog.update';
    case CatalogArchive = 'catalog.archive';
    case CatalogImport = 'catalog.import';
    /** Selling price changes are audited (audit_sensitive) and separated from content edits. */
    case CatalogUpdatePrice = 'catalog.update_price';
    case CatalogViewCost = 'catalog.view_cost';
    /** Approve, reject and reply to product reviews (P4-CAT-12). Reading them needs only catalog.view. */
    case ReviewsModerate = 'reviews.moderate';

    // Inventory
    case InventoryView = 'inventory.view';
    case InventoryAdjust = 'inventory.adjust';
    case InventoryTransfer = 'inventory.transfer';
    /** Approve or reject a stock adjustment above the approval threshold (P5-INV; config/inventory.php). */
    case InventoryApproveAdjustments = 'inventory.approve_adjustments';

    // Purchasing
    case PurchasingView = 'purchasing.view';
    case PurchasingCreate = 'purchasing.create';
    case PurchasingReceive = 'purchasing.receive';
    case PurchasingManageSuppliers = 'purchasing.manage_suppliers';

    // Finance
    case FinanceView = 'finance.view';
    case FinanceManageExpenses = 'finance.manage_expenses';
    case FinanceReconcileCod = 'finance.reconcile_cod';
    case FinanceRecordSupplierPayments = 'finance.record_supplier_payments';
    case FinanceExport = 'finance.export';
    /**
     * Record owner capital put in and drawings taken out, reverse an entry, manage the capital
     * holders (P10). Reading the capital page needs only finance.view.
     */
    case FinanceManageCapital = 'finance.manage_capital';

    // Marketing
    case MarketingView = 'marketing.view';
    case MarketingManage = 'marketing.manage';
    case MarketingSendCampaigns = 'marketing.send_campaigns';

    // Online store / CMS
    case ContentView = 'content.view';
    case ContentManage = 'content.manage';
    case MediaManage = 'media.manage';
    /** Delete library files and bulk-download originals: owner and admin roles only (docs/api/media-library.md, decision 7). */
    case MediaDelete = 'media.delete';

    // SEO
    case SeoView = 'seo.view';
    case SeoManage = 'seo.manage';

    // Analytics & reports
    case ReportsView = 'reports.view';
    case ReportsExport = 'reports.export';

    // Settings & integrations
    case SettingsView = 'settings.view';
    case SettingsUpdate = 'settings.update';
    /** Courier, gateway, tracking and messaging credentials (rule 20; audited). */
    case SettingsManageIntegrations = 'settings.manage_integrations';

    // Staff, roles & audit
    case StaffView = 'staff.view';
    case StaffManage = 'staff.manage';
    case RolesManage = 'roles.manage';
    case AuditView = 'audit.view';

    // POS register (Figma B · 33)
    /** Open a drawer at a branch, sell, hold and resume carts, print receipts, close your own drawer. */
    case PosUse = 'pos.use';
    /** Close or look into another cashier's drawer (the over / short count). */
    case PosManage = 'pos.manage';
    /**
     * Put part or all of a counter sale on the customer's due / baki (owner decision
     * 2026-11-15). Default: owner and manager. Not {@see revealsMoney()}: it shows a customer's
     * open due and limit — what the register already shows any `pos.use` cashier about the
     * drawer — never a margin, cost, the P&L or the ledger.
     */
    case PosSellOnDue = 'pos.sell_on_due';

    /**
     * Only an owner may hold these. Granting them to another role would let it hand itself
     * more rights, so the role editor refuses them and the seeder strips them (owner
     * decision 2026-11-14: roles are editable in the admin, except these two).
     */
    public function isOwnerOnly(): bool
    {
        return $this === self::StaffManage || $this === self::RolesManage;
    }

    /**
     * "Can see money" (owner decision 2026-11-14): anyone holding one of these must sign in
     * with two-factor. Margins, cost prices, the P&L, cash and refund approval.
     */
    public function revealsMoney(): bool
    {
        return match ($this) {
            self::CatalogViewCost, self::RefundsApprove,
            self::FinanceView, self::FinanceManageExpenses, self::FinanceReconcileCod,
            self::FinanceRecordSupplierPayments, self::FinanceExport, self::FinanceManageCapital,
            self::ReportsView, self::ReportsExport => true,
            default => false,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $permission): string => $permission->value, self::cases());
    }
}
