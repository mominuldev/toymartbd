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
