<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\SavedReplyMessageKind;
use App\Domain\Inbox\Enums\SavedReplyTriggerKind;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Models\SavedReplyMessage;
use App\Domain\Inbox\Support\ChatMedia;
use App\Http\Resources\ApiResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * One saved reply as written (Figma B · 48), blanks still `{key}`. `editable`: the viewer may
 * change or archive it (SavedReplyPolicy). Product messages carry the product's current name. F1b: an
 * `image` message carries its library image (`media`), a `video` / `audio` message its file (`file`, with
 * the channels that take its format).
 *
 * @property SavedReply $resource
 */
#[SchemaName('InboxSavedReply')]
final class SavedReplyResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;
        $user = $request->user();
        $updater = $r->updater;

        return [
            'id' => $r->id,
            'name' => $r->name,
            'shortcut' => $r->shortcut,
            /** @var string|null */
            'folder' => $r->folder,
            /** Every staff member may send it; false = private to its owner. */
            'shared' => $r->isShared(),
            'mine' => $user instanceof User && $r->owner_user_id === $user->id,
            'editable' => $user instanceof User && $user->can('update', $r),
            'archived' => $r->archived_at !== null,
            /** Answers matching customer messages by itself, free (F2). */
            'auto_send' => $r->auto_send,
            /** @var array{exact: list<string>, words: list<string>} The lines and word rules, as written. */
            'triggers' => [
                'exact' => $r->triggers->where('kind', SavedReplyTriggerKind::Exact)->pluck('raw')->values()->all(),
                'words' => $r->triggers->where('kind', SavedReplyTriggerKind::Words)->pluck('raw')->values()->all(),
            ],
            /** Answers matching Facebook comments by itself, free (F6). */
            'comment_enabled' => $r->comment_enabled,
            /** @var string|null The line under the comment; blanks {customer_name}, {post_product}, {post_link}. */
            'comment_public_text' => $r->comment_public_text,
            /** @var list<string> Other wordings, rotated. */
            'comment_variants' => $r->comment_variants ?? [],
            'use_count' => $r->use_count,
            /** @var string|null */
            'last_used_at' => $r->last_used_at?->toIso8601String(),
            /** @var array{id: int, name: string}|null */
            'updated_by' => $updater instanceof User ? ['id' => $updater->id, 'name' => $updater->name] : null,
            /** @var string|null */
            'updated_at' => $r->updated_at?->toIso8601String(),
            /** @var list<array{kind: 'text'|'product'|'image'|'video'|'audio', body: string|null, product: array{id: int, name: string}|null, media: array{id: int, url: string|null, filename: string}|null, file: array{id: int, kind: 'audio'|'video', url: string, mime: string, filename: string, size_bytes: int, duration_ms: int|null, channels: array{whatsapp: bool, messenger: bool, instagram: bool, live_chat: bool}}|null}> */
            'messages' => $r->messages->map(static fn (SavedReplyMessage $m): array => [
                'kind' => $m->kind->value,
                'body' => $m->kind === SavedReplyMessageKind::Text ? $m->body : null,
                'product' => $m->kind === SavedReplyMessageKind::Product && $m->product !== null
                    ? ['id' => $m->product->id, 'name' => $m->product->name]
                    : null,
                'media' => $m->kind === SavedReplyMessageKind::Image && $m->media !== null
                    ? ['id' => $m->media->id, 'url' => $m->media->url(480), 'filename' => $m->media->filename]
                    : null,
                'file' => $m->kind->usesMediaFile() && $m->mediaFile !== null
                    ? [
                        'id' => $m->mediaFile->id,
                        'kind' => $m->mediaFile->kind->value,
                        'url' => $m->mediaFile->url(),
                        'mime' => $m->mediaFile->mime,
                        'filename' => $m->mediaFile->filename,
                        'size_bytes' => $m->mediaFile->size_bytes,
                        'duration_ms' => $m->mediaFile->duration_ms,
                        'channels' => self::channels($m->mediaFile->kind->value, $m->mediaFile->mime),
                    ]
                    : null,
            ])->values()->all(),
        ];
    }

    /** @return array{whatsapp: bool, messenger: bool, instagram: bool, live_chat: bool} where a file of this type can be sent */
    public static function channels(string $type, string $mime): array
    {
        return [
            'whatsapp' => ChatMedia::accepts(InboxChannel::WhatsApp, $type, $mime),
            'messenger' => ChatMedia::accepts(InboxChannel::Messenger, $type, $mime),
            'instagram' => ChatMedia::accepts(InboxChannel::Instagram, $type, $mime),
            'live_chat' => ChatMedia::accepts(InboxChannel::LiveChat, $type, $mime),
        ];
    }
}
