<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Inbox\Enums\InboxChannel;
use App\Models\Enums\SettingGroup;
use App\Models\Setting;
use App\Support\DhakaDate;
use Carbon\CarbonImmutable;

/**
 * Integrations › Live chat (Figma B · 56 `713:60398`; owner decisions 2026-11-28/29). One `settings`
 * row `inbox.live_chat.settings` (group notification, like the other inbox channels; `updated_by`
 * records who). Off until the owner switches it on.
 *
 *  - `enabled` — show the chat bubble on the store; while off every visitor endpoint answers 409;
 *  - `greeting`, `team_name`, `offline_message` — `{bn, en}`. The visitor sees the team name on
 *    every shop message: a staff reply shows "{first name} · {team name}" when `show_staff_names`
 *    is on; an AI reply and the handover holding line always show the team name only (the AI is
 *    never given a human name). `offline_message` may hold `{back_at}`, filled by the server;
 *  - `quick_questions` — `order_status`, `delivery_charge`, `stock`; "talk to a person" is always on;
 *  - `ask_identity` — `off` or `optional` (the default; owner: there is no "required");
 *  - `office_hours` — `{open, close}` ("HH:MM", Dhaka time, every day; close may be past midnight,
 *    `00:00` is midnight) or null (always staffed). Default 09:00–00:00 (owner, 2026-11-29);
 *  - `allowed_domains` — the hosts the widget may run on (the storefront server forwards the
 *    visitor's Origin). Empty = not checked;
 *  - `hide_on_checkout` — the widget hides itself on checkout (rule 25b spirit: checkout does one job);
 *  - `ai_enabled` — the AI auto-reply on live chat. NOT stored here: it is the auto-reply's own
 *    per-channel switch (`inbox.ai_auto_reply` › `channels.live_chat`, default on), so there is one
 *    switch, read and written through this screen and the Auto-reply screen alike.
 *
 * @phpstan-type LiveChatValues array{enabled: bool, greeting: array{bn: string, en: string}, team_name: array{bn: string, en: string}, show_staff_names: bool, quick_questions: array{order_status: bool, delivery_charge: bool, stock: bool, talk_to_person: bool}, ask_identity: string, office_hours: array{open: string, close: string}|null, offline_message: array{bn: string, en: string}, allowed_domains: list<string>, hide_on_checkout: bool}
 */
final class LiveChatSettings
{
    public const string KEY = 'inbox.live_chat.settings';

    public const array ASK_IDENTITY = ['off', 'optional'];

    public const array QUICK_QUESTIONS = ['order_status', 'delivery_charge', 'stock', 'talk_to_person'];

    public const int MAX_TEXT = 300;

    public const int MAX_TEAM_NAME = 60;

    public const int MAX_DOMAINS = 10;

    public const array DEFAULTS = [
        'enabled' => false,
        'greeting' => [
            'bn' => 'হ্যালো! কীভাবে সাহায্য করতে পারি?',
            'en' => 'Hello! How can we help you today?',
        ],
        'team_name' => ['bn' => 'স্মার্ট জুনিয়র টিম', 'en' => 'Smart Junior team'],
        'show_staff_names' => true,
        'quick_questions' => ['order_status' => true, 'delivery_charge' => true, 'stock' => true, 'talk_to_person' => true],
        'ask_identity' => 'optional',
        'office_hours' => ['open' => '09:00', 'close' => '00:00'],
        'offline_message' => [
            'bn' => 'আমরা এখন অফলাইনে আছি, ফিরব {back_at}। একটি বার্তা রেখে যান, আমরা উত্তর দেব।',
            'en' => 'We are offline right now and back {back_at}. Leave a message and we will reply.',
        ],
        'allowed_domains' => [],
        'hide_on_checkout' => true,
    ];

    public function __construct(private AutoReplySettings $autoReply) {}

    /** @return LiveChatValues */
    public function all(): array
    {
        $v = Setting::get(self::KEY);
        $v = is_array($v) ? $v : [];
        $d = self::DEFAULTS;
        $quick = is_array($v['quick_questions'] ?? null) ? $v['quick_questions'] : [];

        return [
            'enabled' => ($v['enabled'] ?? false) === true,
            'greeting' => self::pair($v['greeting'] ?? null, $d['greeting'], self::MAX_TEXT),
            'team_name' => self::pair($v['team_name'] ?? null, $d['team_name'], self::MAX_TEAM_NAME),
            'show_staff_names' => is_bool($v['show_staff_names'] ?? null) ? $v['show_staff_names'] : true,
            'quick_questions' => [
                'order_status' => is_bool($quick['order_status'] ?? null) ? $quick['order_status'] : true,
                'delivery_charge' => is_bool($quick['delivery_charge'] ?? null) ? $quick['delivery_charge'] : true,
                'stock' => is_bool($quick['stock'] ?? null) ? $quick['stock'] : true,
                'talk_to_person' => true,
            ],
            'ask_identity' => in_array($v['ask_identity'] ?? null, self::ASK_IDENTITY, true) ? (string) $v['ask_identity'] : 'optional',
            'office_hours' => array_key_exists('office_hours', $v) ? self::hours($v['office_hours']) : $d['office_hours'],
            'offline_message' => self::pair($v['offline_message'] ?? null, $d['offline_message'], self::MAX_TEXT),
            'allowed_domains' => self::domains($v['allowed_domains'] ?? []),
            'hide_on_checkout' => is_bool($v['hide_on_checkout'] ?? null) ? $v['hide_on_checkout'] : true,
        ];
    }

    public function enabled(): bool
    {
        return $this->all()['enabled'];
    }

    /** The AI auto-reply's per-channel switch for live chat (default on). */
    public function aiEnabled(): bool
    {
        return $this->autoReply->all()['channels']['live_chat'];
    }

    /** Does the AI actually answer live chat now: the master auto-reply switch and the channel's? */
    public function aiActive(): bool
    {
        return $this->autoReply->enabledFor(InboxChannel::LiveChat);
    }

    /**
     * May a widget on `$origin` (the visitor's browser Origin, forwarded by the storefront server)
     * use live chat? An empty allowlist is not checked; otherwise the origin's host (and port, when
     * the entry names one) must be listed exactly. A missing or malformed origin is refused.
     */
    public function originAllowed(?string $origin): bool
    {
        $allowed = $this->all()['allowed_domains'];
        if ($allowed === []) {
            return true;
        }
        if ($origin === null || $origin === '') {
            return false;
        }
        $parts = parse_url(trim($origin));
        $host = is_array($parts) && is_string($parts['host'] ?? null) ? strtolower($parts['host']) : null;
        $scheme = is_array($parts) ? ($parts['scheme'] ?? null) : null;
        if ($host === null || ! in_array($scheme, ['https', 'http'], true)) {
            return false;
        }
        $withPort = isset($parts['port']) ? $host.':'.$parts['port'] : $host;

        return in_array($host, $allowed, true) || in_array($withPort, $allowed, true);
    }

    /** Is the team in (office hours, Dhaka time)? Always, when no hours are set. */
    public function isOpen(?CarbonImmutable $now = null): bool
    {
        return $this->nextOpening($now) === null;
    }

    /**
     * Outside office hours → when the team is next in (Dhaka time); inside, or with no hours set →
     * null. Hours may run past midnight (09:00–00:00, 10:00–02:00).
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

    /** @param  LiveChatValues  $values */
    public function save(array $values, ?int $userId): void
    {
        Setting::put(self::KEY, $values, SettingGroup::Notification, false, $userId);
    }

    /**
     * @param  array{bn: string, en: string}  $default
     * @return array{bn: string, en: string}
     */
    private static function pair(mixed $value, array $default, int $max): array
    {
        $value = is_array($value) ? $value : [];
        $pick = static fn (string $l): string => is_string($value[$l] ?? null) && trim($value[$l]) !== '' ? mb_substr(trim($value[$l]), 0, $max) : $default[$l];

        return ['bn' => $pick('bn'), 'en' => $pick('en')];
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

    /** @return list<string> */
    private static function domains(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $domain) {
            if (is_string($domain) && self::validDomain($domain)) {
                $out[] = strtolower(trim($domain));
            }
        }

        return array_slice(array_values(array_unique($out)), 0, self::MAX_DOMAINS);
    }

    /** A bare host, optionally with a port: `smartjunior.com.bd`, `www.smartjunior.com.bd`, `localhost:3000`. */
    public static function validDomain(string $domain): bool
    {
        $domain = strtolower(trim($domain));

        return strlen($domain) <= 253 && preg_match('/^(localhost|([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63})(:\d{1,5})?$/', $domain) === 1;
    }
}
