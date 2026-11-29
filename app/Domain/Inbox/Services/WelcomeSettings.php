<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Models\SavedReply;
use App\Models\Enums\SettingGroup;
use App\Models\Setting;

/**
 * Inbox › Saved replies › Welcome message (docs/_design/10-inbox-free-replies.md, F3). One `settings`
 * row `inbox.welcome` (group notification, like the other inbox settings; `updated_by` records who).
 * Off until the owner switches it on.
 *
 *  - `enabled` — the switch;
 *  - `new_reply_id` — the shared saved reply sent on a customer's first message ever;
 *  - `returning_reply_id` — the one sent when they write again after a quiet gap; null = the new one;
 *  - `quiet_hours` — how long both sides must have been silent before a customer counts as
 *    returning (24–2160, default 168 = a week);
 *  - `channels` — WhatsApp, Messenger and Instagram (F7, default off). Live chat is never welcomed here: it has its own greeting
 *    (Integrations › Live chat).
 *
 * A chosen reply that is later archived or made private stays stored; the welcome then simply skips
 * ({@see self::usable()}) until another one is chosen.
 *
 * @phpstan-type WelcomeValues array{enabled: bool, new_reply_id: int|null, returning_reply_id: int|null, quiet_hours: int, channels: array{whatsapp: bool, messenger: bool, instagram: bool}}
 */
final class WelcomeSettings
{
    public const string KEY = 'inbox.welcome';

    public const int MIN_QUIET_HOURS = 24;

    public const int MAX_QUIET_HOURS = 2160;

    /** @var list<InboxChannel> */
    public const array CHANNELS = [InboxChannel::WhatsApp, InboxChannel::Messenger, InboxChannel::Instagram];

    public const array DEFAULTS = [
        'enabled' => false,
        'new_reply_id' => null,
        'returning_reply_id' => null,
        'quiet_hours' => 168,
        'channels' => ['whatsapp' => true, 'messenger' => true, 'instagram' => false],
    ];

    /** @return WelcomeValues */
    public function all(): array
    {
        $v = Setting::get(self::KEY);
        $v = is_array($v) ? $v : [];
        $channels = is_array($v['channels'] ?? null) ? $v['channels'] : [];
        $quiet = $v['quiet_hours'] ?? null;

        return [
            'enabled' => ($v['enabled'] ?? false) === true,
            'new_reply_id' => is_int($v['new_reply_id'] ?? null) ? $v['new_reply_id'] : null,
            'returning_reply_id' => is_int($v['returning_reply_id'] ?? null) ? $v['returning_reply_id'] : null,
            'quiet_hours' => is_int($quiet) ? max(self::MIN_QUIET_HOURS, min(self::MAX_QUIET_HOURS, $quiet)) : self::DEFAULTS['quiet_hours'],
            'channels' => [
                'whatsapp' => is_bool($channels['whatsapp'] ?? null) ? $channels['whatsapp'] : true,
                'messenger' => is_bool($channels['messenger'] ?? null) ? $channels['messenger'] : true,
                // F7: off by default.
                'instagram' => ($channels['instagram'] ?? false) === true,
            ],
        ];
    }

    /** Is the welcome on for this channel? Never for live chat or the web form. */
    public function enabledFor(InboxChannel $channel): bool
    {
        $all = $this->all();

        return $all['enabled'] && $all['new_reply_id'] !== null && match ($channel) {
            InboxChannel::WhatsApp => $all['channels']['whatsapp'],
            InboxChannel::Messenger => $all['channels']['messenger'],
            InboxChannel::Instagram => $all['channels']['instagram'],
            default => false,
        };
    }

    /** A saved reply that may be the welcome: shared with the team and not archived. */
    public static function usable(?int $replyId): ?SavedReply
    {
        if ($replyId === null) {
            return null;
        }

        return SavedReply::query()->whereKey($replyId)->whereNull('owner_user_id')->whereNull('archived_at')->first();
    }

    /** @param  WelcomeValues  $values */
    public function save(array $values, ?int $userId): void
    {
        Setting::put(self::KEY, $values, SettingGroup::Notification, false, $userId);
    }
}
