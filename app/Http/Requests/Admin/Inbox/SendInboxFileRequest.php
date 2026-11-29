<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Drivers\WhatsAppCloudDriver;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\InboxMediaFile;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/**
 * `POST /inbox/conversations/{conversation}/files` — a one-off photo, video or voice note attached in the
 * composer (F1c), with an optional text before it. Needs inbox.reply. The file was uploaded through
 * `POST /inbox/saved-replies/media-files`.
 */
final class SendInboxFileRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $conversation = $this->route('conversation');

        return $conversation instanceof Conversation && ($this->user()?->can('reply', $conversation) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'inbox_media_file_id' => ['required', 'integer', Rule::exists('inbox_media_files', 'id')],
            /** Sent first, as its own message. */
            'body' => ['nullable', 'string', 'max:'.WhatsAppCloudDriver::MAX_BODY],
        ];
    }

    public function mediaFile(): InboxMediaFile
    {
        return InboxMediaFile::query()->findOrFail($this->integer('inbox_media_file_id'));
    }
}
