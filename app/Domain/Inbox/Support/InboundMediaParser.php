<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use App\Domain\Inbox\DTOs\InboundMediaRef;

/**
 * Reads the media a customer sent out of a verified webhook body (F1c). Only what the thread can show is
 * kept: photos, videos, voice notes/audio and files. A share, story mention, reel, post, sticker without a
 * URL or an ephemeral photo stays an "unsupported" line as before.
 *
 *  - Messenger (developers.facebook.com/docs/messenger-platform/reference/webhook-events/messages, read
 *    2026-11-29): `message.attachments[] {type, payload {url}}`; types `audio`, `file`, `image` (incl. gif),
 *    `sticker` (`sticker_id`, no url), `video`, `fallback`, `reel`, `ig_reel`, `post`, `ig_post`, … .
 *  - Instagram (…/messenger-platform/instagram/features/webhook): the same shape; types audio, file, image,
 *    share, story_mention, video, ig_reel, reel, ephemeral ("no URL is included for ephemeral media").
 *  - WhatsApp Cloud API (…/whatsapp/webhooks/reference/messages/{image,audio,video,document,sticker}):
 *    `{type, <type>: {id, mime_type, sha256, caption?, filename?, voice?}}` — the media id is fetched later
 *    through Graph with the access token.
 */
final class InboundMediaParser
{
    public const int MAX_PER_MESSAGE = 10;

    /** A longer link is left out: a signed URL cut short never works. */
    private const int MAX_URL = 8000;

    /** Meta's own CDN hosts. A URL elsewhere is never fetched (no SSRF from a webhook body). */
    private const array META_HOSTS = ['fbsbx.com', 'fbcdn.net', 'cdninstagram.com', 'facebook.com', 'instagram.com', 'whatsapp.net'];

    /**
     * @param  array<mixed>  $message  Messenger's or Instagram's `message` object
     * @return list<InboundMediaRef>
     */
    public static function meta(array $message): array
    {
        $refs = [];
        foreach (is_array($message['attachments'] ?? null) ? $message['attachments'] : [] as $attachment) {
            if (! is_array($attachment) || count($refs) >= self::MAX_PER_MESSAGE) {
                continue;
            }
            $type = is_string($attachment['type'] ?? null) ? $attachment['type'] : '';
            $url = is_array($attachment['payload'] ?? null) && is_string($attachment['payload']['url'] ?? null) ? $attachment['payload']['url'] : null;
            if (! in_array($type, InboundMediaRef::TYPES, true) || $url === null || strlen($url) > self::MAX_URL || ! self::isMetaUrl($url)) {
                continue;
            }
            $refs[] = new InboundMediaRef($type, $url);
        }

        return $refs;
    }

    /**
     * @param  array<mixed>  $m  one WhatsApp `messages[]` entry
     * @return list<InboundMediaRef>
     */
    public static function whatsApp(array $m): array
    {
        $type = is_string($m['type'] ?? null) ? $m['type'] : '';
        $ours = match ($type) {
            'image', 'sticker' => 'image',
            'video' => 'video',
            'audio' => 'audio',
            'document' => 'file',
            default => null,
        };
        $media = is_array($m[$type] ?? null) ? $m[$type] : null;
        if ($ours === null || $media === null || ! is_string($media['id'] ?? null) || $media['id'] === '') {
            return [];
        }

        return [new InboundMediaRef(
            $ours,
            mb_substr($media['id'], 0, 191),
            is_string($media['mime_type'] ?? null) ? mb_substr($media['mime_type'], 0, 100) : null,
            is_string($media['filename'] ?? null) ? mb_substr($media['filename'], 0, 191) : null,
            ($media['voice'] ?? false) === true,
        )];
    }

    /**
     * A WhatsApp photo, video or document caption. Never the message's `body`: see InboundMessage::$caption.
     *
     * @param  array<mixed>  $m
     */
    public static function whatsAppCaption(array $m): ?string
    {
        $type = is_string($m['type'] ?? null) ? $m['type'] : '';
        $caption = is_array($m[$type] ?? null) ? ($m[$type]['caption'] ?? null) : null;

        return is_string($caption) && trim($caption) !== '' ? $caption : null;
    }

    /**
     * https on the default port, on one of Meta's hosts. Credentials, backslashes, spaces and control
     * characters are refused: URL parsers disagree about which host such a URL names.
     */
    public static function isMetaUrl(string $url): bool
    {
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1) {
            return false;
        }
        $parts = parse_url($url);
        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass']) || ($parts['port'] ?? 443) !== 443 || ($parts['scheme'] ?? null) !== 'https' || ! is_string($parts['host'] ?? null)) {
            return false;
        }
        $host = strtolower($parts['host']);
        foreach (self::META_HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }
}
