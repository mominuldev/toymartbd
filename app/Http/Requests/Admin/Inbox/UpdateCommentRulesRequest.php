<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Services\CommentRulesSettings;
use App\Http\Requests\ApiFormRequest;
use App\Models\Enums\Permission;

/**
 * `PUT /inbox/comments/settings` — Comment rules (F6), inbox.manage_saved_replies. The whole card is sent.
 * Blocked words: at most 50, each at most 40 characters; matched case-insensitively; blank lines and
 * repeats are dropped.
 *
 * @phpstan-import-type CommentRules from CommentRulesSettings
 */
final class UpdateCommentRulesRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::InboxManageSavedReplies->value) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** A blessing or praise gets a short public thank-you, no private message. */
            'thank_praise' => ['required', 'boolean'],
            /** A comment with a phone number is hidden and the number kept. */
            'hide_phone' => ['required', 'boolean'],
            /** Words you never want under your posts. */
            'blocked_words' => ['present', 'array', 'max:'.CommentRulesSettings::MAX_BLOCKED],
            'blocked_words.*' => ['nullable', 'string', 'max:'.CommentRulesSettings::MAX_WORD_LENGTH],
            /** @var 'hide'|'delete' */
            'blocked_action' => ['required', 'string', 'in:hide,delete'],
            /** @var 'hide'|'flag' Hide for the team, or leave it up and flag it. Never answered automatically. */
            'complaints' => ['required', 'string', 'in:hide,flag'],
            /** Like every normal comment (Facebook only). */
            'like_comments' => ['required', 'boolean'],
        ];
    }

    /** @return CommentRules */
    public function values(): array
    {
        $words = [];
        foreach ((array) $this->input('blocked_words', []) as $word) {
            $word = trim(is_string($word) ? $word : '');
            if ($word !== '' && ! in_array(mb_strtolower($word), array_map('mb_strtolower', $words), true)) {
                $words[] = $word;
            }
        }

        return [
            'thank_praise' => $this->boolean('thank_praise'),
            'hide_phone' => $this->boolean('hide_phone'),
            'blocked_words' => $words,
            'blocked_action' => $this->input('blocked_action') === 'delete' ? 'delete' : 'hide',
            'complaints' => $this->input('complaints') === 'flag' ? 'flag' : 'hide',
            'like_comments' => $this->boolean('like_comments'),
        ];
    }
}
