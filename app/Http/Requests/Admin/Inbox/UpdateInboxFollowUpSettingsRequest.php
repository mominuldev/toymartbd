<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Services\FollowUpSettings;
use App\Http\Requests\ApiFormRequest;
use App\Models\Enums\Permission;
use Closure;
use Illuminate\Validation\Rule;

/**
 * `PUT /inbox/follow-ups/settings` — Inbox › Follow-ups (F8), inbox.manage_saved_replies: it decides what
 * quiet customers receive by themselves. The whole screen is sent; every field is required. A chosen
 * reply must be shared with the team and not archived. While follow-ups are on, a switched-on
 * temperature needs its reply (hot: the first; the second is optional — null = one reminder).
 *
 * @phpstan-import-type FollowUpValues from FollowUpSettings
 */
final class UpdateInboxFollowUpSettingsRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::InboxManageSavedReplies->value) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $reply = static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== null && (! is_int($value) || FollowUpSettings::usable($value) === null)) {
                $fail(__('inbox_followups.reply_unavailable'));
            }
        };
        $needs = fn (string $temperature): bool => $this->boolean('enabled') && $this->boolean($temperature.'.enabled');

        return [
            /** Send follow-ups by themselves. */
            'enabled' => ['required', 'boolean'],
            'hot' => ['required', 'array:enabled,first_reply_id,second_reply_id'],
            /** Remind hot customers (asked about a product and delivery, address or quantity). */
            'hot.enabled' => ['required', 'boolean'],
            /** The shared saved reply 3 hours after their last message. Required while follow-ups and hot are on. */
            'hot.first_reply_id' => ['present', 'nullable', 'integer', Rule::requiredIf(static fn () => $needs('hot')), $reply],
            /** The shared saved reply 20 hours after their last message; null = only one reminder. */
            'hot.second_reply_id' => ['present', 'nullable', 'integer', $reply],
            'warm' => ['required', 'array:enabled,reply_id'],
            /** Remind warm customers (asked only about a product or its price). */
            'warm.enabled' => ['required', 'boolean'],
            /** The shared saved reply 20 hours after their last message. Required while follow-ups and warm are on. */
            'warm.reply_id' => ['present', 'nullable', 'integer', Rule::requiredIf(static fn () => $needs('warm')), $reply],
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
        $required = __('inbox_followups.reply_required');
        $required = is_string($required) ? $required : 'Choose the saved reply for this reminder.';

        return ['hot.first_reply_id.required' => $required, 'warm.reply_id.required' => $required];
    }

    /** @return FollowUpValues */
    public function values(): array
    {
        $id = static fn (mixed $v): ?int => is_numeric($v) ? (int) $v : null;

        return [
            'enabled' => $this->boolean('enabled'),
            'hot' => [
                'enabled' => $this->boolean('hot.enabled'),
                'first_reply_id' => $id($this->input('hot.first_reply_id')),
                'second_reply_id' => $id($this->input('hot.second_reply_id')),
            ],
            'warm' => [
                'enabled' => $this->boolean('warm.enabled'),
                'reply_id' => $id($this->input('warm.reply_id')),
            ],
            'channels' => [
                'whatsapp' => $this->boolean('channels.whatsapp'),
                'messenger' => $this->boolean('channels.messenger'),
                'instagram' => $this->has('channels.instagram') ? $this->boolean('channels.instagram') : app(FollowUpSettings::class)->all()['channels']['instagram'],
            ],
        ];
    }
}
