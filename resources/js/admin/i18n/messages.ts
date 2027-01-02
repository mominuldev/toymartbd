/**
 * Admin UI strings (CLAUDE.md rule 35: a hardcoded English string in a component is
 * a defect). English is the source and is always loaded. Bangla lives in messages.bn.ts
 * (each screen's Bangla half in messages.<screen>.bn.ts) and is loaded only for a session
 * that uses it (AUDIT F-3); its `Messages` type makes a missing Bangla key a compile error.
 *
 * Digits stay Western in both locales (rule 36), so interpolated numbers never change.
 */
import { catalogIoEn } from './messages.catalogIo';
import { inventoryEn } from './messages.inventory';
import { mediaEn, mediaLibraryEn } from './messages.media';
import { mediaPickerEn } from './messages.mediaPicker';
import { notificationsEn } from './messages.notifications';
import { orderComposeEn } from './messages.orderCompose';
import { ordersEn } from './messages.orders';
import { orderDetailEn } from './messages.orderDetail';
import { productsEn } from './messages.products';
import { returnsEn } from './messages.returns';
import { purchasingEn } from './messages.purchasing';
import { reportsEn } from './messages.reports';
import { financeEn } from './messages.finance';
import { capitalEn } from './messages.capital';
import { fulfilmentEn } from './messages.fulfilment';
import { courierReportEn } from './messages.courierReport';
import { courierLocationsEn } from './messages.courierLocations';
import { integrationsEn } from './messages.integrations';
import { couriersEn } from './messages.couriers';
import { riskEn } from './messages.risk';
import { fraudEn } from './messages.fraud';
import { settlementsEn } from './messages.settlements';
import { financePagesEn } from './messages.financePages';
import { seoEn } from './messages.seo';
import { marketingEn } from './messages.marketing';
import { retargetingEn } from './messages.retargeting';
import { contentEn } from './messages.content';
import { contentHomeEn } from './messages.contentHome';
import { contentBuilderEn } from './messages.contentBuilder';
import { blogEn } from './messages.blog';
import { trackingEn } from './messages.tracking';
import { invoicesEn } from './messages.invoices';
import { customersEn } from './messages.customers';
import { customerDetailEn } from './messages.customerDetail';
import { dashboardEn } from './messages.dashboard';
import { analyticsEn } from './messages.analytics';
import { analyticsProductsEn } from './messages.analyticsProducts';
import { analyticsVisitorsEn } from './messages.analyticsVisitors';
import { analyticsMarketingEn } from './messages.analyticsMarketing';
import { analyticsLiveEn } from './messages.analyticsLive';
import { staffEn } from './messages.staff';
import { accountEn } from './messages.account';
import { auditEn } from './messages.audit';
import { integrationsHubEn } from './messages.integrationsHub';
import { storeSettingsEn } from './messages.storeSettings';
import { checkoutSettingsEn } from './messages.checkoutSettings';
import { posEn } from './messages.pos';
import { aiEn } from './messages.ai';
import { aiSettingsEn } from './messages.aiSettings';
import { aiAdvisorEn } from './messages.aiAdvisor';
import { aiCopyEn } from './messages.aiCopy';
import { aiInboxEn } from './messages.aiInbox';
import { aiAutoReplyEn } from './messages.aiAutoReply';
import { liveChatEn } from './messages.liveChat';
import { inboxChannelsEn } from './messages.inboxChannels';
import { paymentGatewaysEn } from './messages.paymentGateways';
import { aiRestockEn } from './messages.aiRestock';
import { printEn } from './messages.print';
import { printInvoiceEn } from './messages.printInvoice';
import { printReceiptEn } from './messages.printReceipt';
import { printLabelsEn } from './messages.printLabels';
import { courierLabelEn } from './messages.courierLabel';
import { inboxEn } from './messages.inbox';
import { savedRepliesEn } from './messages.savedReplies';
import { inboxFollowUpsEn } from './messages.inboxFollowUps';
import { unfinishedEn } from './messages.unfinished';
import { inboxBroadcastsEn } from './messages.inboxBroadcasts';
import { inboxInstagramEn } from './messages.inboxInstagram';
import { inboxMediaEn } from './messages.inboxMedia';
import { inboxLearningEn } from './messages.inboxLearning';
import { inboxAnalyticsEn } from './messages.inboxAnalytics';
import { inboxViewsEn } from './messages.inboxViews';
import { inboxCommentsEn } from './messages.inboxComments';
import { deliverySettingsEn } from './messages.deliverySettings';
import { shipmentsBoardEn } from './messages.shipmentsBoard';
import { bookingQueueEn } from './messages.bookingQueue';
import { loyaltyEn } from './messages.loyalty';

export const en = {
    ...productsEn,
    ...mediaEn,
    ...mediaLibraryEn,
    ...mediaPickerEn,
    ...inventoryEn,
    ...purchasingEn,
    ...ordersEn,
    ...orderDetailEn,
    ...orderComposeEn,
    ...notificationsEn,
    ...catalogIoEn,
    ...returnsEn,
    ...reportsEn,
    ...financeEn,
    ...capitalEn,
    ...fulfilmentEn,
    ...courierReportEn,
    ...courierLocationsEn,
    ...integrationsEn,
    ...couriersEn,
    ...riskEn,
    ...fraudEn,
    ...settlementsEn,
    ...financePagesEn,
    ...seoEn,
    ...marketingEn,
    ...retargetingEn,
    ...contentEn,
    ...contentHomeEn,
    ...contentBuilderEn,
    ...blogEn,
    ...trackingEn,
    ...staffEn,
    ...accountEn,
    ...auditEn,
    ...integrationsHubEn,
    ...storeSettingsEn,
    ...checkoutSettingsEn,
    ...posEn,
    ...aiEn,
    ...aiSettingsEn,
    ...aiAdvisorEn,
    ...aiCopyEn,
    ...aiInboxEn,
    ...aiAutoReplyEn,
    ...liveChatEn,
    ...inboxChannelsEn,
    ...paymentGatewaysEn,
    ...aiRestockEn,
    ...printEn,
    ...printInvoiceEn,
    ...printReceiptEn,
    ...printLabelsEn,
    ...courierLabelEn,
    ...inboxEn,
    ...savedRepliesEn,
    ...inboxFollowUpsEn,
    ...unfinishedEn,
    ...inboxBroadcastsEn,
    ...inboxInstagramEn,
    ...inboxMediaEn,
    ...inboxLearningEn,
    ...inboxAnalyticsEn,
    ...inboxViewsEn,
    ...inboxCommentsEn,
    ...deliverySettingsEn,
    ...shipmentsBoardEn,
    ...bookingQueueEn,
    ...loyaltyEn,
    ...invoicesEn,
    ...customersEn,
    ...customerDetailEn,
    ...dashboardEn,
    ...analyticsEn,
    ...analyticsProductsEn,
    ...analyticsVisitorsEn,
    ...analyticsMarketingEn,
    ...analyticsLiveEn,
    'app.name': 'Smart Junior',

    'nav.group.sell': 'Sell',
    'nav.group.catalog': 'Catalog',
    'nav.group.deliver': 'Deliver',
    'nav.group.grow': 'Grow',
    'nav.group.store': 'Store',
    'nav.group.money': 'Money',
    'nav.group.settings': 'Settings',
    'nav.overview': 'Overview',
    'nav.inbox': 'Inbox',
    'nav.orders': 'Orders',
    'nav.pos': 'POS',
    'nav.returns': 'Returns',
    'nav.customers': 'Customers',
    'nav.products': 'Products',
    'nav.inventory': 'Inventory',
    'nav.inventoryBadge': '{count} low on stock',
    'nav.purchasing': 'Purchasing',
    'nav.shipments': 'Shipments',
    'nav.risk': 'Fraud & risk',
    'nav.marketing': 'Marketing',
    'nav.analytics': 'Analytics',
    'nav.seo': 'SEO',
    'nav.store': 'Online store',
    'nav.store.pages': 'Pages',
    'nav.store.navigation': 'Navigation',
    'nav.store.blog': 'Blog',
    'nav.store.banners': 'Banners',
    'nav.store.testimonials': 'Testimonials',
    'nav.store.media': 'Media library',
    'nav.finance': 'Finance',
    'nav.staff': 'Staff & roles',
    'nav.automations': 'Automations',
    'nav.integrations': 'Integrations',
    'nav.integrations.all': 'All integrations',
    'nav.integrations.messenger': 'Facebook Page',
    'nav.integrations.whatsapp': 'WhatsApp',
    'nav.integrations.liveChat': 'Live chat',
    'nav.settings': 'Settings',
    'nav.primary': 'Main navigation',

    'shell.openMenu': 'Open menu',
    'shell.closeMenu': 'Close menu',
    'shell.collapse': 'Collapse sidebar',
    'shell.expand': 'Expand sidebar',
    'branchSwitcher.label': 'Working branch',
    'branchSwitcher.count': '{count} branches',
    'branchSwitcher.menu': 'Working branch',
    'branchSwitcher.manage': 'Manage branches',
    'branchSwitcher.hint': 'The default branch for POS, purchases, adjustments and stock counts on this device. Other branches stay visible.',
    'branchSwitcher.type.warehouse': 'Warehouse',
    'branchSwitcher.type.retail': 'Retail branch',
    'branchSwitcher.type.pickup': 'Pickup only',
    'shell.collapseDisabled': 'Expanded sidebar needs a wider screen',
    'shell.search': 'Search orders, products, phone numbers…',
    'shell.timezone': 'Dhaka · {time}',
    'shell.appearance': 'Appearance',
    'shell.theme.light': 'Light',
    'shell.theme.dark': 'Dark',
    'shell.theme.system': 'System',
    'shell.theme.followsLight': 'Follows your device — Light right now',
    'shell.theme.followsDark': 'Follows your device — Dark right now',
    'shell.theme.fixedLight': 'Stays light whatever your device uses',
    'shell.theme.fixedDark': 'Stays dark whatever your device uses',
    'shell.notifications': 'Notifications',
    'shell.viewSite': 'View site',
    'shell.viewSiteHint': 'View site (opens in a new tab)',
    'shell.language': 'Language',
    'shell.signOut': 'Sign out',
    'shell.userMenu': 'Account menu for {name}',
    'shell.breadcrumb': 'Breadcrumb',
    'shell.skipToContent': 'Skip to content',

    'auth.title': 'Welcome back',
    'auth.subtitle': 'Sign in with your staff account to run Smart Junior.',
    'auth.email': 'Email',
    'auth.password': 'Password',
    'auth.remember': 'Keep me signed in on this device',
    'auth.submit': 'Sign in',
    'auth.submitting': 'Signing in…',
    'auth.failed': 'Those details did not match an active staff account.',
    'auth.throttled': 'Too many attempts. Try again in a minute.',
    'auth.showPassword': 'Show password',
    'auth.hidePassword': 'Hide password',
    'auth.capsLock': 'Caps Lock is on',
    'auth.forgot': 'Forgot it? Ask an owner or manager to reset it.',
    'auth.failedHint': 'Check the email and password, then try again.',
    'auth.secure': 'Secure sign-in. Two-factor codes come from an authenticator app — never SMS or WhatsApp.',
    'auth.tagline.title': 'Smart Junior · Team workspace',
    'auth.tagline.body': 'Orders, couriers, stock and money in one place, in বাংলা and English',

    'role.super_admin': 'Super admin',
    'role.manager': 'Manager',
    'role.order_operator': 'Order operator',
    'role.inventory_staff': 'Inventory staff',
    'role.accountant': 'Accountant',
    'role.content_editor': 'Content editor',
    'role.viewer': 'Viewer',

    'validation.required': 'This field is required.',
    'validation.max': 'Use {max} characters or fewer.',
    'validation.min': 'Use at least {min} characters.',
    'validation.email': 'Enter a valid email address.',
    'validation.format': 'This format is not valid.',
    'validation.invalid': 'This value is not valid.',

    'common.save': 'Save',
    'common.saving': 'Saving…',
    'common.cancel': 'Cancel',
    'common.discard': 'Discard',
    'common.loadMore': 'Load more',
    'common.loading': 'Loading…',
    'common.optional': 'Optional',
    'common.search': 'Search',
    'common.all': 'All',
    'common.active': 'Active',
    'common.archived': 'Archived',
    'common.edit': 'Edit',
    'common.actions': 'Actions',
    'common.close': 'Close',
    'toast.region': 'Notifications',

    'catalog.tab.products': 'Products',
    'catalog.tab.categories': 'Categories',
    'catalog.tab.brands': 'Brands',
    'catalog.productCount': 'Products: {count}',
    'brands.title': 'Brands',
    'catalog.crumb': 'Catalog',
    'brands.new': 'New brand',
    'brands.edit': 'Edit brand',
    'brands.searchLabel': 'Search brands',
    'brands.searchPlaceholder': 'Name, Bangla name or slug',
    'brands.statusFilter': 'Status',
    'brands.col.name': 'Brand',
    'brands.col.slug': 'Slug',
    'brands.col.products': 'Products',
    'brands.col.status': 'Status',
    'brands.col.updated': 'Updated',
    'brands.empty': 'No brands match.',
    'brands.emptyBody': 'Try another search, or add the first brand.',
    'brands.count': '{count} shown',
    'brands.field.name': 'Name (English)',
    'brands.field.nameBn': 'Name (Bangla)',
    'brands.field.nameBnHint': 'Shown on the Bangla storefront. Leave empty to show the English name.',
    'brands.field.slug': 'URL slug',
    'brands.field.slugHint': 'Generated from the name when empty. ASCII only, shared by both languages.',
    'brands.field.description': 'Description (English)',
    'brands.field.descriptionBn': 'Description (Bangla)',
    'brands.field.active': 'Visible on the storefront',
    'brands.created': 'Brand created.',
    'brands.saved': 'Changes saved.',
    'brands.archive': 'Archive brand',
    'brands.archiveTitle': 'Archive {name}?',
    'brands.archiveBody': 'It disappears from the storefront and from the active list. Products keep their link to it.',
    'brands.archivePrompt': 'Type {name} to confirm',
    'brands.archived': 'Brand archived.',
    'brands.delete': 'Delete permanently',
    'brands.deleteTitle': 'Delete “{name}” permanently?',
    'brands.deleteBody': 'The brand, its page and its search settings are removed and cannot be brought back. A brand that any product uses is never deleted; archive it instead.',
    'brands.deleted': 'Brand deleted.',
    'brands.backToList': 'All brands',

    'catalog.tab.attributes': 'Attributes',
    'common.moveUp': 'Move up',
    'common.moveDown': 'Move down',
    'common.delete': 'Delete',
    'common.add': 'Add',
    'categories.title': 'Categories',
    'categories.subtitle': 'The tree drives the storefront menu, filters and URLs.',
    'categories.treeCount': '{top} top-level · {total} total',
    'categories.new': 'New category',
    'categories.edit': 'Edit category',
    'categories.backToList': 'All categories',
    'categories.empty': 'No categories yet.',
    'categories.emptyBody': 'Add the first top-level category to start the storefront menu.',
    'categories.treeLabel': 'Category tree',
    'categories.treeHint': 'Use the buttons on each row to reorder, indent under the category above, or outdent. Up to three levels.',
    'categories.expand': 'Expand {name}',
    'categories.collapse': 'Collapse {name}',
    'categories.moveUp': 'Move {name} up',
    'categories.moveDown': 'Move {name} down',
    'categories.indent': 'Indent {name} under the category above',
    'categories.outdent': 'Outdent {name} one level',
    'categories.moved': '{name} moved.',
    'categories.hiddenFromMenu': 'Not in menu',
    'categories.featured': 'Featured',
    'categories.collapseAll': 'Collapse all',
    'categories.expandAll': 'Expand all',
    'categories.childCount': '{count} subcategories',
    'categories.field.name': 'Name (English)',
    'categories.field.nameBn': 'Name (Bangla)',
    'categories.field.nameBnHint': 'Shown on the Bangla storefront and menu.',
    'categories.field.slug': 'URL slug',
    'categories.field.slugHint': 'Generated from the name when empty. ASCII only, shared by both languages.',
    'categories.field.parent': 'Parent category',
    'categories.field.parentNone': 'None — top level',
    'categories.field.parentHint': 'Categories nest at most three levels deep.',
    'categories.field.description': 'Description (English)',
    'categories.field.descriptionBn': 'Description (Bangla)',
    'categories.field.tagline': 'Short line (English)',
    'categories.field.image': 'Image',
    'categories.field.imageHint': 'Shown in the round category tile on the homepage. A square, transparent PNG or WebP of about 512 px works best.',
    'categories.field.pickImage': 'Choose the category image',
    'categories.field.taglineHint': 'Shown under the category on the homepage tiles, such as "Learn and play". Up to 60 characters.',
    'categories.field.taglineBn': 'Short line (Bangla)',
    'categories.field.icon': 'Icon',
    'categories.field.iconHint': 'Shown in the storefront menu, and on the category until it has an image.',
    'categories.icon.none': 'No icon',
    'categories.icon.puzzle-piece': 'Puzzle piece',
    'categories.icon.cube': 'Building block',
    'categories.icon.car': 'Car',
    'categories.icon.bicycle': 'Bicycle',
    'categories.icon.soccer-ball': 'Football',
    'categories.icon.baby': 'Baby',
    'categories.icon.smiley': 'Smiley face',
    'categories.icon.person-simple': 'Child',
    'categories.icon.palette': 'Paint palette',
    'categories.icon.paint-brush': 'Paint brush',
    'categories.icon.book': 'Book',
    'categories.icon.books': 'Books',
    'categories.icon.graduation-cap': 'Learning',
    'categories.icon.gift': 'Gift',
    'categories.icon.heart': 'Heart',
    'categories.icon.star-fill': 'Star',
    'categories.icon.sparkle': 'Sparkle',
    'categories.field.showInMenu': 'Show in the storefront menu',
    'categories.field.featured': 'Featured on the home page',
    'categories.field.active': 'Visible on the storefront',
    'categories.created': 'Category created.',
    'categories.saved': 'Changes saved.',
    'categories.archive': 'Archive category',
    'categories.archiveTitle': 'Archive {name}?',
    'categories.archiveBody': 'It disappears from the storefront menu and its page. Products keep their link to it. Subcategories must be archived or moved first.',
    'categories.archivePrompt': 'Type {name} to confirm',
    'categories.archived': 'Category archived.',
    'categories.delete': 'Delete permanently',
    'categories.deleteTitle': 'Delete “{name}” permanently?',
    'categories.deleteBody': 'The category, its page and its search settings are removed and cannot be brought back. A category with products, subcategories or its own banner is never deleted; move those first, or archive it instead.',
    'categories.deleted': 'Category deleted.',
    'categories.addChild': 'Add a subcategory under {name}',
    'categories.parentLine': 'Parent: {name}',
    'categories.topLevel': 'Top level',
    'categories.descriptionTitle': 'Description',
    'categories.pickTitle': 'Pick a category',
    'categories.pickBody': 'Select one in the tree to edit it here, or add a new category.',
    'categories.unsavedTitle': 'Discard unsaved changes?',
    'categories.unsavedBody': 'Your edits to this category have not been saved.',
    'categories.discard': 'Discard changes',
    'categories.keepEditing': 'Keep editing',
    'attributes.title': 'Attributes',
    'attributes.new': 'New attribute',
    'attributes.edit': 'Edit attribute',
    'attributes.backToList': 'All attributes',
    'attributes.empty': 'No attributes yet.',
    'attributes.emptyBody': 'Attributes such as Color and Size define product variants.',
    'attributes.col.name': 'Attribute',
    'attributes.col.type': 'Type',
    'attributes.col.values': 'Values',
    'attributes.col.usage': 'Used for',
    'attributes.type.select': 'List',
    'attributes.type.color': 'Colour swatch',
    'attributes.type.text': 'Text',
    'attributes.variantDefining': 'Variants',
    'attributes.filterable': 'Filters',
    'attributes.valueCount': '{count} values',
    'attributes.field.name': 'Name (English)',
    'attributes.field.nameBn': 'Name (Bangla)',
    'attributes.field.slug': 'URL slug',
    'attributes.field.slugHint': 'Used in filter links, e.g. ?color=red. Generated when empty.',
    'attributes.field.type': 'Type',
    'attributes.field.typeHint': 'Changing a colour attribute to another type removes its swatches.',
    'attributes.field.variantDefining': 'Defines product variants (e.g. a red and a blue version)',
    'attributes.field.filterable': 'Offer as a storefront filter',
    'attributes.created': 'Attribute created.',
    'attributes.saved': 'Changes saved.',
    'attributes.delete': 'Delete attribute',
    'attributes.deleteTitle': 'Delete {name}?',
    'attributes.deleteBody': 'The attribute and all its values are removed. This is refused while any product variant uses one of its values.',
    'attributes.deletePrompt': 'Type {name} to confirm',
    'attributes.deleted': 'Attribute deleted.',
    'attributes.values.title': 'Values',
    'attributes.values.hint': 'Shown to shoppers in this order.',
    'attributes.values.empty': 'No values yet. Add the first one below.',
    'attributes.values.saveFirst': 'Save the attribute to add its values.',
    'attributes.values.value': 'Value (English)',
    'attributes.values.valueBn': 'Value (Bangla)',
    'attributes.values.slug': 'Slug',
    'attributes.values.color': 'Swatch colour',
    'attributes.values.colorHex': 'Colour code',
    'attributes.values.add': 'Add value',
    'attributes.values.added': 'Value added.',
    'attributes.values.saved': 'Value saved.',
    'attributes.values.saveRow': 'Save {name}',
    'attributes.values.moveUp': 'Move {name} up',
    'attributes.values.moveDown': 'Move {name} down',
    'attributes.values.delete': 'Delete {name}',
    'attributes.values.deleted': 'Value deleted.',
    'attributes.values.swatch': 'Swatch for {name}',

    'dashboard.title': 'Dashboard',
    'dashboard.welcome': 'Signed in as {name}.',

    'section.comingSoon': 'This section is being built.',
    'section.comingSoonBody': 'Its screens are designed in Figma (page 07) and land in a later phase.',

    'error.title': 'Something went wrong',
    'error.body': 'The page could not load. Your data is safe.',
    'error.retry': 'Try again',
    'error.notFound': 'Page not found',
    'error.notFoundBody': 'That admin page does not exist.',
    'error.backHome': 'Back to dashboard',
    'error.forbidden': 'You do not have access to this page.',
} as const;

export type MessageKey = keyof typeof en;
export type Messages = Record<MessageKey, string>;

