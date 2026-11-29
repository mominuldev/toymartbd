<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Models\Enums\SettingGroup;
use App\Models\Setting;

/**
 * Inbox › Comments › Comment rules (F6, docs/_design/10-inbox-free-replies.md §13). One `settings` row
 * `inbox.comments` (group notification, like the other inbox settings; `updated_by` records who). Read
 * with inbox.view, written with inbox.manage_saved_replies. Nothing here costs anything: no AI, ever.
 *
 *  - `thank_praise` — a comment that is only a blessing or praise gets a short public thank-you from a
 *    fixed list ({@see \App\Domain\Inbox\Support\CommentLexicon::THANKS}); no private message;
 *  - `hide_phone` — a comment with a phone number (rule 30) is hidden and the number kept;
 *  - `blocked_words` — at most {@see self::MAX_BLOCKED} words or phrases, case-insensitive; `blocked_action`
 *    hides or deletes the comment;
 *  - `complaints` — `hide` (default: hidden, kept for the team) or `flag` (left up, Needs you). Never
 *    answered automatically;
 *  - `like_comments` — like every normal comment (not blocked, complaining or holding a phone).
 *
 * Answering a question is decided per saved reply ("Answer comments with this — free").
 *
 * @phpstan-type CommentRules array{thank_praise: bool, hide_phone: bool, blocked_words: list<string>, blocked_action: 'hide'|'delete', complaints: 'hide'|'flag', like_comments: bool}
 */
final class CommentRulesSettings
{
    public const string KEY = 'inbox.comments';

    public const int MAX_BLOCKED = 50;

    public const int MAX_WORD_LENGTH = 40;

    /** @return CommentRules */
    public function all(): array
    {
        $v = Setting::get(self::KEY);
        $v = is_array($v) ? $v : [];
        $words = [];
        foreach (is_array($v['blocked_words'] ?? null) ? $v['blocked_words'] : [] as $word) {
            if (is_string($word) && trim($word) !== '') {
                $words[] = $word;
            }
        }

        return [
            'thank_praise' => is_bool($v['thank_praise'] ?? null) ? $v['thank_praise'] : true,
            'hide_phone' => is_bool($v['hide_phone'] ?? null) ? $v['hide_phone'] : true,
            'blocked_words' => array_slice($words, 0, self::MAX_BLOCKED),
            'blocked_action' => ($v['blocked_action'] ?? null) === 'delete' ? 'delete' : 'hide',
            'complaints' => ($v['complaints'] ?? null) === 'flag' ? 'flag' : 'hide',
            'like_comments' => ($v['like_comments'] ?? false) === true,
        ];
    }

    /** @param  CommentRules  $values */
    public function save(array $values, ?int $userId): void
    {
        Setting::put(self::KEY, $values, SettingGroup::Notification, false, $userId);
    }
}
