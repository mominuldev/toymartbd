<?php

declare(strict_types=1);

namespace App\Domain\Inbox\DTOs;

/**
 * The outcome of one Graph call on a comment (F6). `not_connected`: no Page token — nothing was sent,
 * and the comment keeps its status (`to_check`).
 */
final readonly class CommentSendResult
{
    private function __construct(
        public bool $ok,
        public ?string $id,
        public ?string $code,
        public bool $notConnected,
    ) {}

    public static function ok(?string $id = null): self
    {
        return new self(true, $id, null, false);
    }

    public static function rejected(string $code): self
    {
        return new self(false, null, mb_substr($code, 0, 191), false);
    }

    public static function notConnected(): self
    {
        return new self(false, null, 'not_connected', true);
    }
}
