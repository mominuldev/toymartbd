/**
 * Instagram Direct as an inbox channel (F7; docs/_design/10-inbox-free-replies.md §13), spread into
 * `en` / `bn` in messages.ts.
 *
 * NEEDS NATIVE-SPEAKER REVIEW, like the rest of the Bangla UI copy. Digits stay Western (rule 36).
 */
export const inboxInstagramEn = {
    'inbox.channel.instagram': 'Instagram',

    'inboxInstagram.window.open': 'Instagram 24-hour window open · closes {time}',
    'inboxInstagram.window.humanAgent': 'Instagram human-agent reply · possible until {time}',
    'inboxInstagram.closed.humanOff': 'Instagram allows a reply only within 24 hours of the customer’s last message, and the human-agent tag (up to 7 days) is switched off. Add a note, or wait for the customer to write again.',
    'inboxInstagram.closed.tooOld': 'More than 7 days have passed since the customer’s last message, so Instagram allows no reply. Add a note, or wait for the customer to write again.',
    'inboxInstagram.customer.none': 'Instagram does not share a phone number, so this conversation is not linked to a customer.',

    'inboxInstagram.card.title': 'Instagram',
    'inboxInstagram.card.body': 'Instagram Direct messages come through this Facebook Page — the same sign-in, no separate keys.',
    'inboxInstagram.card.connected': 'Connected as @{username}',
    'inboxInstagram.card.connectedId': 'Connected · account {id}',
    'inboxInstagram.card.notConnected': 'Not connected',
    'inboxInstagram.card.needsFacebook': 'Connect Facebook first',
    'inboxInstagram.card.notConnectedHint': 'Press Reconnect with “Also ask for Instagram permissions” ticked. The Instagram professional account must be linked to this Facebook Page.',
    'inboxInstagram.card.needsFacebookHint': 'Instagram messages reach the inbox through the Facebook Page. Connect the Page first.',
    'inboxInstagram.card.unverified': 'Not verified yet: built from Meta’s documentation, and no Instagram account has been connected.',
    'inboxInstagram.switch': 'Also answer Instagram messages',
    'inboxInstagram.switchHint': 'Off: Instagram messages still arrive in the Inbox, but nothing is sent back.',
    'inboxInstagram.saved.on': 'Instagram replies are on.',
    'inboxInstagram.saved.off': 'Instagram replies are off.',
    'inboxInstagram.webhook': 'Instagram webhook — in the Meta app under Webhooks › Instagram, with the same verify token as the Page',
    'inboxInstagram.check.ok': 'Checked {when}: Meta answered for {name}.',
    'inboxInstagram.reason.no_instagram_account': 'the Facebook Page has no Instagram professional account linked to it.',
    'inboxInstagram.reason.account_changed': 'the Facebook Page is now linked to a different Instagram account. Press Reconnect.',

    'inboxInstagram.ask': 'Also ask for Instagram permissions',
    'inboxInstagram.askHint': '— untick if there is no Instagram account; asking later costs a second sign-in',

    'inboxInstagram.toggle': 'Instagram',
    'inboxInstagram.toggleHint': 'Off until you switch it on.',
} as const;

export const inboxInstagramBn: Record<keyof typeof inboxInstagramEn, string> = {
    'inbox.channel.instagram': 'Instagram',

    'inboxInstagram.window.open': 'Instagram 24 ঘণ্টার উইন্ডো খোলা · বন্ধ হবে {time}',
    'inboxInstagram.window.humanAgent': 'Instagram হিউম্যান-এজেন্ট উত্তর · {time} পর্যন্ত পাঠানো যাবে',
    'inboxInstagram.closed.humanOff': 'Instagram-এ কাস্টমারের শেষ মেসেজের 24 ঘণ্টার মধ্যে উত্তর দেওয়া যায়, আর হিউম্যান-এজেন্ট ট্যাগ (7 দিন পর্যন্ত) বন্ধ আছে। নোট লিখুন, বা কাস্টমার আবার লেখা পর্যন্ত অপেক্ষা করুন।',
    'inboxInstagram.closed.tooOld': 'কাস্টমারের শেষ মেসেজের পর 7 দিনের বেশি পেরিয়ে গেছে, তাই Instagram-এ আর উত্তর দেওয়া যায় না। নোট লিখুন, বা কাস্টমার আবার লেখা পর্যন্ত অপেক্ষা করুন।',
    'inboxInstagram.customer.none': 'Instagram ফোন নম্বর দেয় না, তাই এই কথোপকথন কোনো কাস্টমারের সাথে যুক্ত নয়।',

    'inboxInstagram.card.title': 'Instagram',
    'inboxInstagram.card.body': 'Instagram Direct-এর মেসেজ এই Facebook পেজের মাধ্যমেই আসে — একই সাইন-ইন, আলাদা কোনো কী লাগে না।',
    'inboxInstagram.card.connected': '@{username} হিসেবে যুক্ত',
    'inboxInstagram.card.connectedId': 'যুক্ত · অ্যাকাউন্ট {id}',
    'inboxInstagram.card.notConnected': 'যুক্ত নয়',
    'inboxInstagram.card.needsFacebook': 'আগে Facebook যুক্ত করুন',
    'inboxInstagram.card.notConnectedHint': '“Instagram-এর অনুমতিও চাই” টিক দিয়ে আবার যুক্ত করুন। Instagram প্রফেশনাল অ্যাকাউন্টটি এই Facebook পেজের সাথে যুক্ত থাকতে হবে।',
    'inboxInstagram.card.needsFacebookHint': 'Instagram-এর মেসেজ Facebook পেজের মাধ্যমে ইনবক্সে আসে। আগে পেজটি যুক্ত করুন।',
    'inboxInstagram.card.unverified': 'এখনো যাচাই হয়নি: Meta-র ডকুমেন্টেশন দেখে বানানো, কোনো Instagram অ্যাকাউন্ট এখনো যুক্ত হয়নি।',
    'inboxInstagram.switch': 'Instagram-এর মেসেজেরও উত্তর দিন',
    'inboxInstagram.switchHint': 'বন্ধ থাকলে: Instagram-এর মেসেজ ইনবক্সে আসবে, কিন্তু কোনো উত্তর যাবে না।',
    'inboxInstagram.saved.on': 'Instagram-এ উত্তর চালু হয়েছে।',
    'inboxInstagram.saved.off': 'Instagram-এ উত্তর বন্ধ হয়েছে।',
    'inboxInstagram.webhook': 'Instagram ওয়েবহুক — Meta অ্যাপের Webhooks › Instagram-এ, পেজের একই ভেরিফাই টোকেন দিয়ে',
    'inboxInstagram.check.ok': '{when} পরীক্ষা: Meta {name}-এর হয়ে উত্তর দিয়েছে।',
    'inboxInstagram.reason.no_instagram_account': 'Facebook পেজের সাথে কোনো Instagram প্রফেশনাল অ্যাকাউন্ট যুক্ত নেই।',
    'inboxInstagram.reason.account_changed': 'Facebook পেজ এখন অন্য একটি Instagram অ্যাকাউন্টের সাথে যুক্ত। আবার যুক্ত করুন চাপুন।',

    'inboxInstagram.ask': 'Instagram-এর অনুমতিও চাই',
    'inboxInstagram.askHint': '— Instagram অ্যাকাউন্ট না থাকলে টিক তুলে দিন; পরে চাইলে আবার সাইন-ইন করতে হবে',

    'inboxInstagram.toggle': 'Instagram',
    'inboxInstagram.toggleHint': 'আপনি চালু না করা পর্যন্ত বন্ধ থাকবে।',
};
