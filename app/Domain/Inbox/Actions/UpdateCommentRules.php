<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Services\CommentRulesSettings;

/**
 * Saves Inbox › Comments › Comment rules (F6, `PUT /inbox/comments/settings`, inbox.manage_saved_replies).
 * One settings row; `updated_by` records who. Not audited, like saved replies and the welcome.
 *
 * @phpstan-import-type CommentRules from CommentRulesSettings
 */
final readonly class UpdateCommentRules
{
    public function __construct(private CommentRulesSettings $settings) {}

    /** @param  CommentRules  $values */
    public function handle(array $values, ?int $userId): void
    {
        $this->settings->save($values, $userId);
    }
}
