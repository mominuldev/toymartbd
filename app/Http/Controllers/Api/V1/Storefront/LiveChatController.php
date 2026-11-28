<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Domain\Inbox\Actions\IdentifyLiveChatVisitor;
use App\Domain\Inbox\Actions\MarkLiveChatDelivered;
use App\Domain\Inbox\Actions\ReceiveLiveChatMessage;
use App\Domain\Inbox\Actions\RecordLiveChatPresence;
use App\Domain\Inbox\Actions\StartLiveChatSession;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\LiveChatSession;
use App\Domain\Inbox\Queries\LiveChatFeed;
use App\Domain\Inbox\Services\LiveChatSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Problems\ProblemDetails;
use App\Http\Problems\ProblemType;
use App\Http\Requests\Storefront\LiveChat\IdentifyLiveChatRequest;
use App\Http\Requests\Storefront\LiveChat\LeaveLiveChatMessageRequest;
use App\Http\Requests\Storefront\LiveChat\LiveChatConfigQuery;
use App\Http\Requests\Storefront\LiveChat\LiveChatMessagesQuery;
use App\Http\Requests\Storefront\LiveChat\LiveChatPresenceRequest;
use App\Http\Requests\Storefront\LiveChat\LiveChatRequest;
use App\Http\Requests\Storefront\LiveChat\LiveChatSessionRequest;
use App\Http\Requests\Storefront\LiveChat\LiveChatTypingRequest;
use App\Http\Requests\Storefront\LiveChat\SendLiveChatMessageRequest;
use App\Http\Requests\Storefront\LiveChat\StartLiveChatRequest;
use App\Http\Requests\Storefront\OrderTrackRequest;
use App\Http\Resources\Storefront\LiveChat\LiveChatConfigResource;
use App\Http\Resources\Storefront\LiveChat\LiveChatFeedResource;
use App\Http\Resources\Storefront\LiveChat\LiveChatMessageResource;
use App\Http\Resources\Storefront\LiveChat\LiveChatSessionResource;
use App\Http\Resources\Storefront\StorefrontOrderResource;
use App\Support\DhakaDate;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The storefront live-chat widget's API (docs/api/live-chat.md, owner decisions 2026-11-28/29).
 * Called ONLY by the Next.js server with its storefront token (rule 28) — the browser never holds a
 * credential: the visitor's chat token lives in an httpOnly cookie on the storefront and is
 * forwarded as `X-Chat-Session`, with the visitor's IP (`X-Forwarded-For`, trusted only from
 * TRUSTED_PROXIES), user agent (`User-Agent`) and browser Origin (`X-Visitor-Origin`).
 *
 * Every endpoint but the config needs live chat switched on (409 otherwise) and an allowed Origin
 * (403), and is rate limited per session and per IP (429 with `Retry-After`).
 */
final class LiveChatController extends ApiController
{
    /** `GET /live-chat/config` — the widget's public settings in one language. */
    #[OpenApiResponse(400, 'An unknown query parameter (`bad-request`)')]
    public function config(LiveChatConfigQuery $request, LiveChatSettings $settings): LiveChatConfigResource
    {
        $locale = $request->locale();
        $all = $settings->all();
        $opens = $settings->nextOpening();
        $backAt = $opens === null ? null : self::backAt($opens, $locale);

        return new LiveChatConfigResource([
            'enabled' => $all['enabled'],
            'locale' => $locale,
            'team_name' => $all['team_name'][$locale],
            'greeting' => $all['greeting'][$locale],
            'quick_questions' => array_keys(array_filter($all['quick_questions'])),
            'ask_identity' => $all['ask_identity'],
            'online' => $opens === null,
            'back_at' => $opens?->toIso8601String(),
            'offline_message' => $backAt === null ? null : str_replace('{back_at}', $backAt, $all['offline_message'][$locale]),
            'hide_on_checkout' => $all['hide_on_checkout'],
        ]);
    }

    /**
     * `POST /live-chat/session` — start a session (201, with its `token`, shown once) or resume the
     * one `X-Chat-Session` names (200, no token). An unknown or expired token starts a new one.
     */
    #[HeaderParameter('X-Chat-Session', 'The visitor token from a previous start, to resume.', type: 'string', required: false)]
    #[HeaderParameter('X-Visitor-Origin', "The visitor's browser Origin; checked against Allowed websites.", type: 'string', required: false)]
    #[OpenApiResponse(403, 'The Origin is not an allowed website (`forbidden`)')]
    #[OpenApiResponse(409, 'Live chat is switched off (`conflict`)')]
    #[OpenApiResponse(429, 'Too many new sessions from this client (`too-many-requests`)')]
    public function start(StartLiveChatRequest $request, StartLiveChatSession $start, LiveChatSettings $settings): JsonResponse
    {
        $c = $request->context();
        ['session' => $session, 'token' => $token] = $start->handle($request->token(), $c['locale'], $c['path'], $c['referrer'], $c['utm_source'], $c['user_agent'], $c['own_hosts']);

        return LiveChatSessionResource::of($session, $settings->isOpen(), $token)->response()->setStatusCode($token === null ? 200 : 201);
    }

    /** `PUT /live-chat/identity` — the visitor's optional name and mobile (rule 30, stored E.164). */
    #[HeaderParameter('X-Chat-Session', 'The visitor token.', type: 'string', required: true)]
    #[OpenApiResponse(404, 'Unknown or expired session (`not-found`)')]
    #[OpenApiResponse(409, 'Live chat is off, or the shop does not ask who visitors are (`conflict`)')]
    #[OpenApiResponse(422, 'No name and no phone, or the phone is not a Bangladeshi mobile 013–019 (`validation-error`)')]
    public function identify(IdentifyLiveChatRequest $request, IdentifyLiveChatVisitor $identify, LiveChatSettings $settings): LiveChatSessionResource
    {
        $session = $identify->handle($request->chatSession(), $request->visitorName(), $request->phoneE164());

        return LiveChatSessionResource::of($session, $settings->isOpen());
    }

    /**
     * `POST /live-chat/messages` — a visitor message. 201 the first time; a retry with the same
     * `client_message_id` returns the stored message with 200, never a copy.
     */
    #[HeaderParameter('X-Chat-Session', 'The visitor token.', type: 'string', required: true)]
    #[OpenApiResponse(404, 'Unknown or expired session (`not-found`)')]
    #[OpenApiResponse(409, 'Live chat is switched off (`conflict`)')]
    #[OpenApiResponse(429, 'Too many messages (`too-many-requests`)')]
    public function send(SendLiveChatMessageRequest $request, ReceiveLiveChatMessage $receive): JsonResponse
    {
        ['message' => $message, 'created' => $created] = $receive->handle($request->chatSession(), $request->clientMessageId(), $request->body());

        return self::visitorLine($message)->response()->setStatusCode($created ? 201 : 200);
    }

    /** `GET /live-chat/messages?after={id}` — new lines since `after`; shop lines returned are marked delivered. */
    #[HeaderParameter('X-Chat-Session', 'The visitor token.', type: 'string', required: true)]
    #[OpenApiResponse(400, 'An unknown query parameter (`bad-request`)')]
    #[OpenApiResponse(404, 'Unknown or expired session (`not-found`)')]
    public function messages(LiveChatMessagesQuery $request, LiveChatFeed $feed, MarkLiveChatDelivered $deliver, LiveChatSettings $settings): LiveChatFeedResource
    {
        $session = $request->chatSession();
        $page = $feed->after($session, $request->cursor());
        $deliver->handle($session, $page['delivered']);

        return new LiveChatFeedResource([
            'messages' => $page['messages'],
            'next_after' => $page['next_after'],
            'shop_typing' => $session->shopTyping(),
            'online' => $settings->isOpen(),
        ]);
    }

    /** `POST /live-chat/presence` — heartbeat: the page the visitor is on. 204. */
    #[HeaderParameter('X-Chat-Session', 'The visitor token.', type: 'string', required: true)]
    #[OpenApiResponse(404, 'Unknown or expired session (`not-found`)')]
    public function presence(LiveChatPresenceRequest $request, RecordLiveChatPresence $presence): Response
    {
        $c = $request->context();
        $presence->visit($request->chatSession(), $c['path'], $c['referrer'], $c['utm_source'], $c['locale'], $c['user_agent'], $c['own_hosts']);

        return response()->noContent();
    }

    /** `POST /live-chat/typing` — `{typing}`; staff see "visitor is typing". 204. */
    #[HeaderParameter('X-Chat-Session', 'The visitor token.', type: 'string', required: true)]
    #[OpenApiResponse(404, 'Unknown or expired session (`not-found`)')]
    public function typing(LiveChatTypingRequest $request, RecordLiveChatPresence $presence): Response
    {
        $presence->typing($request->chatSession(), $request->boolean('typing'));

        return response()->noContent();
    }

    /** `POST /live-chat/leave` — the visitor closed the tab or left the store. 204. */
    #[HeaderParameter('X-Chat-Session', 'The visitor token.', type: 'string', required: true)]
    #[OpenApiResponse(404, 'Unknown or expired session (`not-found`)')]
    public function leave(LiveChatSessionRequest $request, RecordLiveChatPresence $presence): Response
    {
        $presence->left($request->chatSession());

        return response()->noContent();
    }

    /**
     * `POST /live-chat/leave-message` — the out-of-hours form: the message, and optionally a name and
     * mobile for a call back. Creates (or extends) the conversation. 201, or 200 on a retry.
     */
    #[HeaderParameter('X-Chat-Session', 'The visitor token.', type: 'string', required: true)]
    #[OpenApiResponse(404, 'Unknown or expired session (`not-found`)')]
    #[OpenApiResponse(422, 'Empty message or an invalid phone (`validation-error`)')]
    #[OpenApiResponse(429, 'Too many messages (`too-many-requests`)')]
    public function leaveMessage(LeaveLiveChatMessageRequest $request, IdentifyLiveChatVisitor $identify, ReceiveLiveChatMessage $receive): JsonResponse
    {
        $session = $request->chatSession();
        if ($request->visitorName() !== null || $request->phoneE164() !== null) {
            $session = $identify->handle($session, $request->visitorName(), $request->phoneE164());
        }
        ['message' => $message, 'created' => $created] = $receive->handle($session, $request->clientMessageId(), $request->body(), offline: true);

        return self::visitorLine($message)->response()->setStatusCode($created ? 201 : 200);
    }

    /**
     * `POST /live-chat/orders/track` — "Where is my order" inside the chat: `{number, phone}` exactly
     * as on the tracking page (rule 22: the order number PLUS the phone's last 4 digits or the full
     * number). The result card is the tracking page's answer; any mismatch is the same 404, never a
     * hint which part was wrong.
     */
    #[HeaderParameter('X-Chat-Session', 'The visitor token.', type: 'string', required: true)]
    #[OpenApiResponse(404, 'Unknown session, or no order matches that number and phone (`not-found`)')]
    #[OpenApiResponse(422, 'A field is empty or malformed (`validation-error`)')]
    #[OpenApiResponse(429, 'Too many look-ups (`too-many-requests`)')]
    public function trackOrder(OrderTrackRequest $request): StorefrontOrderResource|JsonResponse
    {
        $token = $request->header(LiveChatRequest::SESSION_HEADER);
        if (LiveChatSession::findByToken(is_string($token) ? $token : null) === null) {
            throw new NotFoundHttpException('No live chat session for this token; start a new one.');
        }

        $order = OrderController::tracked($request);
        if ($order === null) {
            return ProblemDetails::make(ProblemType::NotFound, (string) __('checkout.track.not_found'))->toResponse($request);
        }

        return StorefrontOrderResource::forTracking($order);
    }

    private static function visitorLine(ConversationMessage $message): LiveChatMessageResource
    {
        return new LiveChatMessageResource([
            'id' => $message->id,
            'from' => 'visitor',
            'sender_name' => null,
            'body' => (string) $message->body,
            'card' => null,
            'at' => ($message->provider_sent_at ?? $message->created_at)?->toIso8601String(),
        ]);
    }

    /** "today at 9:00 am" / "tomorrow at 9:00 am" — Western digits in both languages (rule 36). */
    private static function backAt(CarbonImmutable $at, string $locale): string
    {
        $today = CarbonImmutable::now(DhakaDate::zone())->isSameDay($at);
        $time = $at->format('g:i a');
        $out = $today ? __('ai_inbox.today_at', ['time' => $time], $locale) : __('ai_inbox.tomorrow_at', ['time' => $time], $locale);

        return is_string($out) ? $out : $time;
    }
}
