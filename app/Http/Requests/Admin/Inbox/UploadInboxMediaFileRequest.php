<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Enums\InboxMediaKind;
use App\Domain\Inbox\Models\SavedReply;
use App\Http\Requests\ApiFormRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * `POST /inbox/saved-replies/media-files` (multipart) — a voice note or video for saved replies (F1b),
 * or a file of any kind attached once in the composer (F1c).
 * Anyone who may write a saved reply (a shared one with inbox.manage_saved_replies, their own with
 * inbox.reply). The type is checked by content in UploadInboxMediaFile; here only the size.
 */
final class UploadInboxMediaFileRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && ($user->can('create', [SavedReply::class, true]) || $user->can('create', [SavedReply::class, false]));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $max = (int) config('inbox.media.max_bytes', 16 * 1048576);

        return [
            /** `audio` (a voice note), `video`, or `image` (the composer only: a saved reply's photo is a media-library image). */
            'kind' => ['required', 'string', Rule::in(InboxMediaKind::values())],
            /** Audio: M4A, MP3, AAC, Ogg, WebM, WAV or AMR. Video: MP4. Image: JPEG, PNG, WebP or GIF (kept as a JPEG). At most 16 MB. */
            'file' => ['required', 'file', 'max:'.intdiv($max, 1024)],
            /** Length in milliseconds, as the browser measured it (display only). */
            'duration_ms' => ['nullable', 'integer', 'min:0', 'max:3600000'],
            /** True when it was recorded in the browser (named "voice-note-…"). */
            'recorded' => ['sometimes', 'boolean'],
        ];
    }

    public function upload(): UploadedFile
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile ? $file : throw new LogicException('Validated file missing.');
    }
}
