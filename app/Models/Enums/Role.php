<?php

declare(strict_types=1);

namespace App\Models\Enums;

use App\Models\Enums\Permission as P;

/**
 * The 7 launch roles (DATABASE-DESIGN §3.10, PRD P-01) and their DEFAULT permissions.
 *
 * Since the owner decision of 2026-11-14 roles are editable in the admin (Settings → Staff &
 * roles), so at runtime the database (`role_has_permissions`) is authoritative and
 * {@see self::permissions()} is what a role starts with: the seeder applies it to a role or a
 * permission it creates, never over the owner's edits. The 403 role-matrix tests run on a
 * freshly seeded database, so they still exercise exactly these defaults.
 *
 * super_admin is seeded with every permission AND bypasses all gates via Gate::before
 * (App\Providers\AuthServiceProvider); it is the only role that bypasses.
 */
enum Role: string
{
    case SuperAdmin = 'super_admin';
    case Manager = 'manager';
    case OrderOperator = 'order_operator';
    case InventoryStaff = 'inventory_staff';
    case Accountant = 'accountant';
    case ContentEditor = 'content_editor';
    case Viewer = 'viewer';

    /**
     * @return list<P>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::SuperAdmin => P::cases(),

            // Runs the business day to day; cannot manage staff or roles. Manages Integrations
            // (messaging + courier credentials) since the owner's decision of 2026-11-13.
            self::Manager => array_values(array_filter(
                P::cases(),
                static fn (P $p): bool => ! in_array($p, [P::StaffManage, P::RolesManage], true),
            )),

            // Confirms orders, calls customers (needs full phone), books couriers.
            self::OrderOperator => [
                P::DashboardView,
                P::OrdersView, P::OrdersCreate, P::OrdersUpdate, P::OrdersConfirm, P::OrdersCancel,
                P::ReturnsView, P::ReturnsManage,
                P::RefundsView, P::RefundsCreate,
                P::ShipmentsView, P::ShipmentsBook, P::ShipmentsCancel,
                P::RiskView, P::RiskVerify,
                P::CustomersView, P::CustomersCreate, P::CustomersUpdate, P::CustomersViewPii,
                // Handles the customer on the phone: sees points and makes goodwill adjustments.
                P::LoyaltyView, P::LoyaltyAdjust,
                P::InboxView, P::InboxReply,
                P::CatalogView,
                P::InventoryView,
                // The counter: the closest of the 7 fixed roles to a cashier (P10 POS).
                P::PosUse,
            ],

            // Receives stock, counts, adjusts. Enters landed cost on receipt, so sees cost.
            self::InventoryStaff => [
                P::DashboardView,
                P::OrdersView,
                P::ReturnsView,
                P::CatalogView, P::CatalogViewCost,
                P::InventoryView, P::InventoryAdjust, P::InventoryTransfer,
                P::PurchasingView, P::PurchasingCreate, P::PurchasingReceive, P::PurchasingManageSuppliers,
            ],

            // Monthly close: P&L, expenses, COD receivables, supplier payables, exports.
            self::Accountant => [
                P::DashboardView,
                P::OrdersView, P::OrdersExport,
                P::ReturnsView,
                P::RefundsView, P::RefundsApprove,
                P::ShipmentsView,
                P::CustomersView,
                // Points outstanding are a liability once redemption ships.
                P::LoyaltyView,
                P::CatalogView, P::CatalogViewCost,
                P::InventoryView,
                P::PurchasingView,
                P::FinanceView, P::FinanceManageExpenses, P::FinanceReconcileCod,
                P::FinanceRecordSupplierPayments, P::FinanceExport, P::FinanceManageCapital,
                P::ReportsView, P::ReportsExport,
                P::AuditView,
            ],

            // Banners, blog, pages, product copy and SEO — never price, cost or PII.
            self::ContentEditor => [
                P::DashboardView,
                P::CatalogView, P::CatalogUpdate, P::ReviewsModerate,
                P::ContentView, P::ContentManage, P::MediaManage,
                P::SeoView, P::SeoManage,
                P::MarketingView,
            ],

            // Read-only over operational screens; no PII, cost, finance, settings or audit.
            self::Viewer => [
                P::DashboardView,
                P::OrdersView,
                P::ReturnsView,
                P::ShipmentsView,
                P::RiskView,
                P::CustomersView,
                P::LoyaltyView,
                P::CatalogView,
                P::InventoryView,
                P::PurchasingView,
                P::MarketingView,
                P::ContentView,
                P::SeoView,
                P::ReportsView,
            ],
        };
    }

    /**
     * @return list<string>
     */
    public function permissionNames(): array
    {
        return array_map(static fn (P $p): string => $p->value, $this->permissions());
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::cases());
    }
}
