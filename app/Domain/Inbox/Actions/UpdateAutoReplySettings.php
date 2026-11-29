<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Services\AutoReplySettings;

/** Saves Integrations › AI › Auto-reply (Figma B · 45); `updated_by` records who. */
final readonly class UpdateAutoReplySettings
{
    public function __construct(private AutoReplySettings $settings) {}

    /** @param  array{enabled: bool, channels: array{whatsapp: bool, messenger: bool, live_chat: bool, instagram: bool}, skills: array{orders: bool, delivery: bool, products: bool, returns: bool}, tone: string, language: string, resume_hours: int, confidence: int, order_facts: bool, office_hours: array{open: string, close: string}|null, custom_instructions: string}  $values */
    public function handle(array $values, ?int $userId): void
    {
        $this->settings->save($values, $userId);
    }
}
