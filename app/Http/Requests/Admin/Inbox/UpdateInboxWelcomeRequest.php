<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Services\WelcomeSettings;
use App\Http\Requests\ApiFormRequest;
use App\Models\Enums\Permission;
use Closure;

/**
 * `PUT /inbox/welcome` — the welcome message (F3), inbox.manage_saved_replies: it decides what every
 * new or returning customer receives by itself. The whole screen is sent; every field is required.
 * A chosen reply must be shared with the team and not archived.
 *
 * @phpstan-import-type WelcomeValues from WelcomeSettings
 */
final class UpdateInboxWelcomeRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::InboxManageSavedReplies->value) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $reply = static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== null && (! is_int($value) || WelcomeSettings::usable($value) === null)) {
                $fail(__('inbox.welcome.reply_unavailable'));
            }
        };

        return [
            /** Send the welcome by itself. */
            'enabled' => ['required', 'boolean'],
            /** The shared saved reply for a customer's first message. Required when `enabled`. */
            'new_reply_id' => ['present', 'nullable', 'integer', 'required_if_accepted:enabled', $reply],
            /** The shared saved reply for a customer who comes back after the quiet gap; null = the new-customer one. */
            'returning_reply_id' => ['present', 'nullable', 'integer', $reply],
            /** Hours without a message either way before a customer counts as returning (24–2160). */
            'quiet_hours' => ['required', 'integer', 'min:'.WelcomeSettings::MIN_QUIET_HOURS, 'max:'.WelcomeSettings::MAX_QUIET_HOURS],
            'channels' => ['required', 'array:whatsapp,messenger,instagram'],
            'channels.whatsapp' => ['required', 'boolean'],
            'channels.messenger' => ['required', 'boolean'],
            /** Instagram (F7, default off). Absent = keep the saved switch. */
            'channels.instagram' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $required = __('inbox.welcome.reply_required');

        return ['new_reply_id.required_if_accepted' => is_string($required) ? $required : 'Choose the saved reply new customers receive.'];
    }

    /** @return WelcomeValues */
    public function values(): array
    {
        $id = static fn (mixed $v): ?int => is_numeric($v) ? (int) $v : null;

        return [
            'enabled' => $this->boolean('enabled'),
            'new_reply_id' => $id($this->input('new_reply_id')),
            'returning_reply_id' => $id($this->input('returning_reply_id')),
            'quiet_hours' => $this->integer('quiet_hours'),
            'channels' => [
                'whatsapp' => $this->boolean('channels.whatsapp'),
                'messenger' => $this->boolean('channels.messenger'),
                'instagram' => $this->has('channels.instagram') ? $this->boolean('channels.instagram') : app(WelcomeSettings::class)->all()['channels']['instagram'],
            ],
        ];
    }
}
