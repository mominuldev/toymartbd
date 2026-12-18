<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Drivers;

use App\Domain\Inbox\Contracts\CommentsDriver;
use App\Domain\Inbox\DTOs\CommentPostData;
use App\Domain\Inbox\DTOs\CommentSendResult;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Services\InboxChannelSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Instagram comments through the Instagram API with Facebook Login (owner decision 2026-12-18): the
 * Instagram professional account linked to the connected Page, the Messenger channel's Page access token,
 * host `graph.facebook.com` (config `inbox.graph_base_url`). Never Instagram Login / graph.instagram.com.
 * UNVERIFIED: no Instagram account, Page or Meta app exists; tested only against hand-authored fixtures.
 *
 * Endpoints (developers.facebook.com/docs/instagram-platform, read 2026-12-18):
 *
 *  - Media: `GET /{ig-media-id}?fields=caption,permalink` — the IG Media fields `caption` and `permalink`
 *    (not re-read for this change; ASSUMED from the IG Media reference).
 *  - Public reply: `POST /{ig-comment-id}/replies {message}` → `{id}` (comment-moderation guide). The
 *    reply's length limit is not documented (UNVERIFIED); the shared 1,000-character cap applies.
 *  - Private reply: `POST /{ig-account-id}/messages {recipient: {comment_id}, message: {text}}` →
 *    `{recipient_id, message_id}` (private-replies guide: the path is `<APP_USERS_IG_ID>/messages` for
 *    every login type, the Page token on the Facebook Login path). One message per comment, within 7 days
 *    of it ({@see \App\Domain\Inbox\Jobs\RunCommentOperation::privateRefusal()}). Instagram DMs
 *    ({@see InstagramDriver}) post to `/{page-id}/messages` instead; whether the Page-id path also takes a
 *    `comment_id` recipient is UNVERIFIED, so the documented path is used.
 *  - Hide / unhide: `POST /{ig-comment-id} {hide: true|false}` (IG Comment reference › Updating).
 *  - Delete: `DELETE /{ig-comment-id}` — only the owner of the media can delete (IG Comment reference).
 *  - Like: no endpoint exists (the IG Comment reference has only a read-only `like_count`): answered as a
 *    rejection `unsupported_on_instagram`, nothing sent. The rules never queue one for Instagram.
 *  - Permissions (Facebook Login): `instagram_basic`, `instagram_manage_comments`, `pages_read_engagement`
 *    (+ `ads_management`/`ads_read` when the person has a Business Manager role on the Page — not asked
 *    for); private replies also `instagram_manage_messages`. All need Advanced Access (App Review).
 *  - The token goes as a Bearer header, never in a URL that could be logged (as MessengerCommentsDriver).
 *
 * Bound only when the Messenger Page is connected (driver `messenger`) and the Instagram channel is on
 * (driver `instagram`) with a saved account id; otherwise {@see LogCommentsDriver}.
 */
final readonly class InstagramCommentsDriver implements CommentsDriver
{
    public function __construct(private InboxChannelSettings $settings) {}

    public function name(): string
    {
        return 'instagram';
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
            $response = $this->http($token)->get($this->url(rawurlencode($postId)), ['fields' => 'caption,permalink']);
        } catch (ConnectionException) {
            return null;
        }
        if (! $response->successful()) {
            Log::info('inbox.comments.post_refused', ['platform' => 'instagram', 'status' => $response->status()]);

            return null;
        }
        $caption = $response->json('caption');
        $link = $response->json('permalink');

        return new CommentPostData(is_string($caption) ? $caption : null, is_string($link) ? $link : null);
    }

    public function replyPublic(string $commentId, string $text): CommentSendResult
    {
        return $this->call('reply_public', fn (string $token): Response => $this->http($token)
            ->post($this->url(rawurlencode($commentId).'/replies'), ['message' => $text]), 'id');
    }

    public function replyPrivate(string $commentId, string $text): CommentSendResult
    {
        $accountId = $this->settings->get(InboxChannel::Instagram, 'account_id');
        if ($accountId === null) {
            return CommentSendResult::notConnected();
        }

        return $this->call('reply_private', fn (string $token): Response => $this->http($token)
            ->post($this->url(rawurlencode($accountId).'/messages'), ['recipient' => ['comment_id' => $commentId], 'message' => ['text' => $text]]), 'message_id');
    }

    public function setHidden(string $commentId, bool $hidden): CommentSendResult
    {
        return $this->call($hidden ? 'hide' : 'unhide', fn (string $token): Response => $this->http($token)
            ->post($this->url(rawurlencode($commentId)), ['hide' => $hidden]));
    }

    public function delete(string $commentId): CommentSendResult
    {
        return $this->call('delete', fn (string $token): Response => $this->http($token)
            ->delete($this->url(rawurlencode($commentId))));
    }

    public function like(string $commentId): CommentSendResult
    {
        return CommentSendResult::rejected('unsupported_on_instagram');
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
        Log::warning('inbox.comments.refused', ['platform' => 'instagram', 'operation' => $operation, 'status' => $response->status(), 'code' => $code]);
        if ($response->serverError() || $response->status() === 429) {
            throw new RuntimeException("Graph API answered {$response->status()}.");
        }

        return CommentSendResult::rejected('provider_error:'.$code);
    }

    private function http(string $token): PendingRequest
    {
        return Http::withToken($token)->acceptJson()->timeout((int) config('inbox.timeout', 10));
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
