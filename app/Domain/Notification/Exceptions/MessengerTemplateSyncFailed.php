<?php

declare(strict_types=1);

namespace App\Domain\Notification\Exceptions;

use RuntimeException;

/**
 * "Sync to Messenger" could not reach the Page's templates. Not configured, or Meta refused the
 * Page token (401/403 — e.g. the token lacks `pages_utility_messaging`) → 409: staff reconnect
 * the Page. Meta unreachable → 503. Messages are safe to show: a Graph error, never a token.
 */
final class MessengerTemplateSyncFailed extends RuntimeException
{
    private function __construct(string $message, public readonly bool $configuration)
    {
        parent::__construct($message);
    }

    public static function notConfigured(): self
    {
        return new self((string) __('notifications.messenger_sync_not_configured'), true);
    }

    public static function provider(string $code, bool $configuration = true): self
    {
        return new self((string) __('notifications.messenger_sync_failed', ['code' => $code]), $configuration);
    }
}
