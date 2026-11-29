<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Exceptions\MetaConnectionFailed;
use App\Domain\Inbox\Services\InboxChannelSettings;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use App\Models\Enums\SettingGroup;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * "Also answer Instagram messages" (Integrations › Facebook Page › Instagram, F7): switches the
 * Instagram send driver between `instagram` and `log`. On needs the Page connected AND its
 * Instagram account saved; otherwise {@see MetaConnectionFailed} (`needs_facebook` /
 * `no_instagram_account`, a 409). Audited (`credential_changed`, scope `inbox_instagram`) when it
 * changes. Never marks the channel verified.
 */
final readonly class SetInstagramReplies
{
    public function __construct(private InboxChannelSettings $settings) {}

    public function handle(bool $enabled, ?int $userId): void
    {
        if ($enabled) {
            if (! $this->settings->isSet(InboxChannel::Messenger, 'page_id') || ! $this->settings->isSet(InboxChannel::Messenger, 'page_access_token')) {
                throw new MetaConnectionFailed((string) __('inbox_instagram.needs_facebook'), 'needs_facebook');
            }
            if (! $this->settings->isSet(InboxChannel::Instagram, 'account_id')) {
                throw new MetaConnectionFailed((string) __('inbox_instagram.no_account'), 'no_instagram_account');
            }
        }

        DB::transaction(function () use ($enabled, $userId): void {
            $key = InboxChannelSettings::key(InboxChannel::Instagram, 'driver');
            $before = Setting::query()->whereKey($key)->lockForUpdate()->first()->value ?? $this->settings->fallback(InboxChannel::Instagram, 'driver') ?? 'log';
            $after = $enabled ? 'instagram' : 'log';
            if ($before === $after) {
                return;
            }

            Setting::put($key, $after, SettingGroup::Notification, false, $userId);
            AuditSensitive::query()->create([
                'user_id' => $userId,
                'action' => AuditAction::CredentialChanged,
                'before' => ['scope' => 'inbox_instagram', 'driver' => $before],
                'after' => ['scope' => 'inbox_instagram', 'driver' => $after, 'via' => 'switch'],
            ]);
        });
    }
}
