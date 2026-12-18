<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Contracts;

use App\Domain\Inbox\DTOs\CommentPostData;
use App\Domain\Inbox\DTOs\CommentSendResult;

/**
 * Acts on Facebook Page or Instagram comments (F6; rule 5: a provider is a driver, one per platform —
 * {@see \App\Domain\Inbox\Services\CommentsDrivers}). Called ONLY from queued jobs
 * after commit, never inside a transaction (rule 4). A provider refusal is returned as a rejection, a
 * transport error is thrown so the job retries; a Page that is not connected answers
 * {@see CommentSendResult::notConnected()} and nothing is sent. Never logs a comment's text, a name, a
 * phone or a credential (rule 20). Only Meta's published Graph API — never a scraped endpoint (rule 24a).
 */
interface CommentsDriver
{
    /** Driver key as configured (`log`, `messenger`). */
    public function name(): string;

    /** False until a real Page is connected and a real comment has been seen end to end. */
    public function isVerified(): bool;

    /** The post's caption and link, read once per post. Null when it cannot be read (not connected, refused). */
    public function post(string $postId): ?CommentPostData;

    /** A public reply under the comment. */
    public function replyPublic(string $commentId, string $text): CommentSendResult;

    /** Messenger's one private reply to the person who commented. */
    public function replyPrivate(string $commentId, string $text): CommentSendResult;

    public function setHidden(string $commentId, bool $hidden): CommentSendResult;

    public function delete(string $commentId): CommentSendResult;

    public function like(string $commentId): CommentSendResult;
}
