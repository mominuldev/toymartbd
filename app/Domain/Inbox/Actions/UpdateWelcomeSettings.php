<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Services\WelcomeSettings;

/**
 * Saves the welcome message (F3, `PUT /inbox/welcome`, inbox.manage_saved_replies). One settings row;
 * `updated_by` records who. Not written to `audit_sensitive`, like the saved replies themselves
 * (docs/_design/10-inbox-free-replies.md §4.4).
 *
 * @phpstan-import-type WelcomeValues from WelcomeSettings
 */
final readonly class UpdateWelcomeSettings
{
    public function __construct(private WelcomeSettings $settings) {}

    /** @param  WelcomeValues  $values */
    public function handle(array $values, ?int $userId): void
    {
        $this->settings->save($values, $userId);
    }
}
