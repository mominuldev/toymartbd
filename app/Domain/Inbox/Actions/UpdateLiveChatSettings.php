<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Services\AutoReplySettings;
use App\Domain\Inbox\Services\LiveChatSettings;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use Illuminate\Support\Facades\DB;

/**
 * Saves Integrations › Live chat (`PUT /settings/live-chat`, settings.manage_integrations) and
 * audits it like the other inbox channel settings: one `audit_sensitive` row
 * (`credential_changed`, scope `inbox_live_chat`) naming every field that changed, before and after.
 * Nothing secret lives here, so values are recorded as they are.
 *
 * `ai_enabled` is the AI auto-reply's own live-chat switch (`inbox.ai_auto_reply` ›
 * `channels.live_chat`), written here so there is only one switch.
 *
 * @phpstan-import-type LiveChatValues from LiveChatSettings
 */
final readonly class UpdateLiveChatSettings
{
    public function __construct(private LiveChatSettings $settings, private AutoReplySettings $autoReply) {}

    /** @param  LiveChatValues  $values */
    public function handle(array $values, bool $aiEnabled, ?int $userId): void
    {
        DB::transaction(function () use ($values, $aiEnabled, $userId): void {
            $before = $this->settings->all() + ['ai_enabled' => $this->settings->aiEnabled()];

            $this->settings->save($values, $userId);
            $auto = $this->autoReply->all();
            if ($auto['channels']['live_chat'] !== $aiEnabled) {
                $auto['channels']['live_chat'] = $aiEnabled;
                $this->autoReply->save($auto, $userId);
            }

            $after = $this->settings->all() + ['ai_enabled' => $aiEnabled];
            $changedBefore = [];
            $changedAfter = [];
            foreach ($after as $field => $value) {
                if (($before[$field] ?? null) !== $value) {
                    $changedBefore[$field] = $before[$field] ?? null;
                    $changedAfter[$field] = $value;
                }
            }
            if ($changedAfter === []) {
                return;
            }

            AuditSensitive::query()->create([
                'user_id' => $userId,
                'action' => AuditAction::CredentialChanged,
                'before' => ['scope' => 'inbox_live_chat'] + $changedBefore,
                'after' => ['scope' => 'inbox_live_chat'] + $changedAfter,
            ]);
        });
    }
}
