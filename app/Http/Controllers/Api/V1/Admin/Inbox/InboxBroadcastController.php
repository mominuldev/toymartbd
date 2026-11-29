<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Inbox;

use App\Domain\Inbox\Actions\CancelBroadcast;
use App\Domain\Inbox\Actions\SaveBroadcast;
use App\Domain\Inbox\Actions\ScheduleBroadcast;
use App\Domain\Inbox\Actions\SendBroadcastTest;
use App\Domain\Inbox\Actions\StartBroadcast;
use App\Domain\Inbox\Enums\BroadcastStatus;
use App\Domain\Inbox\Enums\ReplyState;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\InboxBroadcast;
use App\Domain\Inbox\Queries\BroadcastStats;
use App\Domain\Inbox\Services\BroadcastAudience;
use App\Domain\Inbox\Services\BroadcastWriter;
use App\Domain\Inbox\Services\ReplyWindow;
use App\Domain\Inbox\Services\SavedReplyRenderer;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Inbox\InboxBroadcastReachRequest;
use App\Http\Requests\Admin\Inbox\SaveInboxBroadcastRequest;
use App\Http\Requests\Admin\Inbox\ScheduleInboxBroadcastRequest;
use App\Http\Requests\Admin\Inbox\SendInboxBroadcastTestRequest;
use App\Http\Requests\Admin\Reports\ReportQuery;
use App\Http\Resources\Admin\Inbox\InboxBroadcastResource;
use App\Http\Resources\Admin\Inbox\InboxBroadcastTestChatResource;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Inbox › Broadcasts (docs/_design/10-inbox-free-replies.md §14, F9): one short message — a shared saved
 * reply, filled in per recipient on the server — to everyone who wrote in the last few hours, free inside
 * Meta's 24-hour window. Read with inbox.view; written, tested, sent, scheduled and cancelled with
 * marketing.send_campaigns AND inbox.reply (InboxBroadcastPolicy). Send now and Schedule need an
 * Idempotency-Key (rule 17) and a test sent first.
 */
final class InboxBroadcastController extends ApiController
{
    public const int PER_PAGE = 25;

    /**
     * `GET /inbox/broadcasts` — cursor-paginated. `filter[status]`: `drafts` (draft, scheduled and sending;
     * newest first) or `sent` (sent and cancelled; latest first). Default `drafts`.
     */
    #[QueryParameter('filter[status]', 'drafts or sent.', type: "'drafts'|'sent'")]
    #[QueryParameter('cursor', 'Opaque cursor from `meta.next_cursor`.', type: 'string')]
    #[OpenApiResponse(400, 'Unlisted filter (`bad-request`)')]
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function index(Request $request, BroadcastStats $stats): AnonymousResourceCollection
    {
        $this->authorize('viewAny', InboxBroadcast::class);
        $filtered = false;

        $query = QueryBuilder::for(InboxBroadcast::query()->with('savedReply'), $request)
            ->allowedFilters(AllowedFilter::callback('status', static function (Builder $query, mixed $value) use (&$filtered): void {
                $filtered = true;
                match ($value) {
                    'drafts' => $query->whereIn('status', [BroadcastStatus::Draft->value, BroadcastStatus::Scheduled->value, BroadcastStatus::Sending->value])->orderByDesc('id'),
                    'sent' => $query->whereIn('status', [BroadcastStatus::Sent->value, BroadcastStatus::Cancelled->value])->orderByDesc('id'),
                    default => throw new BadRequestHttpException('filter[status] must be one of: drafts, sent.'),
                };
            }));
        $builder = $query->getEloquentBuilder();
        if (! $filtered) {
            $builder->whereIn('status', [BroadcastStatus::Draft->value, BroadcastStatus::Scheduled->value, BroadcastStatus::Sending->value])->orderByDesc('id');
        }
        $page = $builder->cursorPaginate(self::PER_PAGE)->withQueryString();
        /** @var list<InboxBroadcast> $items */
        $items = $page->items();
        $counts = $stats->for(array_map(static fn (InboxBroadcast $b): int => $b->id, $items));
        foreach ($items as $b) {
            $b->stats = $counts[$b->id] ?? null;
        }

        return InboxBroadcastResource::collection($page)->additional(['meta' => [
            'can_send' => (bool) $request->user()?->can('create', InboxBroadcast::class),
        ]]);
    }

    /** `POST /inbox/broadcasts` — a new draft. */
    #[OpenApiResponse(403, 'Missing marketing.send_campaigns or inbox.reply (`forbidden`)')]
    public function store(SaveInboxBroadcastRequest $request, SaveBroadcast $save): JsonResponse
    {
        $broadcast = $save->handle(null, $request->values(), self::userId($request));

        return (new InboxBroadcastResource($broadcast->load('savedReply')))->response()->setStatusCode(201);
    }

    /** `GET /inbox/broadcasts/{broadcast}` — with its counts (skips by reason, replied, ordered). */
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function show(InboxBroadcast $broadcast, BroadcastStats $stats): InboxBroadcastResource
    {
        $this->authorize('view', $broadcast);

        return self::view($broadcast, $stats);
    }

    /** `PUT /inbox/broadcasts/{broadcast}` — a draft only (409 otherwise). Changing the reply clears the test. */
    #[OpenApiResponse(403, 'Missing marketing.send_campaigns or inbox.reply (`forbidden`)')]
    #[OpenApiResponse(409, 'No longer a draft (`conflict`)')]
    public function update(SaveInboxBroadcastRequest $request, InboxBroadcast $broadcast, SaveBroadcast $save, BroadcastStats $stats): InboxBroadcastResource
    {
        return self::view($save->handle($broadcast, $request->values(), self::userId($request)), $stats);
    }

    /**
     * `POST /inbox/broadcasts/reach` — the live count: "{n} people would receive this right now", the chats
     * the rules exclude by reason, and — with `saved_reply_id` — the reply filled in for the first recipient
     * (a blank sample when nobody would receive it). Sends nothing.
     *
     * @return array{count: int, excluded: array{not_customer: int, opted_out: int, automation_off: int, recently_broadcast: int}, sample: array{conversation_id: int, contact_name: string|null, channel: string}|null, preview: array{text: string, products: list<array{product_id: int, name: string, available: bool}>, missing: list<string>, ready: bool}|null}
     */
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function reach(InboxBroadcastReachRequest $request, BroadcastAudience $audience, SavedReplyRenderer $renderer): array
    {
        $reach = $audience->resolve($request->audience(), $request->broadcastId());
        $first = $reach->eligible[0] ?? null;
        $reply = BroadcastAudience::usableReply($request->replyId());
        $preview = null;
        if ($reply !== null) {
            $sample = $first ?? new Conversation(['channel' => $request->audience()['channels'][0] ?? 'whatsapp']);
            $rendered = $renderer->render($reply, $sample);
            $preview = ['text' => BroadcastWriter::textWithOptOut($rendered->text, $sample->locale()), 'products' => $rendered->products, 'missing' => $rendered->missing, 'ready' => $rendered->ready()];
        }
        /** @var array{not_customer: int, opted_out: int, automation_off: int, recently_broadcast: int} $excluded */
        $excluded = $reach->excludedCounts();

        return [
            'count' => $reach->count(),
            'excluded' => $excluded,
            'sample' => $first === null ? null : ['conversation_id' => $first->id, 'contact_name' => $first->contact_name, 'channel' => $first->channel->value],
            'preview' => $preview,
        ];
    }

    /**
     * `GET /inbox/broadcasts/test-chats` — chats a test may go to: on a broadcast channel with the window
     * open, latest first (20). `filter[search]` matches the contact name.
     */
    #[QueryParameter('filter[search]', 'Words in the contact name.', type: 'string')]
    #[OpenApiResponse(400, 'Unlisted parameter or filter (`bad-request`)')]
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function testChats(Request $request, ReplyWindow $window): AnonymousResourceCollection
    {
        $this->authorize('viewAny', InboxBroadcast::class);
        $search = ReportQuery::from($request, ['search'])->search();
        $hours = config('inbox.service_window_hours', 24);

        $chats = Conversation::query()
            ->whereIn('channel', BroadcastAudience::channelValues())
            ->where('last_inbound_at', '>', now()->subHours(is_int($hours) ? $hours : 24))
            ->when($search !== null && $search !== '', static fn (Builder $q) => $q->where('contact_name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $search).'%'))
            ->orderByDesc('last_inbound_at')
            ->limit(20)
            ->get()
            ->filter(static fn (Conversation $c): bool => $window->for($c)->state === ReplyState::Open)
            ->values();

        return InboxBroadcastTestChatResource::collection($chats);
    }

    /** `POST /inbox/broadcasts/{broadcast}/test` — send to one chat first; unlocks Send now and Schedule. Idempotency-Key required. */
    #[OpenApiResponse(403, 'Missing marketing.send_campaigns or inbox.reply (`forbidden`)')]
    #[OpenApiResponse(409, 'The chat is not on a broadcast channel or its window is not open, or the broadcast is not a draft (`conflict`)')]
    public function test(SendInboxBroadcastTestRequest $request, InboxBroadcast $broadcast, SendBroadcastTest $send, BroadcastStats $stats): InboxBroadcastResource
    {
        $conversation = Conversation::query()->with('customer')->findOrFail($request->conversationId());
        $send->handle($broadcast, $conversation, self::userId($request));

        return self::view($broadcast->refresh(), $stats);
    }

    /** `POST /inbox/broadcasts/{broadcast}/send` — send now. Idempotency-Key required; a test first (409 otherwise). */
    #[OpenApiResponse(403, 'Missing marketing.send_campaigns or inbox.reply (`forbidden`)')]
    #[OpenApiResponse(409, 'No test sent yet, or already started (`conflict`)')]
    public function send(Request $request, InboxBroadcast $broadcast, StartBroadcast $start, BroadcastStats $stats): InboxBroadcastResource
    {
        $this->authorize('send', $broadcast);

        return self::view($start->handle($broadcast), $stats);
    }

    /** `POST /inbox/broadcasts/{broadcast}/schedule` — at a Dhaka time. Idempotency-Key required; a test first (409 otherwise). */
    #[OpenApiResponse(403, 'Missing marketing.send_campaigns or inbox.reply (`forbidden`)')]
    #[OpenApiResponse(409, 'No test sent yet, or already started (`conflict`)')]
    public function schedule(ScheduleInboxBroadcastRequest $request, InboxBroadcast $broadcast, ScheduleBroadcast $schedule, BroadcastStats $stats): InboxBroadcastResource
    {
        return self::view($schedule->handle($broadcast, $request->scheduledAt(), self::userId($request)), $stats);
    }

    /** `POST /inbox/broadcasts/{broadcast}/cancel` — a scheduled or sending broadcast; the rest of the queue stops. */
    #[OpenApiResponse(403, 'Missing marketing.send_campaigns or inbox.reply (`forbidden`)')]
    #[OpenApiResponse(409, 'Not scheduled or sending (`conflict`)')]
    public function cancel(Request $request, InboxBroadcast $broadcast, CancelBroadcast $cancel, BroadcastStats $stats): InboxBroadcastResource
    {
        $this->authorize('cancel', $broadcast);

        return self::view($cancel->handle($broadcast, self::userId($request)), $stats);
    }

    private static function view(InboxBroadcast $broadcast, BroadcastStats $stats): InboxBroadcastResource
    {
        $broadcast->load('savedReply');
        $broadcast->stats = $stats->for([$broadcast->id])[$broadcast->id] ?? null;

        return new InboxBroadcastResource($broadcast);
    }

    private static function userId(Request $request): ?int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_int($id) ? $id : null;
    }
}
