<?php

declare(strict_types=1);

namespace App\Domain\Inbox\DTOs;

/**
 * A saved reply filled in for one conversation: its text messages joined by a blank line (what the
 * composer receives), its photos, videos and voice notes (F1b, sent after the text, in order), the
 * product cards that go last, and the blanks that could not be filled — still written `{key}` in
 * `text`, so staff see what to finish. A file is `available` when it still exists and the
 * conversation's channel takes its format ({@see \App\Domain\Inbox\Support\ChatMedia}).
 */
final readonly class RenderedSavedReply
{
    /**
     * @param  list<array{product_id: int, name: string, available: bool}>  $products
     * @param  list<string>  $missing
     * @param  list<array{type: string, media_id: int|null, file_id: int|null, url: string|null, name: string, mime: string|null, duration_ms: int|null, available: bool}>  $attachments
     */
    public function __construct(
        public string $text,
        public array $products,
        public array $missing,
        public array $attachments = [],
    ) {}

    /** Every blank filled, every product still shareable and every file sendable on this channel. */
    public function ready(): bool
    {
        if ($this->missing !== []) {
            return false;
        }
        foreach ($this->attachments as $attachment) {
            if (! $attachment['available']) {
                return false;
            }
        }
        foreach ($this->products as $product) {
            if (! $product['available']) {
                return false;
            }
        }

        return true;
    }

    /** Nothing to send at all. */
    public function isEmpty(): bool
    {
        return trim($this->text) === '' && $this->products === [] && $this->attachments === [];
    }
}
