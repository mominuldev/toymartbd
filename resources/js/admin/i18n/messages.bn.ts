/**
 * The Bangla admin catalog (rule 35). Its own module, loaded only when a session uses Bangla
 * (AUDIT F-3): `loadLocale('bn')` in I18nProvider imports it before the first Bangla render.
 * The `Messages` type makes a missing Bangla key a compile error.
 *
 * NEEDS NATIVE-SPEAKER REVIEW: the Bangla strings are system UI copy written during
 * development, not professional translation. Digits stay Western (rule 36).
 */
import type { Messages } from './messages';
import { catalogIoBn } from './messages.catalogIo.bn';
import { inventoryBn } from './messages.inventory.bn';
import { mediaBn, mediaLibraryBn } from './messages.media.bn';
import { mediaPickerBn } from './messages.mediaPicker.bn';
import { notificationsBn } from './messages.notifications.bn';
import { orderComposeBn } from './messages.orderCompose.bn';
import { ordersBn } from './messages.orders.bn';
import { orderDetailBn } from './messages.orderDetail.bn';
import { productsBn } from './messages.products.bn';
import { returnsBn } from './messages.returns.bn';
import { purchasingBn } from './messages.purchasing.bn';
import { reportsBn } from './messages.reports.bn';
import { financeBn } from './messages.finance.bn';
import { capitalBn } from './messages.capital.bn';
import { fulfilmentBn } from './messages.fulfilment.bn';
import { courierReportBn } from './messages.courierReport.bn';
import { courierLocationsBn } from './messages.courierLocations.bn';
import { integrationsBn } from './messages.integrations.bn';
import { couriersBn } from './messages.couriers.bn';
import { riskBn } from './messages.risk.bn';
import { fraudBn } from './messages.fraud.bn';
import { settlementsBn } from './messages.settlements.bn';
import { financePagesBn } from './messages.financePages.bn';
import { seoBn } from './messages.seo.bn';
import { marketingBn } from './messages.marketing.bn';
import { retargetingBn } from './messages.retargeting.bn';
import { contentBn } from './messages.content.bn';
import { contentHomeBn } from './messages.contentHome.bn';
import { contentBuilderBn } from './messages.contentBuilder.bn';
import { blogBn } from './messages.blog.bn';
import { trackingBn } from './messages.tracking.bn';
import { invoicesBn } from './messages.invoices.bn';
import { customersBn } from './messages.customers.bn';
import { customerDetailBn } from './messages.customerDetail.bn';
import { dashboardBn } from './messages.dashboard.bn';
import { analyticsBn } from './messages.analytics.bn';
import { analyticsProductsBn } from './messages.analyticsProducts.bn';
import { analyticsVisitorsBn } from './messages.analyticsVisitors.bn';
import { analyticsMarketingBn } from './messages.analyticsMarketing.bn';
import { analyticsLiveBn } from './messages.analyticsLive.bn';
import { staffBn } from './messages.staff.bn';
import { accountBn } from './messages.account.bn';
import { auditBn } from './messages.audit.bn';
import { integrationsHubBn } from './messages.integrationsHub.bn';
import { storeSettingsBn } from './messages.storeSettings.bn';
import { checkoutSettingsBn } from './messages.checkoutSettings.bn';
import { posBn } from './messages.pos.bn';
import { aiBn } from './messages.ai.bn';
import { aiSettingsBn } from './messages.aiSettings.bn';
import { aiAdvisorBn } from './messages.aiAdvisor.bn';
import { aiCopyBn } from './messages.aiCopy.bn';
import { aiInboxBn } from './messages.aiInbox.bn';
import { aiAutoReplyBn } from './messages.aiAutoReply.bn';
import { liveChatBn } from './messages.liveChat.bn';
import { inboxChannelsBn } from './messages.inboxChannels.bn';
import { paymentGatewaysBn } from './messages.paymentGateways.bn';
import { aiRestockBn } from './messages.aiRestock.bn';
import { printBn } from './messages.print.bn';
import { printInvoiceBn } from './messages.printInvoice.bn';
import { printReceiptBn } from './messages.printReceipt.bn';
import { printLabelsBn } from './messages.printLabels.bn';
import { courierLabelBn } from './messages.courierLabel.bn';
import { inboxBn } from './messages.inbox.bn';
import { savedRepliesBn } from './messages.savedReplies.bn';
import { inboxFollowUpsBn } from './messages.inboxFollowUps.bn';
import { unfinishedBn } from './messages.unfinished.bn';
import { inboxBroadcastsBn } from './messages.inboxBroadcasts.bn';
import { inboxInstagramBn } from './messages.inboxInstagram.bn';
import { inboxMediaBn } from './messages.inboxMedia.bn';
import { inboxLearningBn } from './messages.inboxLearning.bn';
import { inboxAnalyticsBn } from './messages.inboxAnalytics.bn';
import { inboxViewsBn } from './messages.inboxViews.bn';
import { inboxCommentsBn } from './messages.inboxComments.bn';
import { deliverySettingsBn } from './messages.deliverySettings.bn';
import { shipmentsBoardBn } from './messages.shipmentsBoard.bn';
import { bookingQueueBn } from './messages.bookingQueue.bn';
import { loyaltyBn } from './messages.loyalty.bn';

export const bn: Messages = {
    ...productsBn,
    ...mediaBn,
    ...mediaLibraryBn,
    ...mediaPickerBn,
    ...inventoryBn,
    ...purchasingBn,
    ...ordersBn,
    ...orderDetailBn,
    ...orderComposeBn,
    ...notificationsBn,
    ...catalogIoBn,
    ...returnsBn,
    ...reportsBn,
    ...financeBn,
    ...capitalBn,
    ...fulfilmentBn,
    ...courierReportBn,
    ...courierLocationsBn,
    ...integrationsBn,
    ...couriersBn,
    ...riskBn,
    ...fraudBn,
    ...settlementsBn,
    ...financePagesBn,
    ...seoBn,
    ...marketingBn,
    ...retargetingBn,
    ...contentBn,
    ...contentHomeBn,
    ...contentBuilderBn,
    ...blogBn,
    ...trackingBn,
    ...staffBn,
    ...accountBn,
    ...auditBn,
    ...integrationsHubBn,
    ...storeSettingsBn,
    ...checkoutSettingsBn,
    ...posBn,
    ...aiBn,
    ...aiSettingsBn,
    ...aiAdvisorBn,
    ...aiCopyBn,
    ...aiInboxBn,
    ...aiAutoReplyBn,
    ...liveChatBn,
    ...inboxChannelsBn,
    ...paymentGatewaysBn,
    ...aiRestockBn,
    ...printBn,
    ...printInvoiceBn,
    ...printReceiptBn,
    ...printLabelsBn,
    ...courierLabelBn,
    ...inboxBn,
    ...savedRepliesBn,
    ...inboxFollowUpsBn,
    ...unfinishedBn,
    ...inboxBroadcastsBn,
    ...inboxInstagramBn,
    ...inboxMediaBn,
    ...inboxLearningBn,
    ...inboxAnalyticsBn,
    ...inboxViewsBn,
    ...inboxCommentsBn,
    ...deliverySettingsBn,
    ...shipmentsBoardBn,
    ...bookingQueueBn,
    ...loyaltyBn,
    ...invoicesBn,
    ...customersBn,
    ...customerDetailBn,
    ...dashboardBn,
    ...analyticsBn,
    ...analyticsProductsBn,
    ...analyticsVisitorsBn,
    ...analyticsMarketingBn,
    ...analyticsLiveBn,
    'app.name': 'Smart Junior',

    'nav.group.sell': 'বিক্রি',
    'nav.group.catalog': 'ক্যাটালগ',
    'nav.group.deliver': 'ডেলিভারি',
    'nav.group.grow': 'বৃদ্ধি',
    'nav.group.store': 'স্টোর',
    'nav.group.money': 'হিসাব',
    'nav.group.settings': 'সেটিংস',
    'nav.overview': 'সারসংক্ষেপ',
    'nav.inbox': 'ইনবক্স',
    'nav.orders': 'অর্ডার',
    'nav.pos': 'পিওএস',
    'nav.returns': 'রিটার্ন',
    'nav.customers': 'গ্রাহক',
    'nav.products': 'পণ্য',
    'nav.inventory': 'ইনভেন্টরি',
    'nav.inventoryBadge': '{count}টি কম স্টকে',
    'nav.purchasing': 'ক্রয়',
    'nav.shipments': 'শিপমেন্ট',
    'nav.risk': 'জালিয়াতি ও ঝুঁকি',
    'nav.marketing': 'মার্কেটিং',
    'nav.analytics': 'অ্যানালিটিক্স',
    'nav.seo': 'এসইও',
    'nav.store': 'অনলাইন স্টোর',
    'nav.store.pages': 'পাতা',
    'nav.store.navigation': 'নেভিগেশন',
    'nav.store.blog': 'ব্লগ',
    'nav.store.banners': 'ব্যানার',
    'nav.store.testimonials': 'গ্রাহকের মতামত',
    'nav.store.media': 'মিডিয়া লাইব্রেরি',
    'nav.finance': 'ফাইন্যান্স',
    'nav.staff': 'স্টাফ ও ভূমিকা',
    'nav.automations': 'অটোমেশন',
    'nav.integrations': 'ইন্টিগ্রেশন',
    'nav.integrations.all': 'সব ইন্টিগ্রেশন',
    'nav.integrations.messenger': 'ফেসবুক পেজ',
    'nav.integrations.whatsapp': 'হোয়াটসঅ্যাপ',
    'nav.integrations.liveChat': 'লাইভ চ্যাট',
    'nav.settings': 'সেটিংস',
    'nav.primary': 'প্রধান নেভিগেশন',

    'shell.openMenu': 'মেনু খুলুন',
    'shell.closeMenu': 'মেনু বন্ধ করুন',
    'shell.collapse': 'সাইডবার ছোট করুন',
    'shell.expand': 'সাইডবার বড় করুন',
    'branchSwitcher.label': 'কাজের শাখা',
    'branchSwitcher.count': '{count}টি শাখা',
    'branchSwitcher.menu': 'কাজের শাখা',
    'branchSwitcher.manage': 'শাখা পরিচালনা',
    'branchSwitcher.hint': 'এই ডিভাইসে POS, ক্রয়, অ্যাডজাস্টমেন্ট ও স্টক গণনার ডিফল্ট শাখা। অন্য শাখাগুলোও দেখা যায়।',
    'branchSwitcher.type.warehouse': 'গুদাম',
    'branchSwitcher.type.retail': 'খুচরা শাখা',
    'branchSwitcher.type.pickup': 'শুধু পিকআপ',
    'shell.collapseDisabled': 'বড় সাইডবারের জন্য আরও চওড়া স্ক্রিন দরকার',
    'shell.search': 'অর্ডার, পণ্য, ফোন নম্বর খুঁজুন…',
    'shell.timezone': 'ঢাকা · {time}',
    'shell.appearance': 'চেহারা',
    'shell.theme.light': 'লাইট',
    'shell.theme.dark': 'ডার্ক',
    'shell.theme.system': 'সিস্টেম',
    'shell.theme.followsLight': 'আপনার ডিভাইস অনুসরণ করে — এখন লাইট',
    'shell.theme.followsDark': 'আপনার ডিভাইস অনুসরণ করে — এখন ডার্ক',
    'shell.theme.fixedLight': 'ডিভাইস যা-ই ব্যবহার করুক, লাইট থাকে',
    'shell.theme.fixedDark': 'ডিভাইস যা-ই ব্যবহার করুক, ডার্ক থাকে',
    'shell.notifications': 'নোটিফিকেশন',
    'shell.viewSite': 'সাইট দেখুন',
    'shell.viewSiteHint': 'সাইট দেখুন (নতুন ট্যাবে খুলবে)',
    'shell.language': 'ভাষা',
    'shell.signOut': 'সাইন আউট',
    'shell.userMenu': '{name}-এর অ্যাকাউন্ট মেনু',
    'shell.breadcrumb': 'ব্রেডক্রাম্ব',
    'shell.skipToContent': 'মূল অংশে যান',

    'auth.title': 'আবার স্বাগতম',
    'auth.subtitle': 'Smart Junior চালাতে আপনার স্টাফ অ্যাকাউন্টে সাইন ইন করুন।',
    'auth.email': 'ইমেইল',
    'auth.password': 'পাসওয়ার্ড',
    'auth.remember': 'এই ডিভাইসে সাইন ইন রাখুন',
    'auth.submit': 'সাইন ইন',
    'auth.submitting': 'সাইন ইন হচ্ছে…',
    'auth.failed': 'এই তথ্যের সাথে কোনো সক্রিয় স্টাফ অ্যাকাউন্ট মেলেনি।',
    'auth.throttled': 'অনেকবার চেষ্টা হয়েছে। এক মিনিট পরে আবার চেষ্টা করুন।',
    'auth.showPassword': 'পাসওয়ার্ড দেখান',
    'auth.hidePassword': 'পাসওয়ার্ড লুকান',
    'auth.capsLock': 'ক্যাপস লক চালু আছে',
    'auth.forgot': 'ভুলে গেছেন? মালিক বা ম্যানেজারকে রিসেট করতে বলুন।',
    'auth.failedHint': 'ইমেইল ও পাসওয়ার্ড দেখে আবার চেষ্টা করুন।',
    'auth.secure': 'নিরাপদ সাইন ইন। টু-ফ্যাক্টর কোড আসে অথেন্টিকেটর অ্যাপ থেকে — কখনো এসএমএস বা হোয়াটসঅ্যাপে নয়।',
    'auth.tagline.title': 'Smart Junior · টিম ওয়ার্কস্পেস',
    'auth.tagline.body': 'অর্ডার, কুরিয়ার, স্টক আর টাকার হিসাব এক জায়গায়, বাংলা ও English-এ',

    'role.super_admin': 'সুপার অ্যাডমিন',
    'role.manager': 'ম্যানেজার',
    'role.order_operator': 'অর্ডার অপারেটর',
    'role.inventory_staff': 'ইনভেন্টরি স্টাফ',
    'role.accountant': 'হিসাবরক্ষক',
    'role.content_editor': 'কনটেন্ট এডিটর',
    'role.viewer': 'দর্শক',

    'validation.required': 'এই ঘরটি পূরণ করতে হবে।',
    'validation.max': '{max} অক্ষরের মধ্যে লিখুন।',
    'validation.min': 'অন্তত {min} অক্ষর লিখুন।',
    'validation.email': 'সঠিক ইমেইল ঠিকানা দিন।',
    'validation.format': 'এই ফরম্যাটটি সঠিক নয়।',
    'validation.invalid': 'এই মানটি সঠিক নয়।',

    'common.save': 'সংরক্ষণ',
    'common.saving': 'সংরক্ষণ হচ্ছে…',
    'common.cancel': 'বাতিল',
    'common.discard': 'বাদ দিন',
    'common.loadMore': 'আরও দেখুন',
    'common.loading': 'লোড হচ্ছে…',
    'common.optional': 'ঐচ্ছিক',
    'common.search': 'খুঁজুন',
    'common.all': 'সব',
    'common.active': 'সক্রিয়',
    'common.archived': 'আর্কাইভ করা',
    'common.edit': 'সম্পাদনা',
    'common.actions': 'অ্যাকশন',
    'common.close': 'বন্ধ করুন',
    'toast.region': 'বিজ্ঞপ্তি',

    'catalog.tab.products': 'পণ্য',
    'catalog.tab.categories': 'ক্যাটাগরি',
    'catalog.tab.brands': 'ব্র্যান্ড',
    'catalog.productCount': 'পণ্য: {count}টি',
    'brands.title': 'ব্র্যান্ড',
    'catalog.crumb': 'ক্যাটালগ',
    'brands.new': 'নতুন ব্র্যান্ড',
    'brands.edit': 'ব্র্যান্ড সম্পাদনা',
    'brands.searchLabel': 'ব্র্যান্ড খুঁজুন',
    'brands.searchPlaceholder': 'নাম, বাংলা নাম বা স্লাগ',
    'brands.statusFilter': 'অবস্থা',
    'brands.col.name': 'ব্র্যান্ড',
    'brands.col.slug': 'স্লাগ',
    'brands.col.products': 'পণ্য',
    'brands.col.status': 'অবস্থা',
    'brands.col.updated': 'আপডেট',
    'brands.empty': 'কোনো ব্র্যান্ড মেলেনি।',
    'brands.emptyBody': 'অন্যভাবে খুঁজুন, অথবা প্রথম ব্র্যান্ডটি যোগ করুন।',
    'brands.count': '{count}টি দেখানো হচ্ছে',
    'brands.field.name': 'নাম (ইংরেজি)',
    'brands.field.nameBn': 'নাম (বাংলা)',
    'brands.field.nameBnHint': 'বাংলা স্টোরফ্রন্টে দেখানো হবে। খালি রাখলে ইংরেজি নাম দেখাবে।',
    'brands.field.slug': 'ইউআরএল স্লাগ',
    'brands.field.slugHint': 'খালি রাখলে নাম থেকে তৈরি হবে। শুধু ইংরেজি অক্ষর, দুই ভাষাতেই একই।',
    'brands.field.description': 'বিবরণ (ইংরেজি)',
    'brands.field.descriptionBn': 'বিবরণ (বাংলা)',
    'brands.field.active': 'স্টোরফ্রন্টে দেখা যাবে',
    'brands.created': 'ব্র্যান্ড তৈরি হয়েছে।',
    'brands.saved': 'পরিবর্তন সংরক্ষিত হয়েছে।',
    'brands.archive': 'ব্র্যান্ড আর্কাইভ করুন',
    'brands.archiveTitle': '{name} আর্কাইভ করবেন?',
    'brands.archiveBody': 'এটি স্টোরফ্রন্ট ও সক্রিয় তালিকা থেকে সরে যাবে। পণ্যগুলোর সাথে এর সংযোগ থাকবে।',
    'brands.archivePrompt': 'নিশ্চিত করতে {name} লিখুন',
    'brands.archived': 'ব্র্যান্ড আর্কাইভ হয়েছে।',
    'brands.delete': 'স্থায়ীভাবে মুছুন',
    'brands.deleteTitle': '“{name}” স্থায়ীভাবে মুছবেন?',
    'brands.deleteBody': 'ব্র্যান্ডটি, এর পৃষ্ঠা ও সার্চ সেটিংস মুছে যাবে এবং আর ফেরত আনা যাবে না। কোনো পণ্যে আছে এমন ব্র্যান্ড মোছা যায় না; বদলে আর্কাইভ করুন।',
    'brands.deleted': 'ব্র্যান্ড মুছে ফেলা হয়েছে।',
    'brands.backToList': 'সব ব্র্যান্ড',

    'catalog.tab.attributes': 'অ্যাট্রিবিউট',
    'common.moveUp': 'উপরে সরান',
    'common.moveDown': 'নিচে সরান',
    'common.delete': 'মুছুন',
    'common.add': 'যোগ করুন',
    'categories.title': 'ক্যাটাগরি',
    'categories.subtitle': 'এই ট্রি থেকেই স্টোরের মেনু, ফিল্টার আর URL তৈরি হয়।',
    'categories.treeCount': '{top}টি প্রধান · মোট {total}টি',
    'categories.new': 'নতুন ক্যাটাগরি',
    'categories.edit': 'ক্যাটাগরি সম্পাদনা',
    'categories.backToList': 'সব ক্যাটাগরি',
    'categories.empty': 'এখনও কোনো ক্যাটাগরি নেই।',
    'categories.emptyBody': 'স্টোরফ্রন্ট মেনু শুরু করতে প্রথম মূল ক্যাটাগরিটি যোগ করুন।',
    'categories.treeLabel': 'ক্যাটাগরি ট্রি',
    'categories.treeHint': 'প্রতিটি সারির বোতাম দিয়ে ক্রম বদলান, উপরের ক্যাটাগরির ভেতরে নিন বা এক ধাপ বাইরে আনুন। সর্বোচ্চ তিন স্তর।',
    'categories.expand': '{name} খুলুন',
    'categories.collapse': '{name} বন্ধ করুন',
    'categories.moveUp': '{name} উপরে সরান',
    'categories.moveDown': '{name} নিচে সরান',
    'categories.indent': '{name} উপরের ক্যাটাগরির ভেতরে নিন',
    'categories.outdent': '{name} এক ধাপ বাইরে আনুন',
    'categories.moved': '{name} সরানো হয়েছে।',
    'categories.hiddenFromMenu': 'মেনুতে নেই',
    'categories.featured': 'ফিচার্ড',
    'categories.collapseAll': 'সব গুটিয়ে নিন',
    'categories.expandAll': 'সব খুলুন',
    'categories.childCount': '{count}টি সাব-ক্যাটাগরি',
    'categories.field.name': 'নাম (ইংরেজি)',
    'categories.field.nameBn': 'নাম (বাংলা)',
    'categories.field.nameBnHint': 'বাংলা স্টোরফ্রন্ট ও মেনুতে দেখানো হবে।',
    'categories.field.slug': 'ইউআরএল স্লাগ',
    'categories.field.slugHint': 'খালি রাখলে নাম থেকে তৈরি হবে। শুধু ইংরেজি অক্ষর, দুই ভাষাতেই একই।',
    'categories.field.parent': 'মূল ক্যাটাগরি',
    'categories.field.parentNone': 'নেই — সর্বোচ্চ স্তর',
    'categories.field.parentHint': 'ক্যাটাগরি সর্বোচ্চ তিন স্তর পর্যন্ত রাখা যায়।',
    'categories.field.description': 'বিবরণ (ইংরেজি)',
    'categories.field.descriptionBn': 'বিবরণ (বাংলা)',
    'categories.field.tagline': 'ছোট লাইন (ইংরেজি)',
    'categories.field.image': 'ছবি',
    'categories.field.imageHint': 'হোমপেজের গোল ক্যাটাগরি টাইলে দেখাবে। প্রায় 512 px-এর বর্গাকার, স্বচ্ছ PNG বা WebP সবচেয়ে ভালো।',
    'categories.field.pickImage': 'ক্যাটাগরির ছবি বেছে নিন',
    'categories.field.taglineHint': 'হোমপেজের ক্যাটাগরি টাইলের নিচে দেখাবে, যেমন "শেখা ও খেলা"। সর্বোচ্চ 60 অক্ষর।',
    'categories.field.taglineBn': 'ছোট লাইন (বাংলা)',
    'categories.field.icon': 'আইকন',
    'categories.field.iconHint': 'স্টোরফ্রন্ট মেনুতে দেখানো হয়, আর ছবি না থাকলে ক্যাটাগরিতেও।',
    'categories.icon.none': 'আইকন নেই',
    'categories.icon.puzzle-piece': 'পাজল',
    'categories.icon.cube': 'বিল্ডিং ব্লক',
    'categories.icon.car': 'গাড়ি',
    'categories.icon.bicycle': 'সাইকেল',
    'categories.icon.soccer-ball': 'ফুটবল',
    'categories.icon.baby': 'শিশু',
    'categories.icon.smiley': 'হাসিমুখ',
    'categories.icon.person-simple': 'বাচ্চা',
    'categories.icon.palette': 'রঙের প্যালেট',
    'categories.icon.paint-brush': 'রংতুলি',
    'categories.icon.book': 'বই',
    'categories.icon.books': 'অনেক বই',
    'categories.icon.graduation-cap': 'শিক্ষা',
    'categories.icon.gift': 'উপহার',
    'categories.icon.heart': 'হার্ট',
    'categories.icon.star-fill': 'তারা',
    'categories.icon.sparkle': 'ঝিলিক',
    'categories.field.showInMenu': 'স্টোরফ্রন্ট মেনুতে দেখান',
    'categories.field.featured': 'হোম পেজে ফিচার্ড',
    'categories.field.active': 'স্টোরফ্রন্টে দৃশ্যমান',
    'categories.created': 'ক্যাটাগরি তৈরি হয়েছে।',
    'categories.saved': 'পরিবর্তন সংরক্ষিত হয়েছে।',
    'categories.archive': 'ক্যাটাগরি আর্কাইভ করুন',
    'categories.archiveTitle': '{name} আর্কাইভ করবেন?',
    'categories.archiveBody': 'এটি স্টোরফ্রন্ট মেনু ও এর পৃষ্ঠা থেকে সরে যাবে। পণ্যগুলোর সাথে এর সংযোগ থাকবে। আগে সাব-ক্যাটাগরিগুলো আর্কাইভ করুন বা সরান।',
    'categories.archivePrompt': 'নিশ্চিত করতে {name} লিখুন',
    'categories.archived': 'ক্যাটাগরি আর্কাইভ হয়েছে।',
    'categories.delete': 'স্থায়ীভাবে মুছুন',
    'categories.deleteTitle': '“{name}” স্থায়ীভাবে মুছবেন?',
    'categories.deleteBody': 'ক্যাটাগরিটি, এর পৃষ্ঠা ও সার্চ সেটিংস মুছে যাবে এবং আর ফেরত আনা যাবে না। পণ্য, সাব-ক্যাটাগরি বা নিজস্ব ব্যানার আছে এমন ক্যাটাগরি মোছা যায় না; আগে সেগুলো সরান, অথবা বদলে আর্কাইভ করুন।',
    'categories.deleted': 'ক্যাটাগরি মুছে ফেলা হয়েছে।',
    'categories.addChild': '{name}-এর নিচে সাব-ক্যাটাগরি যোগ করুন',
    'categories.parentLine': 'প্যারেন্ট: {name}',
    'categories.topLevel': 'প্রধান স্তর',
    'categories.descriptionTitle': 'বিবরণ',
    'categories.pickTitle': 'একটি ক্যাটাগরি বেছে নিন',
    'categories.pickBody': 'এখানে এডিট করতে ট্রি থেকে একটি বেছে নিন, অথবা নতুন ক্যাটাগরি যোগ করুন।',
    'categories.unsavedTitle': 'সংরক্ষণ না করা পরিবর্তন বাদ দেবেন?',
    'categories.unsavedBody': 'এই ক্যাটাগরিতে আপনার পরিবর্তনগুলো এখনো সংরক্ষণ হয়নি।',
    'categories.discard': 'পরিবর্তন বাদ দিন',
    'categories.keepEditing': 'এডিট চালিয়ে যান',
    'attributes.title': 'অ্যাট্রিবিউট',
    'attributes.new': 'নতুন অ্যাট্রিবিউট',
    'attributes.edit': 'অ্যাট্রিবিউট সম্পাদনা',
    'attributes.backToList': 'সব অ্যাট্রিবিউট',
    'attributes.empty': 'এখনও কোনো অ্যাট্রিবিউট নেই।',
    'attributes.emptyBody': 'রং ও সাইজের মতো অ্যাট্রিবিউট দিয়ে পণ্যের ভ্যারিয়েন্ট তৈরি হয়।',
    'attributes.col.name': 'অ্যাট্রিবিউট',
    'attributes.col.type': 'ধরন',
    'attributes.col.values': 'মান',
    'attributes.col.usage': 'ব্যবহার',
    'attributes.type.select': 'তালিকা',
    'attributes.type.color': 'রঙের নমুনা',
    'attributes.type.text': 'লেখা',
    'attributes.variantDefining': 'ভ্যারিয়েন্ট',
    'attributes.filterable': 'ফিল্টার',
    'attributes.valueCount': '{count}টি মান',
    'attributes.field.name': 'নাম (ইংরেজি)',
    'attributes.field.nameBn': 'নাম (বাংলা)',
    'attributes.field.slug': 'ইউআরএল স্লাগ',
    'attributes.field.slugHint': 'ফিল্টার লিংকে ব্যবহৃত হয়, যেমন ?color=red। খালি রাখলে তৈরি হবে।',
    'attributes.field.type': 'ধরন',
    'attributes.field.typeHint': 'রঙের অ্যাট্রিবিউটকে অন্য ধরনে বদলালে রঙের নমুনাগুলো মুছে যাবে।',
    'attributes.field.variantDefining': 'পণ্যের ভ্যারিয়েন্ট নির্ধারণ করে (যেমন লাল ও নীল সংস্করণ)',
    'attributes.field.filterable': 'স্টোরফ্রন্টে ফিল্টার হিসেবে দেখান',
    'attributes.created': 'অ্যাট্রিবিউট তৈরি হয়েছে।',
    'attributes.saved': 'পরিবর্তন সংরক্ষিত হয়েছে।',
    'attributes.delete': 'অ্যাট্রিবিউট মুছুন',
    'attributes.deleteTitle': '{name} মুছবেন?',
    'attributes.deleteBody': 'অ্যাট্রিবিউট ও এর সব মান মুছে যাবে। কোনো পণ্যের ভ্যারিয়েন্ট এর কোনো মান ব্যবহার করলে মোছা যাবে না।',
    'attributes.deletePrompt': 'নিশ্চিত করতে {name} লিখুন',
    'attributes.deleted': 'অ্যাট্রিবিউট মুছে ফেলা হয়েছে।',
    'attributes.values.title': 'মান',
    'attributes.values.hint': 'ক্রেতারা এই ক্রমে দেখবেন।',
    'attributes.values.empty': 'এখনও কোনো মান নেই। নিচে প্রথমটি যোগ করুন।',
    'attributes.values.saveFirst': 'মান যোগ করতে আগে অ্যাট্রিবিউটটি সংরক্ষণ করুন।',
    'attributes.values.value': 'মান (ইংরেজি)',
    'attributes.values.valueBn': 'মান (বাংলা)',
    'attributes.values.slug': 'স্লাগ',
    'attributes.values.color': 'নমুনার রং',
    'attributes.values.colorHex': 'রঙের কোড',
    'attributes.values.add': 'মান যোগ করুন',
    'attributes.values.added': 'মান যোগ হয়েছে।',
    'attributes.values.saved': 'মান সংরক্ষিত হয়েছে।',
    'attributes.values.saveRow': '{name} সংরক্ষণ করুন',
    'attributes.values.moveUp': '{name} উপরে সরান',
    'attributes.values.moveDown': '{name} নিচে সরান',
    'attributes.values.delete': '{name} মুছুন',
    'attributes.values.deleted': 'মান মুছে ফেলা হয়েছে।',
    'attributes.values.swatch': '{name}-এর রঙের নমুনা',

    'dashboard.title': 'ড্যাশবোর্ড',
    'dashboard.welcome': '{name} হিসেবে সাইন ইন করা আছে।',

    'section.comingSoon': 'এই অংশটি তৈরি হচ্ছে।',
    'section.comingSoonBody': 'এর স্ক্রিনগুলো ফিগমায় ডিজাইন করা আছে (পৃষ্ঠা 07) এবং পরের ধাপে আসবে।',

    'error.title': 'কিছু একটা সমস্যা হয়েছে',
    'error.body': 'পৃষ্ঠাটি লোড হয়নি। আপনার ডেটা নিরাপদ আছে।',
    'error.retry': 'আবার চেষ্টা করুন',
    'error.notFound': 'পৃষ্ঠা পাওয়া যায়নি',
    'error.notFoundBody': 'এই অ্যাডমিন পৃষ্ঠাটি নেই।',
    'error.backHome': 'ড্যাশবোর্ডে ফিরুন',
    'error.forbidden': 'এই পৃষ্ঠায় আপনার অ্যাক্সেস নেই।',
};
