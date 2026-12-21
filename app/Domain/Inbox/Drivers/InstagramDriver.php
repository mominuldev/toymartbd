<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Drivers;

use App\Domain\Inbox\Contracts\FetchesInboundMedia;
use App\Domain\Inbox\Contracts\InboxChannelDriver;
use App\Domain\Inbox\Contracts\ReceivesWebhooks;
use App\Domain\Inbox\Contracts\ShowsTypingIndicator;
use App\Domain\Inbox\DTOs\InboundMessage;
use App\Domain\Inbox\DTOs\OutboundMessage;
use App\Domain\Inbox\DTOs\SendResult;
use App\Domain\Inbox\DTOs\StatusUpdate;
use App\Domain\Inbox\DTOs\WatermarkUpdate;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Services\InboxChannelSettings;
use App\Domain\Inbox\Support\InboundMediaParser;
use App\Domain\Inbox\Support\MetaMediaDownload;
use App\Domain\Inbox\Support\MetaSignature;
use App\Domain\Inbox\Support\SendTransport;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Instagram Direct through Meta's Messenger API for Instagram (F7) — UNVERIFIED: no Instagram
 * account, Facebook Page or Meta app exists (2026-11-29). Written from Meta's published docs
 * (read 2026-11-29) and tested only against hand-authored fixtures, like {@see MessengerDriver}.
 *
 *  - The channel rides on the connected Facebook Page: the Page id and Page access token, the
 *    Meta app secret (signature) and verify token (handshake) are all Messenger's. Only the
 *    Instagram account id and @username are Instagram's own (`inbox.instagram.*`).
 *  - Webhooks (developers.facebook.com/documentation/business-messaging/instagram-messaging/webhooks):
 *    `object: instagram`, `entry[].messaging[]` with sender.id (IGSID), recipient.id (the
 *    Instagram account), timestamp, `message {mid, text}`; `attachments[]` (type + payload.url),
 *    `is_echo` (our own sends), `is_deleted` (the customer unsent it), `is_unsupported`; a seen
 *    receipt is `read {mid}`. The signature header is NOT named on that page: ASSUMED to be
 *    the same X-Hub-Signature-256 over the raw body with the app secret as every Graph webhook.
 *    Timestamps ASSUMED milliseconds (13-digit examples).
 *  - Echoes are ignored; an unsent (deleted) message is ignored — the original stays in the
 *    thread (we keep what the customer wrote; nothing is shown as deleted yet). Attachments and
 *    unsupported media are recorded as an unsupported message, like Messenger.
 *  - Send (…/instagram-messaging/features/send-message): POST /{page-id}/messages with
 *    `{recipient: {id: IGSID}, message: {text}}`, answer `{recipient_id, message_id}`, "Message
 *    text must be UTF-8 and be 1,000 bytes or less" — longer text goes as several messages split
 *    on whitespace. Meta's samples put the token in the query; we send it as a Bearer header (the
 *    same ASSUMPTION as Messenger). `messaging_type: RESPONSE` (or `UPDATE` for a proactive
 *    follow-up / broadcast, F0) is sent as on Messenger; the Instagram samples omit it (ASSUMED accepted).
 *  - HUMAN_AGENT: docs/features-reference/human-agent says the tag lets a person reply "on
 *    Instagram/Messenger manually outside the 24-hour standard messaging window" for 7 days,
 *    after App Review and business verification (confirmed again by F0,
 *    docs/_research/meta-messaging-policy-2026.md). It follows the same human-agent switch as
 *    Messenger (one Meta app, one feature review). The Instagram send page itself does not
 *    mention tags: UNVERIFIED until a real tagged send succeeds.
 *  - Typing (…/features/sender-actions; available on Instagram since 2025-09-23 per F0): `{recipient, sender_action: mark_seen | typing_on}` on
 *    the same endpoint, one action per request.
 */
final readonly class InstagramDriver implements FetchesInboundMedia, InboxChannelDriver, ReceivesWebhooks, ShowsTypingIndicator
{
    public function __construct(private InboxChannelSettings $settings) {}

    public function channel(): InboxChannel
    {
        return InboxChannel::Instagram;
    }

    public function name(): string
    {
        return 'instagram';
    }

    public function isVerified(): bool
    {
        return false;
    }

    public function verifySubscription(?string $mode, ?string $verifyToken, ?string $challenge): ?string
    {
        return MetaSignature::handshake($mode, $verifyToken, $this->settings->get(InboxChannel::Messenger, 'verify_token'), $challenge);
    }

    public function verifySignature(array $headers, string $rawBody): bool
    {
        return MetaSignature::verify($headers, $rawBody, $this->settings->get(InboxChannel::Messenger, 'app_secret'));
    }

    /** @return list<InboundMessage|StatusUpdate|WatermarkUpdate> */
    public function parse(string $rawBody): array
    {
        $data = json_decode($rawBody, true);
        if (! is_array($data) || ($data['object'] ?? null) !== 'instagram' || ! is_array($data['entry'] ?? null)) {
            return [];
        }

        $events = [];
        foreach ($data['entry'] as $entry) {
            foreach ((is_array($entry) && is_array($entry['messaging'] ?? null)) ? $entry['messaging'] : [] as $event) {
                if (! is_array($event)) {
                    continue;
                }
                $sender = is_array($event['sender'] ?? null) && is_string($event['sender']['id'] ?? null) ? $event['sender']['id'] : null;
                if ($sender === null) {
                    continue;
                }

                $message = $event['message'] ?? null;
                if (is_array($message) && is_string($message['mid'] ?? null)
                    && ($message['is_echo'] ?? false) !== true
                    && ($message['is_deleted'] ?? false) !== true) {
                    $text = is_string($message['text'] ?? null) && $message['text'] !== '' ? $message['text'] : null;
                    $events[] = new InboundMessage(
                        threadId: mb_substr($sender, 0, 191),
                        providerMessageId: mb_substr($message['mid'], 0, 191),
                        body: $text,
                        sentAt: self::ms($event['timestamp'] ?? null),
                        unsupportedType: $text === null ? self::unsupported($message) : null,
                        media: InboundMediaParser::meta($message),
                    );
                }

                // A seen receipt names the last message seen: everything we sent up to then is read.
                $read = $event['read'] ?? null;
                if (is_array($read)) {
                    $events[] = new WatermarkUpdate($sender, DeliveryStatus::Read, self::ms($event['timestamp'] ?? null));
                }
            }
        }

        return $events;
    }

    public function send(OutboundMessage $message): SendResult
    {
        [$url, $token] = $this->endpoint();
        if ($url === null || $token === null) {
            return SendResult::rejected('not_configured', 'Instagram needs the connected Facebook Page and its Instagram account.');
        }

        $type = $message->tag === null
            ? ['messaging_type' => $message->messagingType === 'UPDATE' ? 'UPDATE' : 'RESPONSE']
            : ['messaging_type' => 'MESSAGE_TAG', 'tag' => $message->tag];
        if ($message->attachment !== null) {
            // F1b: one attachment from its public URL, the same `message.attachment` as Messenger. Instagram's
            // send-message page shows the URL form for images only; audio (aac, m4a, wav, mp4) and video (mp4, ogg,
            // avi, mov, webm), 25 MB, are listed but sending them by URL is UNVERIFIED. Images: png/jpeg only.
            try {
                $response = Http::withToken($token)
                    ->acceptJson()
                    ->timeout((int) config('inbox.timeout', 10))
                    ->post($url, ['recipient' => ['id' => $message->recipient], ...$type, 'message' => ['attachment' => ['type' => $message->attachment->type, 'payload' => ['url' => $message->attachment->url]]]]);
            } catch (ConnectionException $e) {
                throw SendTransport::failure($e, 'Instagram Send API');
            }
            $result = $this->result($response, $message->messageId, false);

            return $result instanceof SendResult ? $result : SendResult::accepted($result);
        }

        $firstId = null;
        foreach (self::chunks($message->body, (int) config('inbox.instagram.max_text_bytes', 1000)) as $i => $chunk) {
            try {
                $response = Http::withToken($token)
                    ->acceptJson()
                    ->timeout((int) config('inbox.timeout', 10))
                    ->post($url, ['recipient' => ['id' => $message->recipient], ...$type, 'message' => ['text' => $chunk]]);
            } catch (ConnectionException $e) {
                if ($firstId !== null) {
                    // Part of the reply is out: a retry would send it twice. Keep what went.
                    Log::warning('inbox.instagram.send_partial', ['message_id' => $message->messageId, 'part' => $i + 1]);

                    return SendResult::accepted($firstId);
                }

                throw SendTransport::failure($e, 'Instagram Send API');
            }

            $result = $this->result($response, $message->messageId, $firstId !== null);
            if ($result instanceof SendResult) {
                return $firstId !== null ? SendResult::accepted($firstId) : $result;
            }
            $firstId ??= $result;
        }

        return $firstId !== null ? SendResult::accepted($firstId) : SendResult::rejected('provider_error', 'Nothing to send.');
    }

    public function typing(string $recipient, ?string $replyTo): void
    {
        [$url, $token] = $this->endpoint();
        if ($url === null || $token === null) {
            return;
        }

        foreach (['mark_seen', 'typing_on'] as $action) {
            try {
                $response = Http::withToken($token)->acceptJson()->timeout(5)->post($url, ['recipient' => ['id' => $recipient], 'sender_action' => $action]);
                if (! $response->successful()) {
                    Log::info('inbox.instagram.typing_refused', ['action' => $action, 'status' => $response->status()]);
                }
            } catch (ConnectionException) {
                Log::info('inbox.instagram.typing_unreachable', ['action' => $action]);
            }
        }
    }

    /**
     * Text in pieces of at most `$maxBytes` UTF-8 bytes, split on whitespace where possible (a
     * single over-long word is cut on a character boundary, never inside a Bangla character).
     *
     * @return list<string>
     */
    public static function chunks(string $text, int $maxBytes): array
    {
        $text = trim($text);
        if (strlen($text) <= $maxBytes) {
            return $text === '' ? [] : [$text];
        }

        $chunks = [];
        $current = '';
        foreach (preg_split('/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $piece) {
            if (strlen($current.$piece) <= $maxBytes) {
                $current .= $piece;

                continue;
            }
            if (trim($current) !== '') {
                $chunks[] = trim($current);
            }
            $current = trim($piece) === '' ? '' : $piece;
            while (strlen($current) > $maxBytes) {
                $cut = mb_strcut($current, 0, $maxBytes, 'UTF-8');
                $chunks[] = $cut;
                $current = substr($current, strlen($cut));
            }
        }
        if (trim($current) !== '') {
            $chunks[] = trim($current);
        }

        return $chunks;
    }

    /** @return array{0: ?string, 1: ?string} the Send API URL and the Page token, or nulls */
    private function endpoint(): array
    {
        $pageId = $this->settings->get(InboxChannel::Messenger, 'page_id');
        $token = $this->settings->get(InboxChannel::Messenger, 'page_access_token');
        if ($pageId === null || $token === null || ! $this->settings->isSet(InboxChannel::Instagram, 'account_id')) {
            return [null, null];
        }

        return [rtrim((string) config('inbox.graph_base_url'), '/').'/'.config('inbox.graph_version').'/'.rawurlencode($pageId).'/messages', $token];
    }

    /** The message id on success, otherwise the rejection (a transport-level failure throws). */
    private function result(Response $response, int $messageId, bool $partial): string|SendResult
    {
        if ($response->successful()) {
            $id = $response->json('message_id');

            return is_string($id) && $id !== '' ? $id : SendResult::rejected('provider_error', 'Accepted without a message id.');
        }

        $code = $response->json('error.code');
        $code = is_int($code) || is_string($code) ? (string) $code : (string) $response->status();
        Log::warning('inbox.instagram.send_rejected', ['message_id' => $messageId, 'status' => $response->status(), 'code' => $code]);

        if (! $partial && ($response->serverError() || $response->status() === 429)) {
            throw new RuntimeException("Instagram Send API answered {$response->status()}.");
        }

        $title = $response->json('error.message');

        return SendResult::rejected('provider_error:'.$code, is_string($title) ? $title : 'Instagram refused the message.');
    }

    /** @param  array<mixed>  $message */
    private static function unsupported(array $message): string
    {
        if (($message['is_unsupported'] ?? false) === true) {
            return 'unsupported';
        }
        $first = is_array($message['attachments'] ?? null) ? ($message['attachments'][0] ?? null) : null;
        if (is_array($first) && is_string($first['type'] ?? null) && preg_match('/^[a-z_]{1,32}$/', $first['type']) === 1) {
            return $first['type'];
        }

        return is_array($message['attachments'] ?? null) ? 'attachment' : 'unknown';
    }

    private static function ms(mixed $value): Carbon
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value)) || is_float($value)) {
            $ms = (int) $value;
            if ($ms > 1_000_000_000_000 && $ms < 10_000_000_000_000) {
                return Carbon::createFromTimestampMsUTC($ms);
            }
        }

        return now();
    }

    /** F1c: the attachment's CDN URL needs no token. How long Meta keeps it valid is not published (UNVERIFIED). */
    public function fetchMedia(string $source, int $maxBytes): string
    {
        return MetaMediaDownload::get($source, null, $maxBytes);
    }
}
