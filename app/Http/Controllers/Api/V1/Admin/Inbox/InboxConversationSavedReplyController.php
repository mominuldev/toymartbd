<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Inbox;

use App\Domain\Inbox\Actions\SendSavedReply;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Queries\SavedReplyList;
use App\Domain\Inbox\Queries\TeachOffer;
use App\Domain\Inbox\Services\SavedReplyRenderer;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Inbox\SendSavedReplyRequest;
use App\Http\Requests\Admin\Reports\ReportQuery;
use App\Http\Resources\Admin\Inbox\InboxMessageResource;
use App\Http\Resources\Admin\Inbox\RenderedSavedReplyResource;
use App\Http\Resources\Admin\Inbox\SavedReplyTeachOfferResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The composer's `/` picker (Figma B · 49): saved replies filled in for one conversation, and
 * sending the one staff picked. inbox.reply (ConversationPolicy::reply).
 */
final class InboxConversationSavedReplyController extends ApiController
{
    /**
     * `GET /inbox/conversations/{conversation}/saved-replies` — up to 8, best match first (shortcut,
     * then name, then text; most used first), each filled in for this conversation's customer.
     */
    #[QueryParameter('filter[search]', 'What was typed after `/`.', type: 'string')]
    #[OpenApiResponse(400, 'Unlisted parameter or filter (`bad-request`)')]
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function index(Request $request, Conversation $conversation, SavedReplyList $list, SavedReplyRenderer $renderer): AnonymousResourceCollection
    {
        $this->authorize('reply', $conversation);
        $query = ReportQuery::from($request, ['search']);
        /** @var User $user */
        $user = $request->user();
        $conversation->loadMissing('customer');

        return RenderedSavedReplyResource::collection(array_map(
            static fn (SavedReply $reply): array => ['reply' => $reply, 'rendered' => $renderer->render($reply, $conversation)],
            $list->picker($user, $query->search()),
        ));
    }

    /**
     * `POST /inbox/conversations/{conversation}/saved-replies/{savedReply}/send` — the composer's
     * text as one reply, then the reply's product cards; 202, sent by queued jobs. `meta.teach`
     * (F4): when not null, the composer offers to add the customer's latest message to this reply
     * as a line (`POST /inbox/saved-replies/{id}/triggers`).
     */
    #[OpenApiResponse(409, 'Outside the 24-hour window, the reply is archived, or a product is no longer on the store (`conflict`) — nothing was queued')]
    #[OpenApiResponse(422, 'The text still holds an unfilled blank (`validation-error`)')]
    public function send(SendSavedReplyRequest $request, Conversation $conversation, SavedReply $savedReply, SendSavedReply $send, TeachOffer $offer): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $messages = $send->handle($conversation->loadMissing('customer'), $savedReply, $user, $request->text());
        // F4: offer to teach this reply the customer's latest message (a shared reply the viewer manages).
        $teach = $offer->after($conversation, $savedReply, $user->can('update', $savedReply));

        return InboxMessageResource::collection(array_map(static fn (ConversationMessage $m): ConversationMessage => $m->load('sender:id,name'), $messages))
            ->additional(['meta' => ['teach' => $teach === null ? null : new SavedReplyTeachOfferResource($teach)]])
            ->response()->setStatusCode(202);
    }
}
