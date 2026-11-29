<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Enums\BroadcastBoughtBefore;
use App\Domain\Inbox\Enums\FollowUpTemperature;
use App\Domain\Inbox\Services\BroadcastAudience;
use App\Support\DhakaDate;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * The broadcast "Who" fields and the saved reply (F9), shared by the save and reach requests.
 *
 * @phpstan-import-type AudienceValues from BroadcastAudience
 */
trait InboxBroadcastAudienceRules
{
    /** @return array<string, mixed> */
    protected function audienceRules(): array
    {
        return [
            'audience' => ['required', 'array:channels,inbound_within_hours,interests,bought_before,skip_recent_hours'],
            /** Chat channels with Meta's 24-hour window — whatsapp, messenger (and instagram once connected). At least one. */
            'audience.channels' => ['required', 'array', 'min:1'],
            'audience.channels.*' => ['string', 'distinct', Rule::in(BroadcastAudience::channelValues())],
            /** "Messaged us in the last …" hours: 1, 2, 3, 6, 12, 18 or 23 (Meta's window minus a margin). */
            'audience.inbound_within_hours' => ['required', 'integer', 'min:1', 'max:'.BroadcastAudience::CAP_HOURS, self::oneOf(BroadcastAudience::HOURS)],
            /** Interest from follow-ups (F8): hot, warm, none. Empty = everyone. */
            'audience.interests' => ['present', 'array'],
            'audience.interests.*' => ['string', 'distinct', Rule::in(array_map(static fn (FollowUpTemperature $t): string => $t->value, FollowUpTemperature::cases()))],
            /** any, yes (the linked customer has a delivered order) or no. */
            'audience.bought_before' => ['required', 'string', Rule::enum(BroadcastBoughtBefore::class)],
            /** "Skip anyone messaged by a broadcast in the last …" hours: 6, 12, 24, 48, 72 or 168. */
            'audience.skip_recent_hours' => ['required', 'integer', 'min:6', 'max:168', self::oneOf(BroadcastAudience::SKIP_RECENT_HOURS)],
        ];
    }

    /**
     * One of these whole numbers. A closure rather than Rule::in, so the generated contract keeps the field an
     * integer (Rule::in turns it into a string enum).
     *
     * @param  list<int>  $allowed
     */
    private static function oneOf(array $allowed): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($allowed): void {
            if (! is_numeric($value) || ! in_array((int) $value, $allowed, true)) {
                $message = __('validation.in', ['attribute' => str_replace('_', ' ', $attribute)]);
                $fail(is_string($message) ? $message : 'invalid');
            }
        };
    }

    /** A chosen reply must be shared with the team and not archived. */
    protected function replyRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== null && (! is_int($value) || BroadcastAudience::usableReply($value) === null)) {
                $message = __('inbox_broadcasts.reply_unavailable');
                $fail(is_string($message) ? $message : 'reply_unavailable');
            }
        };
    }

    /** @return AudienceValues */
    public function audience(): array
    {
        $raw = $this->input('audience');

        return BroadcastAudience::normalise(is_array($raw) ? $raw : null);
    }

    public function replyId(): ?int
    {
        $id = $this->input('saved_reply_id');

        return is_numeric($id) ? (int) $id : null;
    }

    /** A Dhaka wall-clock time (`Y-m-d H:i` or the datetime-local `Y-m-d\TH:i`) as a UTC instant. */
    protected function dhakaInstant(string $key): ?Carbon
    {
        $raw = $this->input($key);
        if (! is_string($raw) || $raw === '') {
            return null;
        }
        $at = CarbonImmutable::createFromFormat(str_contains($raw, 'T') ? '!Y-m-d\TH:i' : '!Y-m-d H:i', $raw, DhakaDate::zone());

        return $at instanceof CarbonImmutable ? Carbon::instance($at->setTimezone('UTC')) : null;
    }
}
