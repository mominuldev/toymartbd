import { Navigate, useLocation, type RouteObject } from 'react-router';
import { Shell } from './Shell';
import { Dashboard } from './Dashboard';
import { NotFound } from './NotFound';
import { ComingSoon } from './ComingSoon';
import { RouteError } from './RouteError';
import { RequireAuth } from '@/features/auth/RequireAuth';
import { LoginPage } from '@/features/auth/LoginPage';
import { sectionPaths } from '@/components/shell/nav';
import { lazyPage } from './lazyPage';

// Route-level code splitting (AUDIT F-2): every screen below is its own chunk (see lazyPage.ts).

const BlogPostEditorPage = lazyPage(() => import('@/features/content/blog'), 'BlogPostEditorPage');
const BlogPostsPage = lazyPage(() => import('@/features/content/blog'), 'BlogPostsPage');
const BlogTermsPage = lazyPage(() => import('@/features/content/blog'), 'BlogTermsPage');
const TwoFactorPage = lazyPage(() => import('@/features/auth/TwoFactorPage'), 'TwoFactorPage');
const AccountPage = lazyPage(() => import('@/features/auth/AccountPage'), 'AccountPage');
const CatalogLayout = lazyPage(() => import('@/features/catalog/CatalogLayout'), 'CatalogLayout');
const BrandsPage = lazyPage(() => import('@/features/catalog/brands/BrandsPage'), 'BrandsPage');
const BrandFormPage = lazyPage(() => import('@/features/catalog/brands/BrandFormPage'), 'BrandFormPage');
const CategoriesPage = lazyPage(() => import('@/features/catalog/categories/CategoriesPage'), 'CategoriesPage');
const AttributesPage = lazyPage(() => import('@/features/catalog/attributes/AttributesPage'), 'AttributesPage');
const AttributeFormPage = lazyPage(() => import('@/features/catalog/attributes/AttributeFormPage'), 'AttributeFormPage');
const ProductsPage = lazyPage(() => import('@/features/catalog/products/ProductsPage'), 'ProductsPage');
const ProductFormPage = lazyPage(() => import('@/features/catalog/products/ProductFormPage'), 'ProductFormPage');
const ProductLabelsPage = lazyPage(() => import('@/features/catalog/products/ProductLabelsPage'), 'ProductLabelsPage');
const InventoryPage = lazyPage(() => import('@/features/inventory/InventoryPage'), 'InventoryPage');
const MovementsPage = lazyPage(() => import('@/features/inventory/MovementsPage'), 'MovementsPage');
const AdjustmentsPage = lazyPage(() => import('@/features/inventory/AdjustmentsPage'), 'AdjustmentsPage');
const AlertsPage = lazyPage(() => import('@/features/inventory/AlertsPage'), 'AlertsPage');
const OrdersPage = lazyPage(() => import('@/features/orders/OrdersPage'), 'OrdersPage');
const OrderDetailPage = lazyPage(() => import('@/features/orders/OrderDetailPage'), 'OrderDetailPage');
const OrderCreatePage = lazyPage(() => import('@/features/orders/OrderCreatePage'), 'OrderCreatePage');
const OrderEditPage = lazyPage(() => import('@/features/orders/OrderEditPage'), 'OrderEditPage');
const UnfinishedOrdersPage = lazyPage(() => import('@/features/orders/UnfinishedOrdersPage'), 'UnfinishedOrdersPage');
const MediaLibraryPage = lazyPage(() => import('@/features/media/MediaLibraryPage'), 'MediaLibraryPage');
const AutomationsPage = lazyPage(() => import('@/features/notifications/AutomationsPage'), 'AutomationsPage');
const NotificationLogPage = lazyPage(() => import('@/features/notifications/NotificationLogPage'), 'NotificationLogPage');
const MessageTemplatesPage = lazyPage(() => import('@/features/notifications/MessageTemplatesPage'), 'MessageTemplatesPage');
const NewTemplatePage = lazyPage(() => import('@/features/notifications/NewTemplatePage'), 'NewTemplatePage');
const TemplateEditorPage = lazyPage(() => import('@/features/notifications/TemplateEditorPage'), 'TemplateEditorPage');
const MessagingSettingsPage = lazyPage(() => import('@/features/settings/messaging/MessagingSettingsPage'), 'MessagingSettingsPage');
const MessengerChannelPage = lazyPage(() => import('@/features/settings/messaging/channels/MessengerChannelPage'), 'MessengerChannelPage');
const WhatsAppChannelPage = lazyPage(() => import('@/features/settings/messaging/channels/WhatsAppChannelPage'), 'WhatsAppChannelPage');
const LiveChatChannelPage = lazyPage(() => import('@/features/settings/messaging/channels/LiveChatChannelPage'), 'LiveChatChannelPage');
const InvoicesPage = lazyPage(() => import('@/features/invoices/InvoicesPage'), 'InvoicesPage');
const InvoicePrintTab = lazyPage(() => import('@/features/print/InvoicePrintTab'), 'InvoicePrintTab');
const ReceiptPrintTab = lazyPage(() => import('@/features/print/ReceiptPrintTab'), 'ReceiptPrintTab');
const LabelsPrintTab = lazyPage(() => import('@/features/print/LabelsPrintTab'), 'LabelsPrintTab');
const CourierLabelsPrintTab = lazyPage(() => import('@/features/print/CourierLabelsPrintTab'), 'CourierLabelsPrintTab');
const TrackingDiagnosticsPage = lazyPage(() => import('@/features/settings/tracking'), 'TrackingDiagnosticsPage');
const TrackingSettingsPage = lazyPage(() => import('@/features/settings/tracking'), 'TrackingSettingsPage');
const PeopleTab = lazyPage(() => import('@/features/staff'), 'PeopleTab');
const RolesTab = lazyPage(() => import('@/features/staff'), 'RolesTab');
const StaffPage = lazyPage(() => import('@/features/staff'), 'StaffPage');
const ActivityLogPage = lazyPage(() => import('@/features/audit/ActivityLogPage'), 'ActivityLogPage');
const IntegrationsHubPage = lazyPage(() => import('@/features/integrations/IntegrationsHubPage'), 'IntegrationsHubPage');
const PaymentGatewaysPage = lazyPage(() => import('@/features/settings/payments/PaymentGatewaysPage'), 'PaymentGatewaysPage');
const SettingsLayout = lazyPage(() => import('@/features/storeSettings/SettingsLayout'), 'SettingsLayout');
const BusinessSection = lazyPage(() => import('@/features/storeSettings/BusinessSection'), 'BusinessSection');
const SiteBrandingSection = lazyPage(() => import('@/features/storeSettings/SiteBrandingSection'), 'SiteBrandingSection');
const BranchesSection = lazyPage(() => import('@/features/storeSettings/BranchesSection'), 'BranchesSection');
const CheckoutSection = lazyPage(() => import('@/features/storeSettings/CheckoutSection'), 'CheckoutSection');
const PosSection = lazyPage(() => import('@/features/storeSettings/PosSection'), 'PosSection');
const DeliveryAreasSection = lazyPage(() => import('@/features/storeSettings/DeliveryAreasSection'), 'DeliveryAreasSection');
const PosPage = lazyPage(() => import('@/features/pos/PosPage'), 'PosPage');
const InboxPage = lazyPage(() => import('@/features/inbox/InboxPage'), 'InboxPage');
const SavedRepliesPage = lazyPage(() => import('@/features/inbox/savedReplies/SavedRepliesPage'), 'SavedRepliesPage');
const FollowUpsPage = lazyPage(() => import('@/features/inbox/followUps/FollowUpsPage'), 'FollowUpsPage');
const BroadcastsPage = lazyPage(() => import('@/features/inbox/broadcasts/BroadcastsPage'), 'BroadcastsPage');
const BroadcastComposerPage = lazyPage(() => import('@/features/inbox/broadcasts/BroadcastComposerPage'), 'BroadcastComposerPage');
const CommentsPage = lazyPage(() => import('@/features/inbox/comments/CommentsPage'), 'CommentsPage');
const InboxAnalyticsPage = lazyPage(() => import('@/features/inbox/analytics/InboxAnalyticsPage'), 'InboxAnalyticsPage');
const ShipmentsPage = lazyPage(() => import('@/features/shipments/ShipmentsPage'), 'ShipmentsPage');
const BookingQueuePage = lazyPage(() => import('@/features/shipments/BookingQueuePage'), 'BookingQueuePage');
const ReviewsPage = lazyPage(() => import('@/features/reviews/ReviewsPage'), 'ReviewsPage');
const PurchaseOrdersPage = lazyPage(() => import('@/features/purchasing/PurchaseOrdersPage'), 'PurchaseOrdersPage');
const PurchaseFormPage = lazyPage(() => import('@/features/purchasing/PurchaseFormPage'), 'PurchaseFormPage');
const PurchaseDetailPage = lazyPage(() => import('@/features/purchasing/PurchaseDetailPage'), 'PurchaseDetailPage');
const SuppliersPage = lazyPage(() => import('@/features/purchasing/SuppliersPage'), 'SuppliersPage');
const SupplierFormPage = lazyPage(() => import('@/features/purchasing/SupplierFormPage'), 'SupplierFormPage');
const SupplierDetailPage = lazyPage(() => import('@/features/purchasing/SupplierDetailPage'), 'SupplierDetailPage');
const ReturnsPage = lazyPage(() => import('@/features/returns/ReturnsPage'), 'ReturnsPage');
const ReturnDetailPage = lazyPage(() => import('@/features/returns/ReturnDetailPage'), 'ReturnDetailPage');
const ProfitLossPage = lazyPage(() => import('@/features/finance/reports/ProfitLossPage'), 'ProfitLossPage');
const DailyReportsPage = lazyPage(() => import('@/features/finance/reports/DailyReportsPage'), 'DailyReportsPage');
const ProfitabilityPage = lazyPage(() => import('@/features/finance/reports/ProfitabilityPage'), 'ProfitabilityPage');
const ExpensesPage = lazyPage(() => import('@/features/finance/ExpensesPage'), 'ExpensesPage');
const ExpenseCategoriesPage = lazyPage(() => import('@/features/finance/ExpenseCategoriesPage'), 'ExpenseCategoriesPage');
const LedgerPage = lazyPage(() => import('@/features/finance/LedgerPage'), 'LedgerPage');
const InventoryValuationPage = lazyPage(() => import('@/features/reports/InventoryValuationPage'), 'InventoryValuationPage');
const CourierPerformancePage = lazyPage(() => import('@/features/reports/couriers/CourierPerformancePage'), 'CourierPerformancePage');
const SalesAnalyticsPage = lazyPage(() => import('@/features/analytics/sales/SalesAnalyticsPage'), 'SalesAnalyticsPage');
const AiSettingsPage = lazyPage(() => import('@/features/ai/settings/AiSettingsPage'), 'AiSettingsPage');
const AutoReplyPage = lazyPage(() => import('@/features/ai/autoReply/AutoReplyPage'), 'AutoReplyPage');
const GrowthAdvisorPage = lazyPage(() => import('@/features/ai/advisor/GrowthAdvisorPage'), 'GrowthAdvisorPage');
const RestockForecastPage = lazyPage(() => import('@/features/ai/restock/RestockForecastPage'), 'RestockForecastPage');
const ReportSchedulesPage = lazyPage(() => import('@/features/reports/schedules/ReportSchedulesPage'), 'ReportSchedulesPage');
const CustomerProfilePage = lazyPage(() => import('@/features/customers'), 'CustomerProfilePage');
const CustomersPage = lazyPage(() => import('@/features/customers'), 'CustomersPage');
const CustomerLoyaltyPage = lazyPage(() => import('@/features/loyalty'), 'CustomerLoyaltyPage');
const LoyaltyLedgerPage = lazyPage(() => import('@/features/loyalty'), 'LoyaltyLedgerPage');
const LoyaltyMembersPage = lazyPage(() => import('@/features/loyalty'), 'LoyaltyMembersPage');
const LoyaltyOverviewPage = lazyPage(() => import('@/features/loyalty'), 'LoyaltyOverviewPage');
const LoyaltySettingsPage = lazyPage(() => import('@/features/loyalty'), 'LoyaltySettingsPage');
const LoyaltyStoreCreditPage = lazyPage(() => import('@/features/loyalty'), 'LoyaltyStoreCreditPage');
const CustomerAnalyticsPage = lazyPage(() => import('@/features/analytics/customers'), 'CustomerAnalyticsPage');
const ProductAnalyticsPage = lazyPage(() => import('@/features/analytics/products/ProductAnalyticsPage'), 'ProductAnalyticsPage');
const VisitorAnalyticsPage = lazyPage(() => import('@/features/analytics/visitors/VisitorAnalyticsPage'), 'VisitorAnalyticsPage');
const MarketingAnalyticsPage = lazyPage(() => import('@/features/analytics/marketing/MarketingAnalyticsPage'), 'MarketingAnalyticsPage');
const LiveAnalyticsPage = lazyPage(() => import('@/features/analytics/live/LiveAnalyticsPage'), 'LiveAnalyticsPage');
const LocationMappingPage = lazyPage(() => import('@/features/couriers/locations/LocationMappingPage'), 'LocationMappingPage');
const CourierSettingsPage = lazyPage(() => import('@/features/couriers'), 'CourierSettingsPage');
const FailedBookingsPage = lazyPage(() => import('@/features/couriers'), 'FailedBookingsPage');
const PhoneLookupPage = lazyPage(() => import('@/features/risk'), 'PhoneLookupPage');
const RiskRulesPage = lazyPage(() => import('@/features/risk'), 'RiskRulesPage');
const VerificationQueuePage = lazyPage(() => import('@/features/risk'), 'VerificationQueuePage');
const SettlementsPage = lazyPage(() => import('@/features/finance/settlements/SettlementsPage'), 'SettlementsPage');
const SettlementDetailPage = lazyPage(() => import('@/features/finance/settlements/SettlementDetailPage'), 'SettlementDetailPage');
const CapitalPage = lazyPage(() => import('@/features/finance/capital/CapitalPage'), 'CapitalPage');
const AbandonedCartsPage = lazyPage(() => import('@/features/marketing'), 'AbandonedCartsPage');
const CouponFormPage = lazyPage(() => import('@/features/marketing'), 'CouponFormPage');
const CouponsPage = lazyPage(() => import('@/features/marketing'), 'CouponsPage');
const NewCampaignPage = lazyPage(() => import('@/features/marketing'), 'NewCampaignPage');
const PromotionFormPage = lazyPage(() => import('@/features/marketing'), 'PromotionFormPage');
const PromotionsPage = lazyPage(() => import('@/features/marketing'), 'PromotionsPage');
const RetargetingPage = lazyPage(() => import('@/features/marketing'), 'RetargetingPage');
const PagesPage = lazyPage(() => import('@/features/content/pages/PagesPage'), 'PagesPage');
const PageFormPage = lazyPage(() => import('@/features/content/pages/PageFormPage'), 'PageFormPage');
const PageBuilderPage = lazyPage(() => import('@/features/content/pages/PageBuilderPage'), 'PageBuilderPage');
const MenuEditorPage = lazyPage(() => import('@/features/content/menus/MenuEditorPage'), 'MenuEditorPage');
const BannersPage = lazyPage(() => import('@/features/content/banners/BannersPage'), 'BannersPage');
const BannerFormPage = lazyPage(() => import('@/features/content/banners/BannerFormPage'), 'BannerFormPage');
const TestimonialsPage = lazyPage(() => import('@/features/content/testimonials/TestimonialsPage'), 'TestimonialsPage');
const TestimonialFormPage = lazyPage(() => import('@/features/content/testimonials/TestimonialFormPage'), 'TestimonialFormPage');
const HomeBuilderPage = lazyPage(() => import('@/features/content/home/HomeBuilderPage'), 'HomeBuilderPage');
const HomeSettingsPage = lazyPage(() => import('@/features/content/home/HomeSettingsPage'), 'HomeSettingsPage');
const RedirectsPage = lazyPage(() => import('@/features/seo'), 'RedirectsPage');
const SeoOverviewPage = lazyPage(() => import('@/features/seo'), 'SeoOverviewPage');
const SitemapRobotsPage = lazyPage(() => import('@/features/seo'), 'SitemapRobotsPage');

/** A moved page: redirect, keeping the query string and hash (a Facebook login returns with `?code&state`). */
function KeepQueryRedirect({ to }: { to: string }) {
    const { search, hash } = useLocation();
    return <Navigate to={`${to}${search}${hash}`} replace />;
}

// Sections with real screens; every other sidebar section renders ComingSoon.
const built = new Set(['/products', '/inventory', '/purchasing', '/orders', '/returns', '/store', '/automations', '/risk', '/seo', '/marketing', '/customers', '/invoices', '/settings', '/staff', '/pos', '/inbox', '/shipments']);

export const routes: RouteObject[] = [
    { path: '/login', element: <LoginPage />, errorElement: <RouteError /> },
    {
        element: <RequireAuth />,
        errorElement: <RouteError />,
        children: [
            // Homepage builder (Figma B · 26 Page builder 241:44102): full height beside the sidebar
            // rail, no topbar, so it sits outside the Shell. Static, so it wins over `store/*`.
            { path: '/store/home', element: <HomeBuilderPage /> },
            // A static page's sections, in the same builder (owner decision 2026-11-16) — beside the
            // store/pages routes in spirit, but full height outside the Shell like the homepage.
            { path: '/store/pages/:pageId/build', element: <PageBuilderPage /> },
            // POS register (Figma B · 33 241:48158): sidebar rail and its own header, no topbar — outside the Shell.
            { path: '/pos', element: <PosPage /> },
            // Two-factor sign-in (owner decision 2026-11-14; no frame — the sign-in frame B · 00).
            // Outside the Shell: someone who must enrol is held here before using the admin.
            { path: '/account/two-factor', element: <TwoFactorPage /> },
            {
                path: '/',
                element: <Shell />,
                children: [
                    { index: true, element: <Dashboard /> },
                    // My account (B · 40 547:83811): your own name, email and password.
                    { path: 'account', element: <AccountPage /> },
                    {
                        path: 'products',
                        element: <CatalogLayout />,
                        children: [
                            { index: true, element: <ProductsPage /> },
                            { path: 'categories', element: <CategoriesPage /> },
                            // One split view (Figma Categories 212:7132): the URL carries the selection.
                            { path: 'categories/new', element: <CategoriesPage /> },
                            { path: 'categories/:categoryId', element: <CategoriesPage /> },
                            { path: 'brands', element: <BrandsPage /> },
                            { path: 'brands/new', element: <BrandFormPage /> },
                            { path: 'brands/:brandId', element: <BrandFormPage /> },
                            { path: 'attributes', element: <AttributesPage /> },
                            { path: 'attributes/new', element: <AttributeFormPage /> },
                            { path: 'attributes/:attributeId', element: <AttributeFormPage /> },
                            { path: 'reviews', element: <ReviewsPage /> },
                        ],
                    },
                    // The product form has its own header and tabs (Figma 241:37883), so it sits
                    // outside the catalog tab strip. Static siblings (categories, brands …) still win.
                    { path: 'products/new', element: <ProductFormPage /> },
                    // Print labels (owner request 2026-11-24): its own page, `?ids=` from the list.
                    { path: 'products/labels', element: <ProductLabelsPage /> },
                    { path: 'products/:productId', element: <ProductFormPage /> },
                    // Inventory overview (Figma 213:6955) and the movement ledger (213:7516).
                    { path: 'inventory', element: <InventoryPage /> },
                    { path: 'inventory/movements', element: <MovementsPage /> },
                    { path: 'inventory/adjustments', element: <AdjustmentsPage /> },
                    { path: 'inventory/alerts', element: <AlertsPage /> },
                    // AI for growth (Figma 540:83487): restock forecast with an AI note.
                    { path: 'inventory/restock', element: <RestockForecastPage /> },
                    // Purchasing (Figma "16 Purchase orders" 213:7971, Theme B): POs with the receive card,
                    // PO form/detail, suppliers with payables. Static siblings win over :purchaseId.
                    { path: 'purchasing', element: <PurchaseOrdersPage /> },
                    { path: 'purchasing/new', element: <PurchaseFormPage /> },
                    { path: 'purchasing/suppliers', element: <SuppliersPage /> },
                    { path: 'purchasing/suppliers/new', element: <SupplierFormPage /> },
                    { path: 'purchasing/suppliers/:supplierId', element: <SupplierDetailPage /> },
                    { path: 'purchasing/suppliers/:supplierId/edit', element: <SupplierFormPage /> },
                    { path: 'purchasing/:purchaseId', element: <PurchaseDetailPage /> },
                    { path: 'purchasing/:purchaseId/edit', element: <PurchaseFormPage /> },
                    // P5 reports: inventory valuation, and the finance P&L (Figma B · 31 241:47268), daily reports, profitability.
                    { path: 'inventory/valuation', element: <InventoryValuationPage /> },
                    // P6 Analytics → Couriers (no frame; B · 24 Analytics 241:30584 language). Analytics' other tabs are not built yet.
                    { path: 'analytics', element: <Navigate to="/analytics/sales" replace /> },
                    // P8: sales analytics (Figma B · 24 241:30584) and scheduled report emails.
                    { path: 'analytics/sales', element: <SalesAnalyticsPage /> },
                    // AI for growth (Figma 537:82561): weekly brief, suggested actions, Ask AI.
                    { path: 'analytics/advisor', element: <GrowthAdvisorPage /> },
                    { path: 'analytics/schedules', element: <ReportSchedulesPage /> },
                    { path: 'analytics/couriers', element: <CourierPerformancePage /> },
                    // P8 Analytics → Customers (no frame; B · 24 Analytics 241:30584 language): LTV, cohorts, repeat rate, segments.
                    { path: 'analytics/customers', element: <CustomerAnalyticsPage /> },
                    { path: 'analytics/products', element: <ProductAnalyticsPage /> },
                    { path: 'analytics/visitors', element: <VisitorAnalyticsPage /> },
                    { path: 'analytics/marketing', element: <MarketingAnalyticsPage /> },
                    { path: 'analytics/live', element: <LiveAnalyticsPage /> },
                    // P8 Customers list (Figma B · 17 241:40845) and profile (B · 18 241:41374).
                    { path: 'customers', element: <CustomersPage /> },
                    { path: 'customers/:customerId', element: <CustomerProfilePage /> },
                    // Loyalty (Figma B · 49 overview, B · 50 settings, B · 51 customer; earn only, owner decision 2026-11-28).
                    // Static segments, so `customers/loyalty` wins over `customers/:customerId`.
                    { path: 'customers/loyalty', element: <LoyaltyOverviewPage /> },
                    { path: 'customers/loyalty/members', element: <LoyaltyMembersPage /> },
                    { path: 'customers/loyalty/ledger', element: <LoyaltyLedgerPage /> },
                    { path: 'customers/loyalty/store-credit', element: <LoyaltyStoreCreditPage /> },
                    { path: 'customers/loyalty/settings', element: <LoyaltySettingsPage /> },
                    { path: 'customers/:customerId/loyalty', element: <CustomerLoyaltyPage /> },
                    // Finance opens on the P&L, its first sub-page (06-admin-feature-checklist §1).
                    { path: 'finance', element: <Navigate to="/finance/pnl" replace /> },
                    { path: 'finance/pnl', element: <ProfitLossPage /> },
                    { path: 'finance/reports', element: <DailyReportsPage /> },
                    { path: 'finance/profitability', element: <ProfitabilityPage /> },
                    // P5 finance: expenses (Figma Expenses 222:13676), categories, the ledger browser + COD receivables.
                    { path: 'finance/expenses', element: <ExpensesPage /> },
                    { path: 'finance/expenses/categories', element: <ExpenseCategoriesPage /> },
                    { path: 'finance/ledger', element: <LedgerPage /> },
                    // P6 COD settlements (Figma B · 09 241:35325): courier remittances matched line by line.
                    { path: 'finance/settlements', element: <SettlementsPage /> },
                    // P10 finance premium pass: one statement line by line (Figma B · 32 COD settlement detail 426:73739).
                    { path: 'finance/settlements/:id', element: <SettlementDetailPage /> },
                    // P10 owner capital (Figma B · 32 Finance › Capital 428:74277).
                    { path: 'finance/capital', element: <CapitalPage /> },
                    // Order board (Figma 205:681) and order detail (206:1475).
                    { path: 'orders', element: <OrdersPage /> },
                    // Create order (207:2243) and edit after placement (P4-ORD-06/07).
                    { path: 'orders/new', element: <OrderCreatePage /> },
                    // Unfinished orders (Figma B · 02b 789:76264): checkouts with a phone that were never placed.
                    { path: 'orders/unfinished', element: <UnfinishedOrdersPage /> },
                    { path: 'orders/:orderId', element: <OrderDetailPage /> },
                    { path: 'orders/:orderId/edit', element: <OrderEditPage /> },
                    // Returns & refunds, one column: the list (Figma B · 10 Returns · Premium · List 582:50341)
                    // and each return on its own page (Return detail 583:50649 / 584:50961).
                    { path: 'returns', element: <ReturnsPage /> },
                    { path: 'returns/:returnId', element: <ReturnDetailPage /> },
                    // P6 Fraud & risk: verification queue (B · 05 241:36206), phone lookup (B · 06 241:36699), risk rules (settings form pattern).
                    { path: 'risk', element: <Navigate to="/risk/queue" replace /> },
                    { path: 'risk/queue', element: <VerificationQueuePage /> },
                    { path: 'risk/lookup', element: <PhoneLookupPage /> },
                    { path: 'risk/rules', element: <RiskRulesPage /> },
                    // P7 Marketing: coupons + builder (Figma B · 20 241:42268), promotions and flash sales
                    // (B · 20 builder layout, no frame of their own), abandoned carts (B · 21 241:42726).
                    { path: 'marketing', element: <Navigate to="/marketing/coupons" replace /> },
                    { path: 'marketing/coupons', element: <CouponsPage /> },
                    { path: 'marketing/coupons/new', element: <CouponFormPage /> },
                    { path: 'marketing/coupons/generate', element: <CouponFormPage mode="generate" /> },
                    { path: 'marketing/coupons/:couponId', element: <CouponFormPage key="edit" /> },
                    { path: 'marketing/promotions', element: <PromotionsPage /> },
                    { path: 'marketing/promotions/new', element: <PromotionFormPage /> },
                    { path: 'marketing/promotions/:promotionId', element: <PromotionFormPage key="edit" /> },
                    { path: 'marketing/flash-sales', element: <PromotionsPage flash key="flash" /> },
                    { path: 'marketing/flash-sales/new', element: <PromotionFormPage flash key="flash-new" /> },
                    { path: 'marketing/flash-sales/:promotionId', element: <PromotionFormPage flash key="flash-edit" /> },
                    { path: 'marketing/abandoned-carts', element: <AbandonedCartsPage /> },
                    // Retargeting campaigns (Figma B · 52 694:58856, B · 53 694:59234).
                    { path: 'marketing/retargeting', element: <RetargetingPage /> },
                    { path: 'marketing/retargeting/new', element: <NewCampaignPage /> },
                    { path: 'marketing/retargeting/:campaignId', element: <NewCampaignPage key="edit" /> },
                    // Online store opens on Pages; the media library (Figma 303:53185) is its last submenu item.
                    { path: 'store', element: <Navigate to="/store/pages" replace /> },
                    { path: 'store/media', element: <MediaLibraryPage /> },
                    // P7 Pages & navigation (Figma B · 27 241:45525): pages, header/footer/mobile menus;
                    // banners and testimonials have no frame and share the same tab row.
                    { path: 'store/pages', element: <PagesPage /> },
                    // Home → Edit: the homepage's SEO (owner request 2026-11-18); its builder is /store/home.
                    { path: 'store/home/settings', element: <HomeSettingsPage /> },
                    { path: 'store/pages/new', element: <PageFormPage /> },
                    { path: 'store/pages/:pageId', element: <PageFormPage /> },
                    { path: 'store/navigation', element: <Navigate to="/store/navigation/header" replace /> },
                    { path: 'store/navigation/:location', element: <MenuEditorPage /> },
                    { path: 'store/banners', element: <BannersPage /> },
                    { path: 'store/banners/new', element: <BannerFormPage /> },
                    { path: 'store/banners/:bannerId', element: <BannerFormPage /> },
                    { path: 'store/testimonials', element: <TestimonialsPage /> },
                    { path: 'store/testimonials/new', element: <TestimonialFormPage /> },
                    { path: 'store/testimonials/:testimonialId', element: <TestimonialFormPage /> },
                    // Blog (Phase 7): posts + buying guides (editor = Figma B · 28 241:46011), categories, tags, authors.
                    { path: 'store/blog', element: <BlogPostsPage /> },
                    { path: 'store/blog/new', element: <BlogPostEditorPage /> },
                    { path: 'store/blog/categories', element: <BlogTermsPage key="categories" kind="categories" /> },
                    { path: 'store/blog/tags', element: <BlogTermsPage key="tags" kind="tags" /> },
                    { path: 'store/blog/authors', element: <BlogTermsPage key="authors" kind="authors" /> },
                    { path: 'store/blog/:postId', element: <BlogPostEditorPage /> },
                    { path: 'store/*', element: <ComingSoon title="nav.store" /> },
                    // Settings → Automations (Figma 223:15784): notification templates; the message log is not drawn.
                    { path: 'automations', element: <AutomationsPage /> },
                    { path: 'automations/log', element: <NotificationLogPage /> },
                    // P7 Message templates library (button on B · 36 241:49914; no frame of its own).
                    { path: 'automations/templates', element: <MessageTemplatesPage /> },
                    { path: 'automations/templates/new', element: <NewTemplatePage /> },
                    { path: 'automations/templates/:templateId', element: <TemplateEditorPage /> },
                    // Unified inbox (Figma B · 22 241:43115); `:conversationId` selects a thread.
                    { path: 'inbox', element: <InboxPage /> },
                    // The channel pages moved to Integrations (2026-11-28). Old links keep their query string, so a
                    // Facebook login that went out with the old redirect URI still finishes.
                    { path: 'inbox/channels/messenger', element: <KeepQueryRedirect to="/integrations/messenger" /> },
                    { path: 'inbox/channels/whatsapp', element: <KeepQueryRedirect to="/integrations/whatsapp" /> },
                    // Saved replies (Figma B · 48), before `:conversationId`.
                    { path: 'inbox/saved-replies', element: <SavedRepliesPage /> },
                    { path: 'inbox/saved-replies/archived', element: <SavedRepliesPage key="archived" archived /> },
                    // Follow-ups inside the 24-hour window (F8), before `:conversationId`.
                    { path: 'inbox/follow-ups', element: <FollowUpsPage /> },
                    // Broadcasts to recent chatters (F9), before `:conversationId`.
                    { path: 'inbox/broadcasts', element: <BroadcastsPage /> },
                    { path: 'inbox/broadcasts/new', element: <BroadcastComposerPage key="new" /> },
                    { path: 'inbox/broadcasts/:broadcastId', element: <BroadcastComposerPage /> },
                    // Facebook Page comments (F6), before `:conversationId`.
                    { path: 'inbox/comments', element: <CommentsPage /> },
                    // Inbox analytics + handover alerts (F10), before `:conversationId`.
                    { path: 'inbox/analytics', element: <InboxAnalyticsPage /> },
                    { path: 'inbox/:conversationId', element: <InboxPage /> },
                    // Integrations hub (Figma B · 37 241:50294): every outside service with its health.
                    { path: 'integrations', element: <IntegrationsHubPage /> },
                    // One tab per channel: SMS · WhatsApp (order updates + Cloud API keys) · Facebook Messenger (keys).
                    // Same element, no key: the form stays mounted (and unsaved edits survive) across tabs.
                    { path: 'integrations/messaging', element: <MessagingSettingsPage /> },
                    { path: 'integrations/messaging/:tab', element: <MessagingSettingsPage /> },
                    // Social channels (Figma 623:50926): connect the Facebook Page (Facebook login) and WhatsApp (guided setup).
                    { path: 'integrations/messenger', element: <MessengerChannelPage /> },
                    { path: 'integrations/whatsapp', element: <WhatsAppChannelPage /> },
                    { path: 'integrations/live-chat', element: <LiveChatChannelPage /> },
                    { path: 'integrations/payments', element: <PaymentGatewaysPage /> },
                    // P8 invoicing: the list (no frame; Purchase orders B · 16 DataTable pattern) and
                    // Settings → Invoice details (Store settings B · 38 241:50827 "Business" card).
                    { path: 'invoices', element: <InvoicesPage /> },
                    // Settings → Staff & roles → Activity log (Figma B · 39 241:51276). Static, so it wins over `staff`'s children.
                    { path: 'staff/activity', element: <ActivityLogPage /> },
                    // Settings → Staff & roles (Figma B · 35 241:48916): People and the role matrix.
                    {
                        path: 'staff',
                        element: <StaffPage />,
                        children: [
                            { index: true, element: <PeopleTab /> },
                            { path: 'roles', element: <RolesTab /> },
                        ],
                    },
                    // Settings › Store (Figma B · 38 241:50827): one layout, a route per section.
                    {
                        path: 'settings',
                        element: <SettingsLayout />,
                        children: [
                            { index: true, element: <Navigate to="/settings/business" replace /> },
                            { path: 'business', element: <BusinessSection /> },
                            { path: 'branding', element: <SiteBrandingSection /> },
                            { path: 'branches', element: <BranchesSection /> },
                            { path: 'checkout', element: <CheckoutSection /> },
                            { path: 'delivery', element: <DeliveryAreasSection /> },
                            { path: 'pos', element: <PosSection /> },
                            // Invoices, receipts & labels (owner request 2026-11-17, Figma 528:81351): one tab per document.
                            { path: 'invoice', element: <InvoicePrintTab /> },
                            { path: 'invoice/receipt', element: <ReceiptPrintTab /> },
                            { path: 'invoice/labels', element: <LabelsPrintTab /> },
                            { path: 'invoice/courier-labels', element: <CourierLabelsPrintTab /> },
                        ],
                    },
                    // P7 server-side tracking: Tracking & pixels (Figma B · 25 241:31086) and its Diagnostics (no frame).
                    { path: 'integrations/tracking', element: <TrackingSettingsPage /> },
                    { path: 'integrations/tracking/diagnostics', element: <TrackingDiagnosticsPage /> },
                    // P6 couriers: settings & delivery charges (no frame; B · 37 / B · 07 parts) and the failed-booking retry queue.
                    { path: 'integrations/couriers', element: <CourierSettingsPage /> },
                    // AI for growth (Figma 536:82215): providers, routing, cap, sharing.
                    { path: 'integrations/ai', element: <AiSettingsPage /> },
                    // Inbox AI auto-reply (Figma B · 45): on/off, channels, handover, pause, custom instructions.
                    { path: 'integrations/ai/auto-reply', element: <AutoReplyPage /> },
                    // Shipments & tracking (Figma B · 08 241:34682) and the courier booking queue (B · 07 241:34046).
                    { path: 'shipments', element: <ShipmentsPage /> },
                    { path: 'shipments/booking', element: <BookingQueuePage /> },
                    { path: 'shipments/failed', element: <FailedBookingsPage /> },
                    // Courier location mapping (P6, no Figma frame; linked from Shipments B · 08 "map it").
                    { path: 'shipments/locations', element: <LocationMappingPage /> },
                    // P7 SEO: overview (Figma B · 29 241:46427), Redirects (B · 30 241:46849), sitemap & robots.txt (no own frame).
                    { path: 'seo', element: <SeoOverviewPage /> },
                    { path: 'seo/redirects', element: <RedirectsPage /> },
                    { path: 'seo/sitemap', element: <SitemapRobotsPage /> },
                    ...sectionPaths
                        .filter((item) => !built.has(item.path))
                        .map((item) => ({ path: `${item.path.slice(1)}/*`, element: <ComingSoon title={item.key} /> })),
                    { path: '*', element: <NotFound /> },
                ],
            },
        ],
    },
];
