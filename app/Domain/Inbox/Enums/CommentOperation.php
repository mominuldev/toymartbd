<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/** One Graph call on one comment, run by {@see \App\Domain\Inbox\Jobs\RunCommentOperation} after commit (rule 4). */
enum CommentOperation: string
{
    case ReplyPublic = 'reply_public';
    case ReplyPrivate = 'reply_private';
    case Hide = 'hide';
    case Unhide = 'unhide';
    case Delete = 'delete';
    case Like = 'like';
}
