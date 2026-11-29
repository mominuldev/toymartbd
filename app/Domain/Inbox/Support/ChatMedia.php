<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use App\Domain\Inbox\Enums\InboxChannel;

/**
 * Which channel takes which media (F1b), from each provider's published docs (read 2026-11-29). Images
 * always go as a JPEG copy, which every channel takes. Audio and video:
 *
 *  - WhatsApp Cloud API (developers.facebook.com/docs/whatsapp/cloud-api/reference/media): audio
 *    AAC, AMR, MP3, M4A (`audio/mp4`), Ogg (Opus, mono only); video MP4 or 3GPP; 16 MB each.
 *  - Instagram (…/messenger-platform/instagram/features/send-message): audio aac, m4a, wav, mp4;
 *    video mp4, ogg, avi, mov, webm; 25 MB; images png and jpeg only.
 *  - Messenger: the Send API docs name `image`, `audio`, `video`, `file` attachments sent from a URL but
 *    list no formats (UNVERIFIED — every format we store is let through; a refusal comes back as a
 *    provider error on the message). Up to 25 MB per the saving-assets page.
 *  - Live chat: the visitor's browser plays it; anything we store.
 *  - The web form never receives a reply.
 *
 * A saved reply whose voice note a channel cannot take is "not ready" there: a free answer, welcome,
 * follow-up or broadcast skips that chat, and the composer refuses it, rather than send half a reply.
 */
final class ChatMedia
{
    /** Stored audio types (normalised) → extension. */
    public const array AUDIO = [
        'audio/mp4' => 'm4a',
        'audio/mpeg' => 'mp3',
        'audio/aac' => 'aac',
        'audio/ogg' => 'ogg',
        'audio/webm' => 'webm',
        'audio/wav' => 'wav',
        'audio/amr' => 'amr',
    ];

    /** Stored video types → extension. MP4 only: the one format every channel takes. */
    public const array VIDEO = ['video/mp4' => 'mp4'];

    /** @var array<string, list<string>> */
    private const array AUDIO_BY_CHANNEL = [
        'whatsapp' => ['audio/aac', 'audio/amr', 'audio/mpeg', 'audio/mp4', 'audio/ogg'],
        'instagram' => ['audio/aac', 'audio/mp4', 'audio/wav'],
    ];

    /** Can this channel send a `$type` (image|video|audio) file of `$mime`? */
    public static function accepts(InboxChannel $channel, string $type, string $mime): bool
    {
        if ($channel === InboxChannel::WebForm) {
            return false;
        }
        if ($type === 'image') {
            return true;
        }
        if ($type === 'video') {
            return array_key_exists($mime, self::VIDEO);
        }
        if ($type !== 'audio' || ! array_key_exists($mime, self::AUDIO)) {
            return false;
        }
        $allowed = self::AUDIO_BY_CHANNEL[$channel->value] ?? null;

        return $allowed === null || in_array($mime, $allowed, true);
    }

    /**
     * The stored type for what finfo sniffed, given the kind the staff member chose; null = refused. An
     * audio-only WebM or M4A is often sniffed as `video/*`, so for audio those count as audio.
     */
    public static function normalise(string $kind, string $sniffed): ?string
    {
        $sniffed = strtolower(trim(explode(';', $sniffed)[0]));
        if ($kind === 'video') {
            return in_array($sniffed, ['video/mp4', 'application/mp4'], true) ? 'video/mp4' : null;
        }

        return match ($sniffed) {
            'audio/mp4', 'audio/x-m4a', 'audio/m4a', 'video/mp4', 'application/mp4' => 'audio/mp4',
            'audio/mpeg', 'audio/mp3', 'audio/x-mpeg' => 'audio/mpeg',
            'audio/aac', 'audio/x-aac', 'audio/x-hx-aac-adts' => 'audio/aac',
            'audio/ogg', 'application/ogg', 'audio/opus' => 'audio/ogg',
            'audio/webm', 'video/webm' => 'audio/webm',
            'audio/wav', 'audio/x-wav', 'audio/wave', 'audio/vnd.wave' => 'audio/wav',
            'audio/amr', 'audio/3gpp' => 'audio/amr',
            default => null,
        };
    }

    /**
     * What a chat that shows only text reads for a file message — the thread preview, a live-chat widget
     * that predates F1b, and the message `body`: "🎤 Voice note: {url}".
     */
    public static function fallbackBody(string $type, string $url, string $locale): string
    {
        $line = __('inbox.media.fallback.'.$type, ['url' => $url], $locale);

        return is_string($line) && ! str_starts_with($line, 'inbox.') ? $line : $url;
    }
}
