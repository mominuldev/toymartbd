<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use App\Domain\Inbox\DTOs\CommentChange;
use App\Domain\Inbox\Enums\CommentPlatform;
use Illuminate\Support\Carbon;

/**
 * Reads the comment changes out of a signature-VERIFIED Instagram webhook body (Instagram comments,
 * owner decision 2026-12-18). Instagram webhooks are signed with the same Meta app secret as the Page's
 * (rule 19, {@see MetaSignature}) — this parser only ever sees bytes that passed that check.
 *
 * Shape per Meta's Instagram Platform › Webhooks › Examples (read 2026-12-18), "Facebook Login for
 * Business" `comments` value:
 *
 *   {"object":"instagram","entry":[{"id":"<ig-account-id>","time":…,"changes":[{"field":"comments","value":{
 *     "from":{"id":"<IGSID>","username":"…"},"comment_id":"…","parent_id":"<comment replied to>",
 *     "text":"…","media":{"id":"<media-id>","media_product_type":"FEED|REELS|…", …}}}]}]}
 *
 * The Instagram Login example names the comment id `id` instead of `comment_id`: both are read. Meta
 * documents no edit or delete event for comments, so every change is an `add` (a re-delivery writes
 * nothing, {@see \App\Domain\Inbox\Actions\IngestComment}). The value carries no comment time: the
 * entry's `time` is used (ASSUMED Unix seconds; milliseconds are accepted too), else now. The
 * `live_comments` field (comments on a live broadcast, which can be answered only while it is live) is
 * ignored. A comment whose `from.id` is the entry's account id or the saved Instagram account id is our
 * own — flagged so it is ignored. Whether `entry.id` is the Instagram account id on the Facebook Login
 * path is ASSUMED from the examples (UNVERIFIED until a real account is connected).
 */
final class InstagramCommentParser
{
    /** @return list<CommentChange> */
    public static function parse(string $rawBody, ?string $accountId = null): array
    {
        $data = json_decode($rawBody, true);
        if (! is_array($data) || ($data['object'] ?? null) !== 'instagram' || ! is_array($data['entry'] ?? null)) {
            return [];
        }

        $changes = [];
        foreach ($data['entry'] as $entry) {
            if (! is_array($entry) || ! is_array($entry['changes'] ?? null)) {
                continue;
            }
            $entryId = self::str($entry['id'] ?? null);
            $at = self::time($entry['time'] ?? null);
            foreach ($entry['changes'] as $change) {
                $value = is_array($change) && ($change['field'] ?? null) === 'comments' && is_array($change['value'] ?? null) ? $change['value'] : null;
                if ($value === null) {
                    continue;
                }
                $commentId = self::str($value['comment_id'] ?? null) ?? self::str($value['id'] ?? null);
                $media = is_array($value['media'] ?? null) ? $value['media'] : [];
                $mediaId = self::str($media['id'] ?? null);
                if ($commentId === null || $mediaId === null) {
                    continue;
                }
                $from = is_array($value['from'] ?? null) ? $value['from'] : [];
                $fromId = self::str($from['id'] ?? null);
                $parent = self::str($value['parent_id'] ?? null);
                $username = self::str($from['username'] ?? null);

                $changes[] = new CommentChange(
                    verb: 'add',
                    commentId: mb_substr($commentId, 0, 191),
                    postId: mb_substr($mediaId, 0, 191),
                    parentId: $parent === null || $parent === $mediaId ? null : mb_substr($parent, 0, 191),
                    fromId: $fromId === null ? null : mb_substr($fromId, 0, 191),
                    fromName: $username === null ? null : mb_substr($username, 0, 191),
                    message: is_string($value['text'] ?? null) ? $value['text'] : null,
                    createdAt: $at,
                    permalink: null, // read later with the media (HandleInboxComment)
                    fromPage: $fromId !== null && ($fromId === $entryId || $fromId === $accountId),
                    platform: CommentPlatform::Instagram,
                );
            }
        }

        return $changes;
    }

    private static function str(mixed $value): ?string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function time(mixed $value): Carbon
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $n = (int) $value;
            if ($n > 1_000_000_000_000 && $n < 10_000_000_000_000) {
                $n = intdiv($n, 1000);
            }
            if ($n > 1_000_000_000 && $n < 10_000_000_000) {
                return Carbon::createFromTimestampUTC($n);
            }
        }

        return now();
    }
}
