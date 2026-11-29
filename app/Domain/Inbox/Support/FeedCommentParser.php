<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use App\Domain\Inbox\DTOs\CommentChange;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Reads the comment changes out of a signature-VERIFIED Messenger app webhook body (F6). The Page's
 * `feed` field arrives on the same app webhook as Messenger messages, so it shares their signature
 * check (rule 19, {@see MetaSignature}) — this parser only ever sees bytes that passed it.
 *
 * Shape ASSUMED from Meta's Webhooks reference › Page › `feed` (UNVERIFIED — no Page exists, fixtures
 * are hand-authored):
 *
 *   {"object":"page","entry":[{"id":"<page-id>","time":…,"changes":[{"field":"feed","value":{
 *     "item":"comment","verb":"add|edited|remove","comment_id":"…","post_id":"<page>_<post>",
 *     "parent_id":"<post id, or the comment replied to>","from":{"id":"…","name":"…"},
 *     "message":"…","created_time":1764400000,"post":{"id":"…","permalink_url":"…"}}}]}]}
 *
 * Field list per docs/_research/meta-messaging-policy-2026.md §3.1 (high confidence). Whether `from` is
 * left out for commenters without `pages_read_user_content` Advanced Access is UNVERIFIED: a missing
 * `from` is stored as null (the admin shows "Facebook user") and such a comment can never be mistaken
 * for the Page's own. `created_time` is taken as Unix seconds (an ISO string is accepted too). A change whose `from.id` is the
 * entry's Page id is the Page itself — flagged so it is ignored. Anything else (`item` status, photo,
 * reaction, …) yields nothing.
 */
final class FeedCommentParser
{
    /** @return list<CommentChange> */
    public static function parse(string $rawBody): array
    {
        $data = json_decode($rawBody, true);
        if (! is_array($data) || ($data['object'] ?? null) !== 'page' || ! is_array($data['entry'] ?? null)) {
            return [];
        }

        $changes = [];
        foreach ($data['entry'] as $entry) {
            if (! is_array($entry) || ! is_array($entry['changes'] ?? null)) {
                continue;
            }
            $pageId = is_scalar($entry['id'] ?? null) ? (string) $entry['id'] : null;
            foreach ($entry['changes'] as $change) {
                $value = is_array($change) && ($change['field'] ?? null) === 'feed' && is_array($change['value'] ?? null) ? $change['value'] : null;
                if ($value === null || ($value['item'] ?? null) !== 'comment') {
                    continue;
                }
                $verb = $value['verb'] ?? null;
                $commentId = self::str($value['comment_id'] ?? null);
                $postId = self::str($value['post_id'] ?? null);
                // Meta's verb enum also lists `edit` and `delete`; they are read as `edited` / `remove`.
                $verb = match ($verb) {
                    'add' => 'add',
                    'edited', 'edit' => 'edited',
                    'remove', 'delete' => 'remove',
                    default => null,
                };
                if ($verb === null || $commentId === null || $postId === null) {
                    continue;
                }
                $from = is_array($value['from'] ?? null) ? $value['from'] : [];
                $fromId = self::str($from['id'] ?? null);
                $parent = self::str($value['parent_id'] ?? null);
                $post = is_array($value['post'] ?? null) ? $value['post'] : [];

                $changes[] = new CommentChange(
                    verb: $verb,
                    commentId: mb_substr($commentId, 0, 191),
                    postId: mb_substr($postId, 0, 191),
                    parentId: $parent === null || $parent === $postId ? null : mb_substr($parent, 0, 191),
                    fromId: $fromId === null ? null : mb_substr($fromId, 0, 191),
                    fromName: ($name = self::str($from['name'] ?? null)) === null ? null : mb_substr($name, 0, 191),
                    message: is_string($value['message'] ?? null) ? $value['message'] : null,
                    createdAt: self::time($value['created_time'] ?? null),
                    permalink: ($link = self::str($post['permalink_url'] ?? null)) === null ? null : mb_substr($link, 0, 500),
                    fromPage: $fromId !== null && $pageId !== null && $fromId === $pageId,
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
            $s = (int) $value;
            if ($s > 1_000_000_000 && $s < 10_000_000_000) {
                return Carbon::createFromTimestampUTC($s);
            }
        }
        if (is_string($value) && $value !== '') {
            try {
                return Carbon::parse($value)->utc();
            } catch (Throwable) {
                // fall through
            }
        }

        return now();
    }
}
