<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Inbox\Enums\InboxChannel;
use App\Models\Enums\SettingGroup;
use App\Models\Setting;
use App\Support\DhakaDate;
use Carbon\CarbonImmutable;

/**
 * Integrations › AI › Auto-reply (Figma B · 45), one `settings` row `inbox.ai_auto_reply`
 * (group `ai`; `updated_by` records who changed it). Off until the owner switches it on.
 *
 *  - `enabled` — the master switch;
 *  - `channels` — WhatsApp, Messenger and live chat (owner decision 2026-11-29: the AI answers live chat;
 *    its switch defaults on and is also shown on Integrations › Live chat). The web form cannot
 *    auto-reply: it has no sending channel;
 *  - `skills` — what it may answer (Figma "What it may answer"): order status & tracking, delivery
 *    charge & time, stock & price, return policy. A question on a skill that is off → handover.
 *    Refunds, payments and complaints are always handed over and have no switch;
 *  - `tone` — `friendly` (warm, "apu/bhaiya") or `formal`; `language` — `customer` (reply in the
 *    customer's language and script), `bn` or `en`;
 *  - `resume_hours` — a staff reply pauses the AI in that thread for this long (1–72, default 12);
 *  - `confidence` — below this the AI hands over instead of answering (50–95 %, default 75);
 *  - `order_facts` — on WhatsApp, may the AI read the linked customer's orders? Off by default:
 *    rule 22 wants the order number plus phone digits, and whether Meta's verified sender number
 *    may stand in for the digits is the owner's call (UNVERIFIED). Off → the AI points to the
 *    tracking page, where the customer enters both;
 *  - `office_hours` — `{open, close}` ("HH:MM", Dhaka time, every day) or null (always staffed).
 *    The AI answers around the clock either way; outside these hours a handover's holding line says
 *    when the team will reply;
 *  - `custom_instructions` — the owner's own notes (delivery charges, payment methods, tone),
 *    up to 2,000 characters. Appended below the fixed rules, never above them.
 */
final class AutoReplySettings
{
    public const string KEY = 'inbox.ai_auto_reply';

    public const int MAX_INSTRUCTIONS = 2000;

    /** @var list<InboxChannel> */
    public const array CHANNELS = [InboxChannel::WhatsApp, InboxChannel::Messenger, InboxChannel::LiveChat, InboxChannel::Instagram];

    public const array SKILLS = ['orders', 'delivery', 'products', 'returns'];

    public const array TONES = ['friendly', 'formal'];

    public const array LANGUAGES = ['customer', 'bn', 'en'];

    public const array DEFAULTS = [
        'enabled' => false,
        'channels' => ['whatsapp' => true, 'messenger' => true, 'live_chat' => true, 'instagram' => false],
        'skills' => ['orders' => true, 'delivery' => true, 'products' => true, 'returns' => true],
        'tone' => 'friendly',
        'language' => 'customer',
        'resume_hours' => 12,
        'confidence' => 75,
        'order_facts' => false,
        'office_hours' => null,
        'custom_instructions' => '',
    ];

    /** @return array{enabled: bool, channels: array{whatsapp: bool, messenger: bool, live_chat: bool, instagram: bool}, skills: array{orders: bool, delivery: bool, products: bool, returns: bool}, tone: string, language: string, resume_hours: int, confidence: int, order_facts: bool, office_hours: array{open: string, close: string}|null, custom_instructions: string} */
    public function all(): array
    {
        $v = Setting::get(self::KEY);
        $v = is_array($v) ? $v : [];
        $channels = is_array($v['channels'] ?? null) ? $v['channels'] : [];
        $skills = is_array($v['skills'] ?? null) ? $v['skills'] : [];

        return [
            'enabled' => ($v['enabled'] ?? false) === true,
            'channels' => [
                'whatsapp' => is_bool($channels['whatsapp'] ?? null) ? $channels['whatsapp'] : true,
                'messenger' => is_bool($channels['messenger'] ?? null) ? $channels['messenger'] : true,
                'live_chat' => is_bool($channels['live_chat'] ?? null) ? $channels['live_chat'] : true,
                // F7: off until the owner switches it on (Instagram is UNVERIFIED).
                'instagram' => ($channels['instagram'] ?? false) === true,
            ],
            'skills' => [
                'orders' => is_bool($skills['orders'] ?? null) ? $skills['orders'] : true,
                'delivery' => is_bool($skills['delivery'] ?? null) ? $skills['delivery'] : true,
                'products' => is_bool($skills['products'] ?? null) ? $skills['products'] : true,
                'returns' => is_bool($skills['returns'] ?? null) ? $skills['returns'] : true,
            ],
            'tone' => in_array($v['tone'] ?? null, self::TONES, true) ? (string) $v['tone'] : 'friendly',
            'language' => in_array($v['language'] ?? null, self::LANGUAGES, true) ? (string) $v['language'] : 'customer',
            'resume_hours' => is_int($v['resume_hours'] ?? null) ? max(1, min(72, $v['resume_hours'])) : 12,
            'confidence' => is_int($v['confidence'] ?? null) ? max(50, min(95, $v['confidence'])) : 75,
            'order_facts' => ($v['order_facts'] ?? false) === true,
            'office_hours' => self::hours($v['office_hours'] ?? null),
            'custom_instructions' => is_string($v['custom_instructions'] ?? null) ? mb_substr($v['custom_instructions'], 0, self::MAX_INSTRUCTIONS) : '',
        ];
    }

    /** Is auto-reply on for this channel? */
    public function enabledFor(InboxChannel $channel): bool
    {
        if (! in_array($channel, self::CHANNELS, true)) {
            return false;
        }
        $all = $this->all();

        return $all['enabled'] && $all['channels'][$channel->value];
    }

    /**
     * Outside office hours → when the team is next in (Dhaka time); inside, or with no office
     * hours set → null. Hours may run past midnight (open 10:00, close 02:00).
     */
    public function nextOpening(?CarbonImmutable $now = null): ?CarbonImmutable
    {
        $hours = $this->all()['office_hours'];
        if ($hours === null) {
            return null;
        }
        $now = ($now ?? CarbonImmutable::now())->setTimezone(DhakaDate::zone());
        $minute = static fn (string $hm): int => ((int) substr($hm, 0, 2)) * 60 + (int) substr($hm, 3, 2);
        $open = $minute($hours['open']);
        $close = $minute($hours['close']);
        $at = $now->hour * 60 + $now->minute;

        $inside = $open <= $close ? ($at >= $open && $at < $close) : ($at >= $open || $at < $close);
        if ($inside || $open === $close) {
            return null;
        }
        $today = $now->startOfDay()->addMinutes($open);

        return $at < $open ? $today : $today->addDay();
    }

    /** @return array{open: string, close: string}|null */
    private static function hours(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }
        $open = $value['open'] ?? null;
        $close = $value['close'] ?? null;
        $valid = static fn (mixed $t): bool => is_string($t) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) === 1;

        return $valid($open) && $valid($close) ? ['open' => (string) $open, 'close' => (string) $close] : null;
    }

    public function resumeHours(): int
    {
        return $this->all()['resume_hours'];
    }

    /** @param  array{enabled: bool, channels: array{whatsapp: bool, messenger: bool, live_chat: bool, instagram: bool}, skills: array{orders: bool, delivery: bool, products: bool, returns: bool}, tone: string, language: string, resume_hours: int, confidence: int, order_facts: bool, office_hours: array{open: string, close: string}|null, custom_instructions: string}  $values */
    public function save(array $values, ?int $userId): void
    {
        Setting::put(self::KEY, $values, SettingGroup::Ai, false, $userId);
    }
}
