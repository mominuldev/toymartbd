<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Inbox;

use App\Domain\Inbox\Actions\ArchiveSavedReply;
use App\Domain\Inbox\Actions\RestoreSavedReply;
use App\Domain\Inbox\Actions\SaveSavedReply;
use App\Domain\Inbox\Actions\UploadInboxMediaFile;
use App\Domain\Inbox\Contracts\ReplyShopFacts;
use App\Domain\Inbox\Enums\InboxMediaKind;
use App\Domain\Inbox\Enums\ReplyBlank;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Queries\SavedReplyList;
use App\Domain\Inbox\Services\SavedReplyMatcher;
use App\Domain\Inbox\Support\ReplyText;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Inbox\MatchSavedReplyRequest;
use App\Http\Requests\Admin\Inbox\SaveSavedReplyRequest;
use App\Http\Requests\Admin\Inbox\UploadInboxMediaFileRequest;
use App\Http\Requests\Admin\Reports\ReportQuery;
use App\Http\Resources\Admin\Inbox\InboxMediaFileResource;
use App\Http\Resources\Admin\Inbox\SavedReplyMatchResource;
use App\Http\Resources\Admin\Inbox\SavedReplyResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Inbox › Saved replies (docs/_design/10-inbox-free-replies.md, F1; Figma B · 48): the answers staff
 * send from any chat with `/`. Read with inbox.view (the team's and the viewer's own); a shared
 * reply is written with inbox.manage_saved_replies, a private one by its owner (SavedReplyPolicy).
 */
final class InboxSavedReplyController extends ApiController
{
    /**
     * `GET /inbox/saved-replies` — every reply the viewer may see, by name. Archived ones only with
     * `filter[archived]=1`. Anything not listed is a 400 (rule 16).
     */
    #[QueryParameter('filter[archived]', '1 = the archived replies instead.', type: 'string')]
    #[QueryParameter('filter[search]', 'Words in the name, shortcut or text.', type: 'string')]
    #[OpenApiResponse(400, 'Unlisted parameter or filter (`bad-request`)')]
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function index(Request $request, SavedReplyList $list): AnonymousResourceCollection
    {
        $this->authorize('viewAny', SavedReply::class);
        $query = ReportQuery::from($request, ['archived', 'search']);
        /** @var User $user */
        $user = $request->user();

        return SavedReplyResource::collection($list->all($user, $query->filterIn('archived', ['0', '1']) === '1', $query->search()))
            ->additional(['meta' => [
                'can_manage_shared' => $user->can('create', [SavedReply::class, true]),
                'can_create_own' => $user->can('create', [SavedReply::class, false]),
            ]]);
    }

    /**
     * `GET /inbox/saved-replies/blanks` — the blanks a text may name, `{key}`, grouped for the
     * "Add a blank" menu. `example` is the shop's current value (shop blanks only, in Bangla);
     * null when the shop has not set it — such a blank stays unfilled when used.
     */
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function blanks(ReplyShopFacts $facts): JsonResponse
    {
        $this->authorize('viewAny', SavedReply::class);
        $shop = $facts->values('bn');

        return response()->json(['data' => array_map(static fn (ReplyBlank $b): array => [
            'key' => $b->value,
            'group' => $b->group(),
            'example' => $b->group() === 'shop' ? ($shop[$b->value] ?? null) : null,
        ], ReplyBlank::cases())]);
    }

    /**
     * `POST /inbox/saved-replies/match` — would this customer message get a free answer (F2)? The
     * same matcher the inbox uses; only replies with `auto_send` on answer. Sends nothing.
     */
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function match(MatchSavedReplyRequest $request, SavedReplyMatcher $matcher): SavedReplyMatchResource
    {
        $text = $request->string('text')->toString();

        return new SavedReplyMatchResource(['match' => $matcher->match($text), 'filler' => ReplyText::isFiller($text)]);
    }

    /** `POST /inbox/saved-replies` — 201. */
    #[OpenApiResponse(403, 'A shared reply needs inbox.manage_saved_replies; a private one inbox.reply (`forbidden`)')]
    public function store(SaveSavedReplyRequest $request, SaveSavedReply $save): JsonResponse
    {
        return (new SavedReplyResource($save->handle(null, $request->values(), self::uid($request))))->response()->setStatusCode(201);
    }

    /** `PUT /inbox/saved-replies/{savedReply}` */
    #[OpenApiResponse(403, 'Not yours, or a shared reply without inbox.manage_saved_replies (`forbidden`)')]
    public function update(SaveSavedReplyRequest $request, SavedReply $savedReply, SaveSavedReply $save): SavedReplyResource
    {
        return new SavedReplyResource($save->handle($savedReply, $request->values(), self::uid($request)));
    }

    /** `POST /inbox/saved-replies/{savedReply}/archive` — out of the picker; kept, can be restored. */
    #[OpenApiResponse(403, 'Not yours, or a shared reply without inbox.manage_saved_replies (`forbidden`)')]
    public function archive(Request $request, SavedReply $savedReply, ArchiveSavedReply $archive): SavedReplyResource
    {
        $this->authorize('archive', $savedReply);

        return new SavedReplyResource($archive->handle($savedReply, self::uid($request)));
    }

    /** `POST /inbox/saved-replies/{savedReply}/restore` */
    #[OpenApiResponse(403, 'Not yours, or a shared reply without inbox.manage_saved_replies (`forbidden`)')]
    public function restore(Request $request, SavedReply $savedReply, RestoreSavedReply $restore): SavedReplyResource
    {
        $this->authorize('archive', $savedReply);

        return new SavedReplyResource($restore->handle($savedReply, self::uid($request)));
    }

    private static function uid(Request $request): ?int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_int($id) ? $id : null;
    }

    /**
     * `POST /inbox/saved-replies/media-files` (multipart: `kind`, `file`, `duration_ms`, `recorded`) — a voice
     * note or video for a saved reply (F1b), uploaded or recorded in the browser. Its id goes into an
     * `audio` / `video` message of the save. Photos come from the media library instead.
     */
    #[OpenApiResponse(403, 'May not write saved replies (`forbidden`)')]
    #[OpenApiResponse(422, 'Not an accepted audio/video type, or over 16 MB (`validation-error`)')]
    public function uploadMedia(UploadInboxMediaFileRequest $request, UploadInboxMediaFile $upload): JsonResponse
    {
        $file = $request->upload();
        $userId = $request->user()?->getAuthIdentifier();
        $duration = $request->input('duration_ms');

        $stored = $upload->handle(
            (string) $file->getRealPath(),
            $file->getClientOriginalName(),
            InboxMediaKind::from($request->string('kind')->toString()),
            is_numeric($duration) ? (int) $duration : null,
            $request->boolean('recorded'),
            is_int($userId) ? $userId : null,
        );

        return (new InboxMediaFileResource($stored))->response()->setStatusCode(201);
    }
}
