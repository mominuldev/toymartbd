<?php

declare(strict_types=1);

namespace App\Domain\Notification\Services;

use App\Domain\Notification\Enums\NotificationCategory;
use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Enums\TemplateKind;
use App\Domain\Notification\Enums\WhatsAppApprovalStatus;
use App\Domain\Notification\Models\MessengerTemplate;
use App\Domain\Notification\Models\NotificationTemplate;
use App\Domain\Notification\Support\MessengerTemplateBody;
use Illuminate\Support\Collection;

/**
 * Which order updates may go over Messenger, and as which Page template. A Messenger template is
 * the WhatsApp row's CURRENT copy (owner decision 2026-12-18): only system order-update
 * templates (category `order_updates`, never security or marketing — utility only), with a Meta
 * provider name. Sendable only while the WhatsApp row is active and a template made from that
 * exact body is APPROVED on the Page. Editing the copy therefore pauses Messenger for that update
 * (it goes WhatsApp/SMS) until the next "Sync to Messenger".
 */
final class MessengerTemplates
{
    /** @return Collection<int, NotificationTemplate> the WhatsApp rows a Messenger template is made from */
    public function eligible(): Collection
    {
        return NotificationTemplate::query()
            ->where('channel', NotificationChannel::WhatsApp->value)
            ->where('kind', TemplateKind::System->value)
            ->where('category', NotificationCategory::OrderUpdates->value)
            ->whereNotNull('provider_template')
            ->where('provider_template', '!=', '')
            ->whereNull('archived_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * The Meta template to send for this update and language, or null (Messenger is then not offered).
     *
     * @return array{name: string, language: string, parameters: list<string>}|null
     */
    public function sendable(string $key, string $locale): ?array
    {
        $row = NotificationTemplate::for($key, NotificationChannel::WhatsApp);
        if ($row === null || ! $row->is_active || $row->archived_at !== null || $row->isCustom()
            || $row->category !== NotificationCategory::OrderUpdates || (string) $row->provider_template === '') {
            return null;
        }

        $locale = $locale === 'en' ? 'en' : 'bn';
        $body = MessengerTemplateBody::fromWhatsApp($row->body($locale));
        $name = MessengerTemplateBody::name((string) $row->provider_template, $body);
        $language = MessengerTemplateBody::LANGUAGES[$locale];

        $approved = MessengerTemplate::query()
            ->where('meta_name', $name)
            ->where('meta_language', $language)
            ->where('status', WhatsAppApprovalStatus::Approved->value)
            ->exists();

        return $approved ? ['name' => $name, 'language' => $language, 'parameters' => MessengerTemplateBody::parameters($body)] : null;
    }
}
