<?php

declare(strict_types=1);

namespace App\Domain\Notification\Models;

use App\Domain\Notification\Enums\WhatsAppApprovalStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One Messenger utility template on the store's Page (see the migration). Written only by
 * {@see \App\Domain\Notification\Actions\SyncMessengerTemplates}; read by the order-update path
 * through {@see \App\Domain\Notification\Services\MessengerTemplates}.
 *
 * @property int $id
 * @property string $template_key
 * @property string $locale
 * @property string $meta_name
 * @property string $meta_language
 * @property string|null $meta_template_id
 * @property WhatsAppApprovalStatus $status
 * @property string $body
 * @property string|null $error
 * @property Carbon|null $synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class MessengerTemplate extends Model
{
    /** @var list<string> */
    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => WhatsAppApprovalStatus::class,
            'synced_at' => 'datetime',
        ];
    }
}
