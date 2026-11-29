<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Models;

use App\Domain\Catalog\Services\MediaUrls;
use App\Domain\Inbox\Enums\InboxMediaKind;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A voice note or video for saved replies (F1b). The file is on the public media disk under an
 * unguessable name (`inbox/media/{ulid}.{ext}`) because Meta and WhatsApp fetch an attachment by URL.
 * A saved reply's photos come from the media library; `image` rows are one-off composer photos (F1c).
 *
 * @property int $id
 * @property InboxMediaKind $kind
 * @property string $path
 * @property string $mime
 * @property string $filename
 * @property int $size_bytes
 * @property int|null $duration_ms
 * @property bool $recorded
 * @property int|null $uploaded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table(name: 'inbox_media_files')]
final class InboxMediaFile extends Model
{
    /** @var list<string> */
    protected $fillable = ['kind', 'path', 'mime', 'filename', 'size_bytes', 'duration_ms', 'recorded', 'uploaded_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => InboxMediaKind::class, 'size_bytes' => 'integer', 'duration_ms' => 'integer', 'recorded' => 'boolean', 'uploaded_by' => 'integer'];
    }

    public function url(): string
    {
        return MediaUrls::url($this->path);
    }

    public function exists(): bool
    {
        return Storage::disk(MediaUrls::disk())->exists($this->path);
    }
}
