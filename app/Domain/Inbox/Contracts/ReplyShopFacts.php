<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Contracts;

/**
 * The shop's own blanks for a saved reply (store name, hotline, published delivery charges), in a
 * customer's language. Implemented outside the Inbox domain ({@see \App\Http\Inbox\SettingsReplyShopFacts}),
 * which reads Store settings › Business, the hotline and the courier rate card — layers Inbox may
 * not import (deptrac). A value the shop has not set is null: the blank stays unfilled, never guessed.
 */
interface ReplyShopFacts
{
    /** @return array<string, string|null> keyed by {@see \App\Domain\Inbox\Enums\ReplyBlank} value (shop group only) */
    public function values(string $locale): array;
}
