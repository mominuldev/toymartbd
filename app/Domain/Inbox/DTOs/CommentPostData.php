<?php

declare(strict_types=1);

namespace App\Domain\Inbox\DTOs;

/** A Page post as Graph returns it (F6): its caption and permalink, either may be missing. */
final readonly class CommentPostData
{
    public function __construct(
        public ?string $caption,
        public ?string $permalink,
    ) {}
}
