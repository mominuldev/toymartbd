<?php

declare(strict_types=1);

namespace App\Domain\Notification\Contracts;

use App\Domain\Notification\DTOs\MessengerSendResult;
use App\Domain\Notification\DTOs\MessengerTemplateResult;

/**
 * Messenger **utility messages** on the store's Facebook Page (`pages_utility_messaging`):
 * order updates sent from a Page-owned UTILITY template, outside the 24-hour window that
 * Meta's retired post-purchase tags used to cover (docs/_research/meta-messaging-policy-2026.md §1.3).
 *
 * The Page, its token and which chat belongs to which customer live in the Inbox, so the Inbox
 * implements this seam ({@see \App\Domain\Inbox\Services\InboxMessengerUtilityAccount}) and
 * Notification never reads Inbox tables (rule 2, deptrac). Like every gateway: called only from
 * a queued job or a sync Action, never inside a transaction (rule 4); a provider refusal comes
 * back as a result, a transport error or a 5xx/429 is thrown so the caller can retry; no token,
 * PSID or message body is ever logged (rule 20).
 *
 * UNVERIFIED end to end: written from Meta's "Send a utility message" page
 * (developers.facebook.com/docs/messenger-platform/send-messages/utility-messages, read
 * 2026-12-18) and tested against hand-authored fixtures only.
 */
interface MessengerUtilityAccount
{
    /** The Page id and Page token are set and the Inbox's Messenger driver is `messenger` (not `log`). */
    public function canSend(): bool;

    /**
     * The Page-scoped id (PSID) of the customer's linked Messenger chat — the most recently
     * active one, never a chat marked "Not a customer". Null when the customer has none.
     */
    public function recipient(int $customerId): ?string;

    /**
     * `POST /{page-id}/message_templates` with `category: UTILITY` and named parameters.
     *
     * @param  array<string, string>  $examples  parameter name → example value (Meta requires one per parameter)
     */
    public function createTemplate(string $name, string $language, string $body, array $examples): MessengerTemplateResult;

    /** `GET /{page-id}/message_templates?name=…` — the template's current status, or `missing`. */
    public function findTemplate(string $name, string $language): MessengerTemplateResult;

    /**
     * `POST /{page-id}/messages` with `messaging_type: UTILITY` and `message.template`.
     *
     * @param  array<string, string>  $parameters  named parameter → value
     */
    public function sendTemplate(string $psid, string $name, string $language, array $parameters, string $template): MessengerSendResult;
}
