<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Drivers;

use App\Domain\Inbox\Contracts\CommentsDriver;
use App\Domain\Inbox\DTOs\CommentPostData;
use App\Domain\Inbox\DTOs\CommentSendResult;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Services\InboxChannelSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Facebook Page comments through the Graph API, with the Messenger channel's Page id and Page access
 * token (F6). UNVERIFIED: no Facebook Page or Meta app exists (2026-11-29); written from Meta's published
 * docs and tested only against hand-authored fixtures. Every endpoint below is an ASSUMPTION until the
 * first real Page:
 *
 *  - Post: `GET /{post-id}?fields=message,permalink_url` (Graph API reference › Page Post).
 *  - Public reply: `POST /{comment-id}/comments {message}` → `{id}` (reference › Comment › /comments).
 *  - Private reply: `POST /{page-id}/messages {recipient: {comment_id}, message: {text}}` →
 *    `{recipient_id, message_id}` (Messenger Platform › Private Replies). Meta allows ONE private reply
 *    per comment, within 7 days of it; the person must answer before anything else can be sent.
 *  - Hide / unhide: `POST /{comment-id} {is_hidden}`; delete: `DELETE /{comment-id}`; like:
 *    `POST /{comment-id}/likes` (reference › Comment).
 *  - Permissions (docs/_research/meta-messaging-policy-2026.md §3, read 2026-11-29): the `feed` webhook
 *    needs `pages_manage_metadata` + `pages_show_list` and `POST /{page-id}/subscribed_apps?subscribed_fields=feed`;
 *    reply / hide / delete / like need `pages_manage_engagement` (which depends on `pages_read_user_content`)
 *    and a token from a person with the MODERATE (like: CREATE_CONTENT) task; the private reply needs
 *    `pages_messaging` and the MESSAGING task; reading comments `pages_read_engagement`. Meta's comments
 *    guide also names `pages_read_user_engagement`, which appears nowhere else — possibly a documentation
 *    error (UNVERIFIED). All need App Review; none has been requested.
 *  - The token goes as a Bearer header, never in a URL that could be logged (as MessengerDriver).
 */
final readonly class MessengerCommentsDriver implements CommentsDriver
{
    public function __construct(private InboxChannelSettings $settings) {}

    public function name(): string
    {
        return 'messenger';
    }

    public function isVerified(): bool
    {
        return false;
    }

    public function post(string $postId): ?CommentPostData
    {
        $token = $this->token();
        if ($token === null) {
            return null;
        }
        try {
            $response = Http::withToken($token)->acceptJson()->timeout((int) config('inbox.timeout', 10))
                ->get($this->url(rawurlencode($postId)), ['fields' => 'message,permalink_url']);
        } catch (ConnectionException) {
            return null;
        }
        if (! $response->successful()) {
            Log::info('inbox.comments.post_refused', ['status' => $response->status()]);

            return null;
        }
        $caption = $response->json('message');
        $link = $response->json('permalink_url');

        return new CommentPostData(is_string($caption) ? $caption : null, is_string($link) ? $link : null);
    }

    public function replyPublic(string $commentId, string $text): CommentSendResult
    {
        return $this->call('reply_public', fn (string $token): Response => Http::withToken($token)->acceptJson()->timeout((int) config('inbox.timeout', 10))
            ->post($this->url(rawurlencode($commentId).'/comments'), ['message' => $text]), 'id');
    }

    public function replyPrivate(string $commentId, string $text): CommentSendResult
    {
        $pageId = $this->settings->get(InboxChannel::Messenger, 'page_id');
        if ($pageId === null) {
            return CommentSendResult::notConnected();
        }

        return $this->call('reply_private', fn (string $token): Response => Http::withToken($token)->acceptJson()->timeout((int) config('inbox.timeout', 10))
            ->post($this->url(rawurlencode($pageId).'/messages'), ['recipient' => ['comment_id' => $commentId], 'message' => ['text' => $text]]), 'message_id');
    }

    public function setHidden(string $commentId, bool $hidden): CommentSendResult
    {
        return $this->call($hidden ? 'hide' : 'unhide', fn (string $token): Response => Http::withToken($token)->acceptJson()->timeout((int) config('inbox.timeout', 10))
            ->post($this->url(rawurlencode($commentId)), ['is_hidden' => $hidden]));
    }

    public function delete(string $commentId): CommentSendResult
    {
        return $this->call('delete', fn (string $token): Response => Http::withToken($token)->acceptJson()->timeout((int) config('inbox.timeout', 10))
            ->delete($this->url(rawurlencode($commentId))));
    }

    public function like(string $commentId): CommentSendResult
    {
        return $this->call('like', fn (string $token): Response => Http::withToken($token)->acceptJson()->timeout((int) config('inbox.timeout', 10))
            ->post($this->url(rawurlencode($commentId).'/likes')));
    }

    /** @param  callable(string): Response  $send */
    private function call(string $operation, callable $send, ?string $idField = null): CommentSendResult
    {
        $token = $this->token();
        if ($token === null) {
            return CommentSendResult::notConnected();
        }
        try {
            $response = $send($token);
        } catch (ConnectionException) {
            throw new RuntimeException('Graph API unreachable.');
        }

        if ($response->successful()) {
            $id = $idField === null ? null : $response->json($idField);

            return CommentSendResult::ok(is_string($id) ? $id : null);
        }

        $code = $response->json('error.code');
        $code = is_int($code) || is_string($code) ? (string) $code : (string) $response->status();
        Log::warning('inbox.comments.refused', ['operation' => $operation, 'status' => $response->status(), 'code' => $code]);
        if ($response->serverError() || $response->status() === 429) {
            throw new RuntimeException("Graph API answered {$response->status()}.");
        }

        return CommentSendResult::rejected('provider_error:'.$code);
    }

    private function token(): ?string
    {
        return $this->settings->get(InboxChannel::Messenger, 'page_access_token');
    }

    private function url(string $path): string
    {
        return rtrim((string) config('inbox.graph_base_url'), '/').'/'.config('inbox.graph_version').'/'.$path;
    }
}
