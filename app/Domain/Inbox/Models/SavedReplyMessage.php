<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Models;

use App\Domain\Catalog\Media\Models\Media;
use App\Domain\Catalog\Models\Product;
use App\Domain\Inbox\Enums\SavedReplyMessageKind;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message of a {@see SavedReply}, replaced as a whole on every save.
 *
 * @property int $id
 * @property int $saved_reply_id
 * @property int $position
 * @property SavedReplyMessageKind $kind
 * @property string|null $body
 * @property int|null $product_id
 * @property int|null $media_id
 * @property int|null $inbox_media_file_id
 * @property-read Product|null $product
 * @property-read Media|null $media
 * @property-read InboxMediaFile|null $mediaFile
 */
#[Table(name: 'saved_reply_messages')]
final class SavedReplyMessage extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['saved_reply_id', 'position', 'kind', 'body', 'product_id', 'media_id', 'inbox_media_file_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['position' => 'integer', 'kind' => SavedReplyMessageKind::class, 'product_id' => 'integer', 'media_id' => 'integer', 'inbox_media_file_id' => 'integer'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * F1b: the library image of an `image` message.
     *
     * @return BelongsTo<Media, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /**
     * F1b: the voice note or video of an `audio` / `video` message.
     *
     * @return BelongsTo<InboxMediaFile, $this>
     */
    public function mediaFile(): BelongsTo
    {
        return $this->belongsTo(InboxMediaFile::class, 'inbox_media_file_id');
    }
}
