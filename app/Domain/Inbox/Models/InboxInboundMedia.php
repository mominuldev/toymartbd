<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A photo, video, voice note or file a customer sent (F1c). Written `pending` with the message, holding the
 * provider's reference (`source`); {@see \App\Domain\Inbox\Jobs\StoreInboundMedia} copies it to the PRIVATE
 * inbound disk (`inbox.media.inbound_disk`) — a customer's photo can show a face, an address or a payment
 * screen, so it is served only to staff with inbox.view, through the admin API, never by public URL.
 *
 * @property int $id
 * @property int $conversation_message_id
 * @property int $position
 * @property string $type image|video|audio|file
 * @property string $status pending|stored|failed
 * @property string|null $failure
 * @property string|null $source
 * @property string|null $disk
 * @property string|null $path
 * @property string|null $mime
 * @property string|null $filename
 * @property int|null $size_bytes
 * @property bool $voice
 * @property int $attempts
 * @property Carbon|null $stored_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ConversationMessage $message
 */
#[Table(name: 'inbox_inbound_media')]
final class InboxInboundMedia extends Model
{
    public const string PENDING = 'pending';

    public const string STORED = 'stored';

    public const string FAILED = 'failed';

    /** `failure` of a file deleted at the end of its retention period. */
    public const string EXPIRED = 'expired';

    /** Types a browser may show inline from our origin. Anything else is served as a download (no stored XSS). */
    public const array INLINE_MIMES = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp',
        'video/mp4', 'video/3gpp', 'video/quicktime', 'video/webm',
        'audio/mpeg', 'audio/mp4', 'audio/aac', 'audio/ogg', 'audio/amr', 'audio/wav', 'audio/webm', 'audio/x-m4a',
    ];

    /** @var list<string> */
    protected $fillable = ['conversation_message_id', 'position', 'type', 'status', 'failure', 'source', 'disk', 'path', 'mime', 'filename', 'size_bytes', 'voice', 'attempts', 'stored_at'];

    /** @var list<string> */
    protected $hidden = ['source'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => self::PENDING, 'voice' => false, 'attempts' => 0, 'position' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['position' => 'integer', 'size_bytes' => 'integer', 'voice' => 'boolean', 'attempts' => 'integer', 'stored_at' => 'datetime'];
    }

    /** @return BelongsTo<ConversationMessage, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(ConversationMessage::class, 'conversation_message_id');
    }

    /** The disk this file was saved on, even after the setting changed. */
    public function storageDisk(): string
    {
        return $this->disk ?? self::disk();
    }

    /** The disk new files are saved on. */
    public static function disk(): string
    {
        $disk = config('inbox.media.inbound_disk', 'local');

        return is_string($disk) && $disk !== '' ? $disk : 'local';
    }

    public function isStored(): bool
    {
        return $this->status === self::STORED && $this->path !== null && Storage::disk($this->storageDisk())->exists($this->path);
    }

    /** How a browser may show it: its real content decides once stored, not what the provider called it. */
    public function shownAs(): string
    {
        if ($this->status !== self::STORED) {
            return $this->type;
        }

        return $this->inline() ? explode('/', (string) $this->mime)[0] : 'file';
    }

    public function inline(): bool
    {
        return in_array((string) $this->mime, self::INLINE_MIMES, true);
    }
}
