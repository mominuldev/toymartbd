<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Services\FollowUpSettings;

/**
 * Saves Inbox › Follow-ups (F8, `PUT /inbox/follow-ups/settings`, inbox.manage_saved_replies). One
 * settings row; `updated_by` records who. Not written to `audit_sensitive`, like the saved replies and
 * the welcome (docs/_design/10-inbox-free-replies.md §4.4).
 *
 * @phpstan-import-type FollowUpValues from FollowUpSettings
 */
final readonly class UpdateFollowUpSettings
{
    public function __construct(private FollowUpSettings $settings) {}

    /** @param  FollowUpValues  $values */
    public function handle(array $values, ?int $userId): void
    {
        $this->settings->save($values, $userId);
    }
}
