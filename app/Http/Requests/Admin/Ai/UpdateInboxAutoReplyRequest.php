<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Ai;

use App\Domain\Inbox\Services\AutoReplySettings;
use App\Http\Requests\ApiFormRequest;
use App\Models\Enums\Permission;
use Illuminate\Validation\Rule;

/** `PUT /settings/inbox-auto-reply` — settings.manage_integrations: it lets the shop answer customers by itself. */
final class UpdateInboxAutoReplyRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::SettingsManageIntegrations->value) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'channels' => ['required', 'array:whatsapp,messenger,live_chat,instagram'],
            'channels.whatsapp' => ['required', 'boolean'],
            'channels.messenger' => ['required', 'boolean'],
            /** Instagram (F7, default off). Absent = keep the saved switch. */
            'channels.instagram' => ['sometimes', 'boolean'],
            /** Live chat (owner decision 2026-11-29, default on). Absent = keep the saved switch. */
            'channels.live_chat' => ['sometimes', 'boolean'],
            'skills' => ['required', 'array:orders,delivery,products,returns'],
            'skills.orders' => ['required', 'boolean'],
            'skills.delivery' => ['required', 'boolean'],
            'skills.products' => ['required', 'boolean'],
            'skills.returns' => ['required', 'boolean'],
            'tone' => ['required', 'string', Rule::in(AutoReplySettings::TONES)],
            /** `customer` replies in the customer's language and script. */
            'language' => ['required', 'string', Rule::in(AutoReplySettings::LANGUAGES)],
            /** Hours a staff reply pauses the AI in that chat. */
            'resume_hours' => ['required', 'integer', 'min:1', 'max:72'],
            /** Below this confidence (%) the AI hands over. */
            'confidence' => ['required', 'integer', 'min:50', 'max:95'],
            /** WhatsApp only: may the AI read the linked customer's orders? */
            'order_facts' => ['required', 'boolean'],
            /** Office hours in Dhaka time, or null when someone is always in. */
            'office_hours' => ['present', 'nullable', 'array'],
            'office_hours.open' => ['required_with:office_hours', 'string', 'date_format:H:i'],
            'office_hours.close' => ['required_with:office_hours', 'string', 'date_format:H:i'],
            'custom_instructions' => ['present', 'nullable', 'string', 'max:'.AutoReplySettings::MAX_INSTRUCTIONS],
        ];
    }

    /** @return array{enabled: bool, channels: array{whatsapp: bool, messenger: bool, live_chat: bool, instagram: bool}, skills: array{orders: bool, delivery: bool, products: bool, returns: bool}, tone: string, language: string, resume_hours: int, confidence: int, order_facts: bool, office_hours: array{open: string, close: string}|null, custom_instructions: string} */
    public function values(): array
    {
        return [
            'enabled' => $this->boolean('enabled'),
            'channels' => [
                'whatsapp' => $this->boolean('channels.whatsapp'),
                'messenger' => $this->boolean('channels.messenger'),
                'live_chat' => $this->has('channels.live_chat') ? $this->boolean('channels.live_chat') : app(AutoReplySettings::class)->all()['channels']['live_chat'],
                'instagram' => $this->has('channels.instagram') ? $this->boolean('channels.instagram') : app(AutoReplySettings::class)->all()['channels']['instagram'],
            ],
            'skills' => [
                'orders' => $this->boolean('skills.orders'),
                'delivery' => $this->boolean('skills.delivery'),
                'products' => $this->boolean('skills.products'),
                'returns' => $this->boolean('skills.returns'),
            ],
            'tone' => $this->string('tone')->toString(),
            'language' => $this->string('language')->toString(),
            'resume_hours' => $this->integer('resume_hours'),
            'confidence' => $this->integer('confidence'),
            'order_facts' => $this->boolean('order_facts'),
            'office_hours' => is_array($this->input('office_hours')) ? ['open' => (string) $this->input('office_hours.open'), 'close' => (string) $this->input('office_hours.close')] : null,
            'custom_instructions' => trim((string) $this->input('custom_instructions', '')),
        ];
    }
}
