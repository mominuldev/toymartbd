<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Inbox;

use App\Domain\Customer\Models\Customer;
use App\Domain\Inbox\Actions\AssignConversation;
use App\Domain\Inbox\Actions\HandOverConversation;
use App\Domain\Inbox\Actions\LinkConversationCustomer;
use App\Domain\Inbox\Actions\MarkConversationRead;
use App\Domain\Inbox\Actions\MarkConversationUnread;
use App\Domain\Inbox\Actions\MarkNotCustomer;
use App\Domain\Inbox\Actions\SetConversationAi;
use App\Domain\Inbox\Actions\SetConversationStatus;
use App\Domain\Inbox\Actions\UnmarkNotCustomer;
use App\Domain\Inbox\Enums\ConversationStatus;
use App\Domain\Inbox\Enums\HandoverReason;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Queries\ConversationList;
use App\Domain\Ordering\Models\Order;
use App\Domain\Reporting\Queries\Customers\CustomerLedgerValues;
use App\Domain\Risk\Models\CustomerRiskProfile;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Inbox\AssignConversationRequest;
use App\Http\Requests\Admin\Inbox\LinkConversationCustomerRequest;
use App\Http\Requests\Admin\Inbox\SetConversationAiRequest;
use App\Http\Requests\Admin\Reports\ReportQuery;
use App\Http\Resources\Admin\Inbox\InboxConversationDetail;
use App\Http\Resources\Admin\Inbox\InboxConversationDetailResource;
use App\Http\Resources\Admin\Inbox\InboxConversationResource;
use App\Models\Enums\Permission;
use App\Models\User;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Unified inbox (P10, Figma B · 22 241:43115). Reads need inbox.view; assign, resolve and
 * reopen need inbox.reply. Conversations are never deleted. Replies and notes:
 * {@see InboxMessageController}.
 */
final class InboxConversationController extends ApiController
{
    public const int PER_PAGE = 30;

    private const array FILTERS = ['view', 'channel', 'status', 'search', 'customer_id'];

    /**
     * `GET /inbox/conversations` — cursor-paginated (`cursor`); newest activity first, except
     * `waiting` (and its alias `needs_human`): longest wait first. The F5 views: `waiting` (open,
     * waiting on a reply, not marked "Not a customer"), `unread`, `mine`, `open`, `done`
     * (resolved); `all` (no view filter, the default) stays for v1. `meta.counts` holds every
     * view's count (`waiting`, `unread`, `mine`, `open`, `done`, `all`, `needs_human`) under every
     * filter except `view`. Anything not listed is a 400 (rule 16). Phones are masked unless the
     * viewer holds customers.view_pii (rule 20).
     */
    #[QueryParameter('filter[view]', 'waiting|unread|mine|open|done (the tabs); all and needs_human (= waiting) are kept for v1.', type: 'string', default: 'all')]
    #[QueryParameter('filter[channel]', 'whatsapp|messenger|live_chat|web_form', type: 'string')]
    #[QueryParameter('filter[status]', 'open|resolved (both when absent).', type: 'string')]
    #[QueryParameter('filter[search]', 'A name, 4+ phone digits, or an order number prefix.', type: 'string')]
    #[QueryParameter('filter[customer_id]', "One customer's conversations (the customer details page's Conversations tab).", type: 'int')]
    #[QueryParameter('cursor', 'The `meta.next_cursor` of the previous page.', type: 'string')]
    #[OpenApiResponse(400, 'Unlisted parameter or filter, or an invalid value (`bad-request`)')]
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function index(Request $request, ConversationList $list): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Conversation::class);

        $query = ReportQuery::from($request, self::FILTERS, ['cursor']);
        $filters = [
            'view' => $query->filterIn('view', ConversationList::VIEWS) ?? 'all',
            'channel' => $query->filterIn('channel', InboxChannel::values()),
            'status' => $query->filterIn('status', ConversationStatus::values()),
            'search' => $query->search(),
            'customer_id' => $query->id('customer_id'),
        ];
        /** @var User $user */
        $user = $request->user();

        $page = $list->paginate($filters, $user->id, self::PER_PAGE)->withQueryString();

        return InboxConversationResource::collection($page)->additional(['meta' => [
            'counts' => $list->counts($filters, $user->id),
        ]]);
    }

    /**
     * `GET /inbox/conversations/{conversation}` — the thread header and the customer panel:
     * orders, OUR risk score labelled `ours` (rule 24), lifetime value and the last order —
     * all computed server-side. The panel is null without customers.view.
     */
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function show(Request $request, Conversation $conversation): InboxConversationDetailResource
    {
        $this->authorize('view', $conversation);

        return new InboxConversationDetailResource($this->detail($request, $conversation));
    }

    /** `POST /inbox/conversations/{conversation}/read` — clears the unread count; inbox.view. */
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function read(Request $request, Conversation $conversation, MarkConversationRead $action): InboxConversationDetailResource
    {
        $this->authorize('markRead', $conversation);

        return new InboxConversationDetailResource($this->detail($request, $action->handle($conversation)));
    }

    /** `POST /inbox/conversations/{conversation}/unread` — "Mark unread" (F5): the unread count becomes at least 1; inbox.view. */
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function unread(Request $request, Conversation $conversation, MarkConversationUnread $action): InboxConversationDetailResource
    {
        $this->authorize('markRead', $conversation);

        return new InboxConversationDetailResource($this->detail($request, $action->handle($conversation)));
    }

    /**
     * `POST /inbox/conversations/{conversation}/not-customer` — "Mark as not a customer" (F5): no
     * welcome, follow-ups or Waiting / nav-badge count for this chat; it stays in Open, Done and
     * Unread. Idempotent; inbox.reply.
     */
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function notCustomer(Request $request, Conversation $conversation, MarkNotCustomer $action): InboxConversationDetailResource
    {
        $this->authorize('reply', $conversation);
        /** @var User $user */
        $user = $request->user();

        return new InboxConversationDetailResource($this->detail($request, $action->handle($conversation, $user)));
    }

    /** `DELETE /inbox/conversations/{conversation}/not-customer` — "Mark as a customer" / Undo (F5). Idempotent; inbox.reply. */
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function customerAgain(Request $request, Conversation $conversation, UnmarkNotCustomer $action): InboxConversationDetailResource
    {
        $this->authorize('reply', $conversation);
        /** @var User $user */
        $user = $request->user();

        return new InboxConversationDetailResource($this->detail($request, $action->handle($conversation, $user)));
    }

    /**
     * `POST /inbox/conversations/{conversation}/customer` — link a Messenger / Instagram chat to a
     * customer by `customer_id` or `phone`; then order updates can go to this chat as Messenger
     * utility messages. Idempotent; inbox.reply + customers.view. 409 on another channel.
     */
    #[OpenApiResponse(403, 'Missing inbox.reply or customers.view (`forbidden`)')]
    #[OpenApiResponse(409, 'Not a Messenger or Instagram chat (`conflict`)')]
    public function linkCustomer(LinkConversationCustomerRequest $request, Conversation $conversation, LinkConversationCustomer $action): InboxConversationDetailResource
    {
        /** @var User $user */
        $user = $request->user();

        return new InboxConversationDetailResource($this->detail($request, $action->handle($conversation, $request->customer(), $user)));
    }

    /** `DELETE /inbox/conversations/{conversation}/customer` — remove that link. Idempotent; inbox.reply + customers.view. */
    #[OpenApiResponse(403, 'Missing inbox.reply or customers.view (`forbidden`)')]
    #[OpenApiResponse(409, 'Not a Messenger or Instagram chat (`conflict`)')]
    public function unlinkCustomer(Request $request, Conversation $conversation, LinkConversationCustomer $action): InboxConversationDetailResource
    {
        $this->authorize('reply', $conversation);
        $this->authorize(Permission::CustomersView->value);
        /** @var User $user */
        $user = $request->user();

        return new InboxConversationDetailResource($this->detail($request, $action->handle($conversation, null, $user)));
    }

    /** `POST /inbox/conversations/{conversation}/assign` — `{user_id}` or `{user_id: null}`; inbox.reply. */
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function assign(AssignConversationRequest $request, Conversation $conversation, AssignConversation $action): InboxConversationDetailResource
    {
        /** @var User $user */
        $user = $request->user();

        return new InboxConversationDetailResource($this->detail($request, $action->handle($conversation, $request->assignee(), $user)));
    }

    /** `POST /inbox/conversations/{conversation}/resolve` — inbox.reply. */
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function resolve(Request $request, Conversation $conversation, SetConversationStatus $action): InboxConversationDetailResource
    {
        return $this->setStatus($request, $conversation, $action, ConversationStatus::Resolved);
    }

    /** `POST /inbox/conversations/{conversation}/reopen` — inbox.reply. */
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function reopen(Request $request, Conversation $conversation, SetConversationStatus $action): InboxConversationDetailResource
    {
        return $this->setStatus($request, $conversation, $action, ConversationStatus::Open);
    }

    /** `POST /inbox/conversations/{conversation}/ai` — `{mode: auto|off}`: the chat's AI switch; inbox.reply. */
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function aiMode(SetConversationAiRequest $request, Conversation $conversation, SetConversationAi $action): InboxConversationDetailResource
    {
        /** @var User $user */
        $user = $request->user();

        return new InboxConversationDetailResource($this->detail($request, $action->mode($conversation, $request->mode(), $user)));
    }

    /** `POST /inbox/conversations/{conversation}/ai/take-over` — a person takes the chat; the AI stays silent until resolved or handed back. inbox.reply. */
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function takeOver(Request $request, Conversation $conversation, HandOverConversation $action): InboxConversationDetailResource
    {
        $this->authorize('reply', $conversation);
        /** @var User $user */
        $user = $request->user();
        $action->handle($conversation, HandoverReason::TakenOver, $user);

        return new InboxConversationDetailResource($this->detail($request, $conversation->refresh()));
    }

    /** `POST /inbox/conversations/{conversation}/ai/hand-back` — clears a pause or handover; the AI answers an unanswered customer message. inbox.reply. */
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function handBack(Request $request, Conversation $conversation, SetConversationAi $action): InboxConversationDetailResource
    {
        $this->authorize('reply', $conversation);
        /** @var User $user */
        $user = $request->user();

        return new InboxConversationDetailResource($this->detail($request, $action->handBack($conversation, $user)));
    }

    /**
     * `GET /inbox/assignees` — active staff who can reply (inbox.reply), for "Assign to…".
     *
     * @return array{data: list<array{id: int, name: string}>}
     */
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function assignees(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->checkPermissionTo(Permission::InboxReply->value), 403);

        $rows = User::query()->where('is_active', true)->orderBy('name')->get()
            ->filter(static fn (User $u): bool => $u->checkPermissionTo(Permission::InboxReply->value))
            ->map(static fn (User $u): array => ['id' => $u->id, 'name' => $u->name])
            ->values()
            ->all();

        return ['data' => $rows];
    }

    private function setStatus(Request $request, Conversation $conversation, SetConversationStatus $action, ConversationStatus $status): InboxConversationDetailResource
    {
        $this->authorize('resolve', $conversation);
        /** @var User $user */
        $user = $request->user();

        return new InboxConversationDetailResource($this->detail($request, $action->handle($conversation, $status, $user)));
    }

    private function detail(Request $request, Conversation $conversation): InboxConversationDetail
    {
        $conversation->loadMissing(['customer', 'assignee:id,name']);
        $customer = $conversation->customer;
        $user = $request->user();
        if (! $customer instanceof Customer || ! $user instanceof User || ! $user->checkPermissionTo(Permission::CustomersView->value)) {
            return new InboxConversationDetail($conversation, null, null, null, null);
        }

        return new InboxConversationDetail(
            $conversation,
            $customer,
            CustomerLedgerValues::forCustomer($customer->id)['lifetime_value'],
            CustomerRiskProfile::forPhone($customer->phone),
            Order::query()->where('customer_id', $customer->id)->with('items')->orderByDesc('created_at')->orderByDesc('id')->first(),
        );
    }
}
