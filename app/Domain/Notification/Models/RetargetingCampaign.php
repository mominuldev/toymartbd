<?php

declare(strict_types=1);

namespace App\Domain\Notification\Models;

use App\Domain\Notification\DTOs\RetargetingCampaignData;
use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Enums\RetargetingAudience;
use App\Domain\Notification\Enums\RetargetingStatus;
use App\Domain\Notification\Enums\RetargetingTiming;
use App\Support\DhakaDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A retargeting campaign (Figma B · 52 / B · 53, docs/api/retargeting.md). Starts as a draft;
 * nothing is sent until Schedule. The message is a staff-made MARKETING template
 * (`notification_templates.kind = marketing`) sent through the normal notification path.
 *
 * `filters`: `last_order` (`any|90_180|180_365|365_plus`), `district_id`, `min_lifetime_value`
 * (decimal string). `delay` is in the audience's unit ({@see RetargetingAudience::delay()}).
 * `send_on` is the Dhaka start of the day a `once` campaign sends.
 *
 * @property int $id
 * @property string $name
 * @property RetargetingAudience $audience
 * @property array{last_order?: string|null, district_id?: int|null, min_lifetime_value?: string|null}|null $filters
 * @property NotificationChannel $channel
 * @property string|null $template_key
 * @property int|null $coupon_id
 * @property string|null $coupon_code
 * @property string $utm_campaign
 * @property RetargetingTiming $timing
 * @property int|null $delay
 * @property Carbon|null $send_on
 * @property string $window_from
 * @property string $window_to
 * @property int $frequency_cap_days
 * @property bool $stop_on_order
 * @property bool $stop_on_reply
 * @property RetargetingStatus $status
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $scheduled_by
 * @property Carbon|null $scheduled_at
 * @property int|null $paused_by
 * @property Carbon|null $paused_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $last_run_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class RetargetingCampaign extends Model
{
    /** @var list<string> */
    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'audience' => RetargetingAudience::class,
            'filters' => 'array',
            'channel' => NotificationChannel::class,
            'coupon_id' => 'integer',
            'timing' => RetargetingTiming::class,
            'delay' => 'integer',
            'send_on' => 'datetime',
            'frequency_cap_days' => 'integer',
            'stop_on_order' => 'boolean',
            'stop_on_reply' => 'boolean',
            'status' => RetargetingStatus::class,
            'created_by' => 'integer',
            'updated_by' => 'integer',
            'scheduled_by' => 'integer',
            'scheduled_at' => 'datetime',
            'paused_by' => 'integer',
            'paused_at' => 'datetime',
            'completed_at' => 'datetime',
            'last_run_at' => 'datetime',
        ];
    }

    /** An unsaved campaign from the builder's fields — for the reach count and a test send. */
    public static function draft(RetargetingCampaignData $data): self
    {
        $campaign = new self;
        $attributes = $data->attributes();
        $attributes['send_on'] = $data->sendOn === null ? null : DhakaDate::utcBounds($data->sendOn)[0];
        $campaign->forceFill($attributes + ['status' => RetargetingStatus::Draft]);

        return $campaign;
    }

    /** @return HasMany<RetargetingSend, $this> */
    public function sends(): HasMany
    {
        return $this->hasMany(RetargetingSend::class, 'campaign_id');
    }

    public function filter(string $key): mixed
    {
        return ($this->filters ?? [])[$key] ?? null;
    }
}
