<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Contracts;

/**
 * A channel that can show the customer "seen" and "typing…" before a reply arrives (the AI
 * auto-reply uses it so an answer never lands instantly). Best effort: a refusal or transport error
 * is swallowed and logged without the recipient (rule 20) — the reply still goes. Called from a
 * queued job, never inside a transaction (rule 4).
 */
interface ShowsTypingIndicator
{
    /**
     * @param  string  $recipient  the thread id (PSID / wa_id)
     * @param  string|null  $replyTo  the provider id of the customer message being answered (WhatsApp needs it)
     */
    public function typing(string $recipient, ?string $replyTo): void;
}
