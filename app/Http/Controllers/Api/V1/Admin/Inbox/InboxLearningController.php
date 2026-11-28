<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Inbox;

use App\Domain\Inbox\Actions\AddSavedReplyTrigger;
use App\Domain\Inbox\Actions\DismissUnansweredQuestion;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Models\UnansweredQuestion;
use App\Domain\Inbox\Queries\SavedReplySuggestions;
use App\Domain\Inbox\Queries\UnansweredQuestionList;
use App\Domain\Inbox\Services\SavedReplyRenderer;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Inbox\AddSavedReplyTriggerRequest;
use App\Http\Requests\Admin\Inbox\AddUnansweredQuestionToReplyRequest;
use App\Http\Requests\Admin\Inbox\DismissUnansweredQuestionRequest;
use App\Http\Requests\Admin\Reports\ReportQuery;
use App\Http\Resources\Admin\Inbox\RenderedSavedReplyResource;
use App\Http\Resources\Admin\Inbox\SavedReplyResource;
use App\Http\Resources\Admin\Inbox\UnansweredQuestionResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * The free learning loop (docs/_design/10-inbox-free-replies.md, F4): the questions no saved reply
 * answered for free, taught to a reply in one click; one more line for a reply from the composer;
 * and the composer's suggested replies, by word overlap (no AI). Read inbox.view, act
 * inbox.manage_saved_replies (UnansweredQuestionPolicy, SavedReplyPolicy); suggestions inbox.reply.
 */
final class InboxLearningController extends ApiController
{
    /**
     * `GET /inbox/unanswered-questions` — up to 50 questions not dismissed, asked in the last 30
     * days. `sort=count` (default, most asked first) or `sort=recent`. Anything unlisted is a 400.
     * `meta.can_manage`: the viewer may dismiss and add lines.
     */
    #[QueryParameter('filter[search]', 'Words in the question.', type: 'string')]
    #[QueryParameter('sort', '`count` (default) or `recent`.', type: 'string')]
    #[OpenApiResponse(400, 'Unlisted parameter, filter or sort (`bad-request`)')]
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function index(Request $request, UnansweredQuestionList $list): AnonymousResourceCollection
    {
        $this->authorize('viewAny', UnansweredQuestion::class);
        $query = ReportQuery::from($request, ['search'], ['sort']);
        /** @var 'count'|'recent' $sort */
        $sort = $query->choice('sort', ['count', 'recent'], 'count');
        /** @var User $user */
        $user = $request->user();

        return UnansweredQuestionResource::collection($list->top($sort, $query->search()))
            ->additional(['meta' => ['can_manage' => $user->can('create', [SavedReply::class, true])]]);
    }

    /** `POST /inbox/unanswered-questions/{unansweredQuestion}/dismiss` — 204. It comes back after 3 more asks. */
    #[OpenApiResponse(403, 'Missing inbox.manage_saved_replies (`forbidden`)')]
    public function dismiss(DismissUnansweredQuestionRequest $request, UnansweredQuestion $unansweredQuestion, DismissUnansweredQuestion $dismiss): Response
    {
        $dismiss->handle($unansweredQuestion);

        return response()->noContent();
    }

    /**
     * `POST /inbox/unanswered-questions/{unansweredQuestion}/add-to-reply` — the question becomes an
     * exact line of the shared reply, and leaves the list. Returns the reply.
     */
    #[OpenApiResponse(403, 'Missing inbox.manage_saved_replies (`forbidden`)')]
    #[OpenApiResponse(422, 'The reply is private or archived, the line is only a greeting, another reply already answers it, or the reply has all its lines (`validation-error`)')]
    public function addToReply(AddUnansweredQuestionToReplyRequest $request, UnansweredQuestion $unansweredQuestion, AddSavedReplyTrigger $add): SavedReplyResource
    {
        return new SavedReplyResource($add->handle($request->reply(), $unansweredQuestion->sample, $unansweredQuestion, self::uid($request), 'saved_reply_id'));
    }

    /** `POST /inbox/saved-replies/{savedReply}/triggers` — one more exact line for a shared reply. Returns the reply. */
    #[OpenApiResponse(403, 'Missing inbox.manage_saved_replies (`forbidden`)')]
    #[OpenApiResponse(422, 'The reply is private or archived, the line is only a greeting, another reply already answers it, or the reply has all its lines (`validation-error`)')]
    public function addTrigger(AddSavedReplyTriggerRequest $request, SavedReply $savedReply, AddSavedReplyTrigger $add): SavedReplyResource
    {
        return new SavedReplyResource($add->handle($savedReply, $request->string('text')->toString(), null, self::uid($request)));
    }

    /**
     * `GET /inbox/conversations/{conversation}/saved-reply-suggestions` — up to 3 saved replies the
     * viewer may send, ranked by the words they share with the customer's latest messages, each
     * filled in for this conversation like the `/` picker. Free: no AI.
     */
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function suggestions(Request $request, Conversation $conversation, SavedReplySuggestions $suggestions, SavedReplyRenderer $renderer): AnonymousResourceCollection
    {
        $this->authorize('reply', $conversation);
        ReportQuery::from($request, []);
        /** @var User $user */
        $user = $request->user();
        $conversation->loadMissing('customer');

        return RenderedSavedReplyResource::collection(array_map(
            static fn (SavedReply $reply): array => ['reply' => $reply, 'rendered' => $renderer->render($reply, $conversation)],
            $suggestions->for($user, $conversation),
        ));
    }

    private static function uid(Request $request): ?int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_int($id) ? $id : null;
    }
}
