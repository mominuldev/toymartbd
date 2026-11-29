<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Inbox\Enums\FollowUpTemperature;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Models\SavedReply;
use App\Models\Enums\SettingGroup;
use App\Models\Setting;

/**
 * Inbox › Follow-ups (docs/_design/10-inbox-free-replies.md, F8). One `settings` row `inbox.follow_ups`
 * (group notification, like the welcome). Off until the owner switches it on.
 *
 *  - `enabled` — the switch;
 *  - `hot` — `enabled`, `first_reply_id` (at 3 h), `second_reply_id` (at 20 h; null = only one reminder);
 *  - `warm` — `enabled`, `reply_id` (at 20 h);
 *  - `channels` — WhatsApp and Messenger (the channels with Meta's 24-hour window). Never live chat.
 *
 * Every reply must be a shared, non-archived saved reply. One archived since stays stored; the reminder
 * is then skipped as `reply_not_ready`.
 *
 * @phpstan-type FollowUpValues array{enabled: bool, hot: array{enabled: bool, first_reply_id: int|null, second_reply_id: int|null}, warm: array{enabled: bool, reply_id: int|null}, channels: array{whatsapp: bool, messenger: bool, instagram: bool}}
 */
final class FollowUpSettings
{
    public const string KEY = 'inbox.follow_ups';

    /** @var list<InboxChannel> */
    public const array CHANNELS = [InboxChannel::WhatsApp, InboxChannel::Messenger, InboxChannel::Instagram];

    public const array DEFAULTS = [
        'enabled' => false,
        'hot' => ['enabled' => true, 'first_reply_id' => null, 'second_reply_id' => null],
        'warm' => ['enabled' => true, 'reply_id' => null],
        'channels' => ['whatsapp' => true, 'messenger' => true, 'instagram' => false],
    ];

    /** @return FollowUpValues */
    public function all(): array
    {
        $v = Setting::get(self::KEY);
        $v = is_array($v) ? $v : [];
        $hot = is_array($v['hot'] ?? null) ? $v['hot'] : [];
        $warm = is_array($v['warm'] ?? null) ? $v['warm'] : [];
        $channels = is_array($v['channels'] ?? null) ? $v['channels'] : [];
        $id = static fn (mixed $x): ?int => is_int($x) ? $x : null;
        $bool = static fn (mixed $x, bool $default): bool => is_bool($x) ? $x : $default;

        return [
            'enabled' => ($v['enabled'] ?? false) === true,
            'hot' => [
                'enabled' => $bool($hot['enabled'] ?? null, true),
                'first_reply_id' => $id($hot['first_reply_id'] ?? null),
                'second_reply_id' => $id($hot['second_reply_id'] ?? null),
            ],
            'warm' => [
                'enabled' => $bool($warm['enabled'] ?? null, true),
                'reply_id' => $id($warm['reply_id'] ?? null),
            ],
            'channels' => [
                'whatsapp' => $bool($channels['whatsapp'] ?? null, true),
                'messenger' => $bool($channels['messenger'] ?? null, true),
                // F7: off by default.
                'instagram' => $bool($channels['instagram'] ?? null, false),
            ],
        ];
    }

    public function enabled(): bool
    {
        return $this->all()['enabled'];
    }

    /** Is the channel switched on? Never live chat or the web form (no 24-hour window to work in). */
    public function channelOn(InboxChannel $channel): bool
    {
        $all = $this->all();

        return match ($channel) {
            InboxChannel::WhatsApp => $all['channels']['whatsapp'],
            InboxChannel::Messenger => $all['channels']['messenger'],
            InboxChannel::Instagram => $all['channels']['instagram'],
            default => false,
        };
    }

    /** @return list<InboxChannel> the channels to watch now (none while off) */
    public function watchedChannels(): array
    {
        if (! $this->enabled()) {
            return [];
        }

        return array_values(array_filter(self::CHANNELS, fn (InboxChannel $c): bool => $this->channelOn($c)));
    }

    public function temperatureOn(FollowUpTemperature $temperature): bool
    {
        $all = $this->all();

        return match ($temperature) {
            FollowUpTemperature::Hot => $all['hot']['enabled'],
            FollowUpTemperature::Warm => $all['warm']['enabled'],
            FollowUpTemperature::None => false,
        };
    }

    /** The stored reply id for reminder `$step` (1-based) of this temperature; null when there is none. */
    public function replyIdFor(FollowUpTemperature $temperature, int $step): ?int
    {
        $all = $this->all();

        return match (true) {
            $temperature === FollowUpTemperature::Hot && $step === 1 => $all['hot']['first_reply_id'],
            $temperature === FollowUpTemperature::Hot && $step === 2 => $all['hot']['second_reply_id'],
            $temperature === FollowUpTemperature::Warm && $step === 1 => $all['warm']['reply_id'],
            default => null,
        };
    }

    /** How many reminders this temperature plans: hot 1–2 (the second only when chosen), warm 1. */
    public function stepsFor(FollowUpTemperature $temperature): int
    {
        return match ($temperature) {
            FollowUpTemperature::Hot => $this->all()['hot']['second_reply_id'] === null ? 1 : 2,
            FollowUpTemperature::Warm => 1,
            FollowUpTemperature::None => 0,
        };
    }

    /** A saved reply that may be a reminder: shared with the team and not archived. */
    public static function usable(?int $replyId): ?SavedReply
    {
        return WelcomeSettings::usable($replyId);
    }

    /** @param  FollowUpValues  $values */
    public function save(array $values, ?int $userId): void
    {
        Setting::put(self::KEY, $values, SettingGroup::Notification, false, $userId);
    }
}
