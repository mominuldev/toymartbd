<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Ai;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * Integrations › AI › Auto-reply (Figma B · 45). `provider_connected`: without an AI provider the
 * AI never answers, whatever `enabled` says. `stats` cover the last 7 days; there is no CSAT —
 * nothing collects a rating yet.
 *
 * @property array<string, mixed> $resource
 */
#[SchemaName('InboxAutoReplySettings')]
final class InboxAutoReplyResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            /** @var bool */
            'enabled' => $r['enabled'],
            /** @var array{whatsapp: bool, messenger: bool, live_chat: bool, instagram: bool} */
            'channels' => $r['channels'],
            /** @var int */
            'resume_hours' => $r['resume_hours'],
            /** @var int */
            'confidence' => $r['confidence'],
            /** @var array{orders: bool, delivery: bool, products: bool, returns: bool} */
            'skills' => $r['skills'],
            /** @var 'friendly'|'formal' */
            'tone' => $r['tone'],
            /** @var 'customer'|'bn'|'en' */
            'language' => $r['language'],
            /** @var bool */
            'order_facts' => $r['order_facts'],
            /** @var array{open: string, close: string}|null */
            'office_hours' => $r['office_hours'],
            /** @var string */
            'custom_instructions' => $r['custom_instructions'],
            /** @var bool */
            'provider_connected' => $r['provider_connected'],
            /** @var array{conversations: int, replied: int, handed_over: int, reasons: array<string, int>, median_first_reply_seconds: array{ai: int|null, humans: int|null}} Last 7 days: `conversations` = chats with a customer message; `replied` = chats the AI answered; `handed_over` = handovers. */
            'stats' => $r['stats'],
            /** @var array{products: int, knowledge: int, rate_card: string|null} Listed products the AI can quote; active knowledge-base articles; the courier whose rate card it quotes (null: none). */
            'sources' => $r['sources'],
            /** @var array{update: bool} */
            'can' => $r['can'],
        ];
    }
}
