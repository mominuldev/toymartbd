<?php

declare(strict_types=1);

namespace App\Domain\Inbox\DTOs;

/**
 * A saved reply filled in for one conversation: its text messages joined by a blank line (what the
 * composer receives), the product cards that go after it, and the blanks that could not be filled
 * — still written `{key}` in `text`, so staff see what to finish.
 */
final readonly class RenderedSavedReply
{
    /**
     * @param  list<array{product_id: int, name: string, available: bool}>  $products
     * @param  list<string>  $missing
     */
    public function __construct(
        public string $text,
        public array $products,
        public array $missing,
    ) {}

    /** Every blank filled and every product still shareable. */
    public function ready(): bool
    {
        if ($this->missing !== []) {
            return false;
        }
        foreach ($this->products as $product) {
            if (! $product['available']) {
                return false;
            }
        }

        return true;
    }
}
