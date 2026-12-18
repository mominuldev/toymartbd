<?php

declare(strict_types=1);

namespace App\Domain\Notification\Support;

/**
 * Turns a WhatsApp order-update body into the Messenger utility template made from it (owner
 * decision 2026-12-18: Messenger reuses the WhatsApp copy, one set of words to maintain).
 *
 *  - `{order_number}` → `{{order_number}}`: Meta's NAMED parameter format, so every variable in
 *    the body — the hotline included — is a parameter filled at send time, not fixed text.
 *  - WhatsApp's `*bold*` markers are removed: Messenger does not render them.
 *  - The Meta name is the WhatsApp provider name plus the first 10 hex characters of the body's
 *    SHA-256 (`order_placed_3f9a1c07be`). A changed body is a new template on the Page; an
 *    approved one is never edited in place, and a stale row simply stops matching.
 */
final class MessengerTemplateBody
{
    /** Meta's language code per locale. `bn` as on WhatsApp — UNVERIFIED for Messenger templates. */
    public const array LANGUAGES = ['en' => 'en', 'bn' => 'bn'];

    public static function fromWhatsApp(string $whatsAppBody): string
    {
        $text = (string) preg_replace('/\*([^*\n]+)\*/u', '$1', $whatsAppBody);

        return trim((string) preg_replace('/\{([a-z][a-z0-9_]*)\}/', '{{$1}}', $text));
    }

    public static function name(string $providerTemplate, string $body): string
    {
        $base = strtolower((string) preg_replace('/[^a-z0-9_]+/i', '_', $providerTemplate));

        return mb_substr(trim($base, '_'), 0, 100).'_'.substr(hash('sha256', $body), 0, 10);
    }

    /** @return list<string> the named parameters, in order of first appearance */
    public static function parameters(string $body): array
    {
        preg_match_all('/\{\{([a-z][a-z0-9_]*)\}\}/', $body, $matches);

        return array_values(array_unique($matches[1]));
    }
}
