<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Models\InboxBroadcast;
use App\Http\Requests\ApiFormRequest;
use Closure;
use Illuminate\Support\Carbon;

/**
 * `POST /inbox/broadcasts/{broadcast}/schedule` — send at a Dhaka time (F9). Needs marketing.send_campaigns
 * AND inbox.reply, and an Idempotency-Key. `scheduled_at` is Dhaka wall-clock time (`Y-m-d H:i` or the
 * datetime-local `Y-m-d\TH:i`), stored UTC; it must be in the future and at most
 * `inbox_broadcasts.schedule_max_days` days ahead.
 */
final class ScheduleInboxBroadcastRequest extends ApiFormRequest
{
    use InboxBroadcastAudienceRules;

    public function authorize(): bool
    {
        $broadcast = $this->route('broadcast');

        return $broadcast instanceof InboxBroadcast && ($this->user()?->can('send', $broadcast) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Dhaka wall-clock time. */
            'scheduled_at' => ['required', 'date_format:Y-m-d H:i,Y-m-d\TH:i', function (string $attribute, mixed $value, Closure $fail): void {
                $at = $this->dhakaInstant('scheduled_at');
                $days = config('inbox_broadcasts.schedule_max_days', 30);
                if ($at === null || ! $at->isFuture()) {
                    $message = __('inbox_broadcasts.schedule_past');
                    $fail(is_string($message) ? $message : 'schedule_past');
                } elseif ($at->greaterThan(now()->addDays(is_int($days) ? $days : 30))) {
                    $message = __('inbox_broadcasts.schedule_too_far', ['days' => is_int($days) ? $days : 30]);
                    $fail(is_string($message) ? $message : 'schedule_too_far');
                }
            }],
        ];
    }

    public function scheduledAt(): Carbon
    {
        return $this->dhakaInstant('scheduled_at') ?? now();
    }
}
