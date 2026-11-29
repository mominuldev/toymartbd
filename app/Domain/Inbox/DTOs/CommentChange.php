<?php

declare(strict_types=1);

namespace App\Domain\Inbox\DTOs;

use Illuminate\Support\Carbon;

/**
 * One Page `feed` webhook change with `item = comment` (F6), as parsed by
 * {@see \App\Domain\Inbox\Support\FeedCommentParser}. `fromPage`: the Page wrote it itself.
 */
final readonly class CommentChange
{
    /** @param  'add'|'edited'|'remove'  $verb */
    public function __construct(
        public string $verb,
        public string $commentId,
        public string $postId,
        public ?string $parentId,
        public ?string $fromId,
        public ?string $fromName,
        public ?string $message,
        public Carbon $createdAt,
        public ?string $permalink,
        public bool $fromPage,
    ) {}
}
