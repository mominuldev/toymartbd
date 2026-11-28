<?php

declare(strict_types=1);

namespace App\Domain\Notification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One campaign message to one customer for one subject (UNIQUE campaign, customer, subject),
 * with its notification log row. Skips are not stored: they are re-checked on the next run.
 * No phone is stored — only its hash (rule 20).
 *
 * @property int $id
 * @property int $campaign_id
 * @property int $customer_id
 * @property string $subject
 * @property string|null $phone_hash
 * @property int|null $cart_id
 * @property int|null $notification_log_id
 * @property int|null $recovered_order_id
 * @property Carbon|null $recovered_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class RetargetingSend extends Model
{
    /** @var list<string> */
    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'campaign_id' => 'integer',
            'customer_id' => 'integer',
            'cart_id' => 'integer',
            'notification_log_id' => 'integer',
            'recovered_order_id' => 'integer',
            'recovered_at' => 'datetime',
        ];
    }
}
