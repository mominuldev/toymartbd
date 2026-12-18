<?php

declare(strict_types=1);

namespace App\Domain\Notification\Queries;

use App\Domain\Notification\Models\MessengerTemplate;
use App\Domain\Notification\Services\MessengerTemplates;
use App\Domain\Notification\Support\MessengerTemplateBody;

/**
 * Admin › Integrations › Messaging, "Messenger order updates": for every order update and
 * language, the Page template made from the CURRENT WhatsApp copy and its Meta status —
 * `not_synced` when that body has never been sent to the Page (new, or the copy was edited).
 */
final readonly class MessengerTemplateOverview
{
    public function __construct(private MessengerTemplates $templates) {}

    /** @return list<array{key: string, locale: string, meta_name: string, status: string, error: ?string, synced_at: ?string}> */
    public function rows(): array
    {
        $rows = [];
        foreach ($this->templates->eligible() as $template) {
            foreach (MessengerTemplateBody::LANGUAGES as $locale => $language) {
                $body = MessengerTemplateBody::fromWhatsApp($template->body($locale));
                $name = MessengerTemplateBody::name((string) $template->provider_template, $body);
                $synced = MessengerTemplate::query()->where('meta_name', $name)->where('meta_language', $language)->first();
                $rows[] = [
                    'key' => $template->key,
                    'locale' => $locale,
                    'meta_name' => $name,
                    'status' => $synced?->status->value ?? 'not_synced',
                    'error' => $synced?->error,
                    'synced_at' => $synced?->synced_at?->toIso8601String(),
                ];
            }
        }

        return $rows;
    }
}
