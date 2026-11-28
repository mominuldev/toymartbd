<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * Integrations › Live chat (Figma B · 56). `ai_enabled` is the auto-reply's live-chat switch;
 * `ai_active` says whether the AI really answers now (the master Auto-reply switch is on too).
 * `online_now`: inside office hours (Dhaka). `stats` count live-chat conversations from the inbox
 * tables; nothing is estimated.
 *
 * @property array<string, mixed> $resource
 */
#[SchemaName('LiveChatSettings')]
final class LiveChatSettingsResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            /** @var bool */
            'enabled' => $r['enabled'],
            /** @var array{bn: string, en: string} */
            'greeting' => $r['greeting'],
            /** @var array{bn: string, en: string} */
            'team_name' => $r['team_name'],
            /** @var bool */
            'show_staff_names' => $r['show_staff_names'],
            /** @var array{order_status: bool, delivery_charge: bool, stock: bool, talk_to_person: bool} */
            'quick_questions' => $r['quick_questions'],
            /** @var 'off'|'optional' */
            'ask_identity' => $r['ask_identity'],
            /** @var array{open: string, close: string}|null */
            'office_hours' => $r['office_hours'],
            /** @var array{bn: string, en: string} */
            'offline_message' => $r['offline_message'],
            /** @var list<string> */
            'allowed_domains' => $r['allowed_domains'],
            /** @var bool */
            'hide_on_checkout' => $r['hide_on_checkout'],
            /** @var bool */
            'ai_enabled' => $r['ai_enabled'],
            /** @var bool */
            'ai_active' => $r['ai_active'],
            /** @var bool */
            'online_now' => $r['online_now'],
            /** @var array{open: int, waiting: int, visitors_online: int} Open live-chat threads, those waiting on a person, visitors seen in the last minute. */
            'stats' => $r['stats'],
            /** @var array{update: bool} */
            'can' => $r['can'],
        ];
    }
}
