<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Services\LiveChatSettings;
use App\Http\Requests\ApiFormRequest;
use App\Models\Enums\Permission;
use Closure;
use Illuminate\Validation\Rule;

/**
 * `PUT /settings/live-chat` — settings.manage_integrations: it decides what the shop tells every
 * visitor and whether the AI answers them. The whole screen is sent; every field is required.
 *
 * @phpstan-import-type LiveChatValues from LiveChatSettings
 */
final class UpdateLiveChatSettingsRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::SettingsManageIntegrations->value) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $text = ['required', 'string', 'max:'.LiveChatSettings::MAX_TEXT];

        return [
            /** Show the chat bubble on the store. */
            'enabled' => ['required', 'boolean'],
            'greeting' => ['required', 'array:bn,en'],
            'greeting.bn' => $text,
            'greeting.en' => $text,
            /** The one name every shop message carries (staff replies add the first name). */
            'team_name' => ['required', 'array:bn,en'],
            'team_name.bn' => ['required', 'string', 'max:'.LiveChatSettings::MAX_TEAM_NAME],
            'team_name.en' => ['required', 'string', 'max:'.LiveChatSettings::MAX_TEAM_NAME],
            /** Staff replies show "{first name} · {team name}"; off → the team name only. */
            'show_staff_names' => ['required', 'boolean'],
            'quick_questions' => ['required', 'array:order_status,delivery_charge,stock,talk_to_person'],
            'quick_questions.order_status' => ['required', 'boolean'],
            'quick_questions.delivery_charge' => ['required', 'boolean'],
            'quick_questions.stock' => ['required', 'boolean'],
            /** Always on; `false` is refused. */
            'quick_questions.talk_to_person' => ['sometimes', 'accepted'],
            /** `off` or `optional` (owner decision 2026-11-28: there is no "required"). */
            'ask_identity' => ['required', 'string', Rule::in(LiveChatSettings::ASK_IDENTITY)],
            /** Every day, Dhaka time; `close` may be after midnight ("00:00" = midnight). Null: always staffed. */
            'office_hours' => ['present', 'nullable', 'array'],
            'office_hours.open' => ['required_with:office_hours', 'string', 'date_format:H:i'],
            'office_hours.close' => ['required_with:office_hours', 'string', 'date_format:H:i'],
            /** May contain `{back_at}`, filled by the server ("tomorrow at 9:00 am"). */
            'offline_message' => ['required', 'array:bn,en'],
            'offline_message.bn' => $text,
            'offline_message.en' => $text,
            /** Hosts the widget may run on, e.g. "smartjunior.com.bd", "www.smartjunior.com.bd". Empty: not checked. */
            'allowed_domains' => ['present', 'array', 'max:'.LiveChatSettings::MAX_DOMAINS],
            'allowed_domains.*' => ['required', 'string', 'max:253', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! LiveChatSettings::validDomain($value)) {
                    $fail('Enter a website host such as smartjunior.com.bd (no https:// and no path).');
                }
            }],
            'hide_on_checkout' => ['required', 'boolean'],
            /** The AI auto-reply on live chat (the Auto-reply screen's live-chat switch). */
            'ai_enabled' => ['required', 'boolean'],
        ];
    }

    /** @return LiveChatValues */
    public function values(): array
    {
        $pair = fn (string $key): array => ['bn' => trim((string) $this->input($key.'.bn')), 'en' => trim((string) $this->input($key.'.en'))];
        $domains = [];
        foreach ((array) $this->input('allowed_domains', []) as $domain) {
            $domains[] = strtolower(trim((string) $domain));
        }

        return [
            'enabled' => $this->boolean('enabled'),
            'greeting' => $pair('greeting'),
            'team_name' => $pair('team_name'),
            'show_staff_names' => $this->boolean('show_staff_names'),
            'quick_questions' => [
                'order_status' => $this->boolean('quick_questions.order_status'),
                'delivery_charge' => $this->boolean('quick_questions.delivery_charge'),
                'stock' => $this->boolean('quick_questions.stock'),
                'talk_to_person' => true,
            ],
            'ask_identity' => $this->string('ask_identity')->toString(),
            'office_hours' => is_array($this->input('office_hours')) ? ['open' => (string) $this->input('office_hours.open'), 'close' => (string) $this->input('office_hours.close')] : null,
            'offline_message' => $pair('offline_message'),
            'allowed_domains' => array_values(array_unique($domains)),
            'hide_on_checkout' => $this->boolean('hide_on_checkout'),
        ];
    }
}
