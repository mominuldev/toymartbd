<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Drivers;

use App\Domain\Inbox\Contracts\CommentsDriver;
use App\Domain\Inbox\DTOs\CommentPostData;
use App\Domain\Inbox\DTOs\CommentSendResult;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The default locally and in CI (F6): sends nothing and logs one line per call with the operation and
 * the text length — never the comment id's author, the text or a phone (rule 20). It knows no post
 * captions, so posts are linked to a product only by staff ("Fix product").
 */
final readonly class LogCommentsDriver implements CommentsDriver
{
    public function name(): string
    {
        return 'log';
    }

    public function isVerified(): bool
    {
        return false;
    }

    public function post(string $postId): ?CommentPostData
    {
        return null;
    }

    public function replyPublic(string $commentId, string $text): CommentSendResult
    {
        return $this->log('reply_public', mb_strlen($text));
    }

    public function replyPrivate(string $commentId, string $text): CommentSendResult
    {
        return $this->log('reply_private', mb_strlen($text));
    }

    public function setHidden(string $commentId, bool $hidden): CommentSendResult
    {
        return $this->log($hidden ? 'hide' : 'unhide');
    }

    public function delete(string $commentId): CommentSendResult
    {
        return $this->log('delete');
    }

    public function like(string $commentId): CommentSendResult
    {
        return $this->log('like');
    }

    private function log(string $operation, ?int $length = null): CommentSendResult
    {
        Log::info('inbox.comments.log_driver', ['operation' => $operation, 'length' => $length]);

        return CommentSendResult::ok(str_starts_with($operation, 'reply') ? 'log-'.Str::uuid()->toString() : null);
    }
}
