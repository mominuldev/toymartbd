<?php

declare(strict_types=1);

namespace App\Domain\Inbox\DTOs;

use App\Domain\Inbox\Enums\CommentPlatform;
use Illuminate\Support\Carbon;

/**
 * One comment change from a verified webhook: a Page `feed` change with `item = comment` (F6,
 * {@see \App\Domain\Inbox\Support\FeedCommentParser}) or an Instagram `comments` change
 * ({@see \App\Domain\Inbox\Support\InstagramCommentParser}, `platform` instagram). `fromPage`: the
 * Page (or its Instagram account) wrote it itself.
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
        public CommentPlatform $platform = CommentPlatform::Facebook,
    ) {}
}
