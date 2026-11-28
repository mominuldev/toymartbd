<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Ai;

use App\Domain\Ai\Enums\AiProvider;
use App\Domain\Ai\Inbox\AutoReply\AutoReplyWriter;
use App\Domain\Ai\Services\AiSettings;
use App\Domain\Catalog\DTOs\ProductListingFilters;
use App\Domain\Catalog\Services\ProductListing;
use App\Domain\Fulfilment\Services\DeliveryChargeResolver;
use App\Domain\Inbox\Actions\UpdateAutoReplySettings;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Enums\SystemEvent;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\KnowledgeEntry;
use App\Domain\Inbox\Services\AutoReplySettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Ai\TestInboxAutoReplyRequest;
use App\Http\Requests\Admin\Ai\UpdateInboxAutoReplyRequest;
use App\Http\Resources\Admin\Ai\InboxAutoReplyResource;
use App\Http\Resources\Admin\Ai\InboxAutoReplyTestResource;
use App\Models\Enums\Permission;
use Carbon\CarbonInterface;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;
use Throwable;

/** Integrations › AI › Auto-reply (Figma B · 45). Read: settings.view. Write: settings.manage_integrations. */
final class InboxAutoReplyController extends ApiController
{
    /** `GET /settings/inbox-auto-reply` */
    #[OpenApiResponse(403, 'Missing settings.view (`forbidden`)')]
    public function show(Request $request, AutoReplySettings $settings, AiSettings $ai): InboxAutoReplyResource
    {
        $this->authorize(Permission::SettingsView->value);

        return self::view($request, $settings, $ai);
    }

    /** `PUT /settings/inbox-auto-reply` */
    #[OpenApiResponse(403, 'Missing settings.manage_integrations (`forbidden`)')]
    public function update(UpdateInboxAutoReplyRequest $request, UpdateAutoReplySettings $update, AutoReplySettings $settings, AiSettings $ai): InboxAutoReplyResource
    {
        $id = $request->user()?->getAuthIdentifier();
        $update->handle($request->values(), is_int($id) ? $id : null);

        return self::view($request, $settings, $ai);
    }

    /**
     * `POST /settings/inbox-auto-reply/test` — dry run: what the AI would answer to `message`,
     * with the facts it used. NEVER sends or stores a message; works whether or not auto-reply is on.
     * 503 `ai-unavailable` when no provider is connected or the cap is reached.
     */
    #[OpenApiResponse(403, 'Missing settings.manage_integrations (`forbidden`)')]
    #[OpenApiResponse(503, 'No AI provider, cap reached or the provider failed (`ai-unavailable`)')]
    public function test(TestInboxAutoReplyRequest $request, AutoReplyWriter $writer): InboxAutoReplyTestResource
    {
        $id = $request->user()?->getAuthIdentifier();
        [$decision, $facts] = $writer->dryRun($request->string('message')->toString(), is_int($id) ? $id : null);

        return new InboxAutoReplyTestResource(['decision' => $decision, 'used' => self::used($facts)]);
    }

    /**
     * "Why this answer": the facts in plain words.
     *
     * @param  array<string, mixed>  $facts
     * @return list<string>
     */
    private static function used(array $facts): array
    {
        $used = [];
        foreach (is_array($facts['products'] ?? null) ? $facts['products'] : [] as $p) {
            if (is_array($p)) {
                $used[] = implode(' · ', array_filter([$p['name'] ?? null, $p['price_from'] ?? null, $p['stock'] ?? null], 'is_string'));
            }
        }
        $delivery = $facts['delivery'] ?? null;
        if (is_array($delivery)) {
            foreach (is_array($delivery['zones'] ?? null) ? $delivery['zones'] : [] as $z) {
                if (is_array($z)) {
                    $used[] = __('inbox.auto_reply.delivery_zone', ['zone' => $z['zone'] ?? '', 'charge' => $z['charge'] ?? '', 'days' => $z['days'] ?? '']);
                }
            }
            $district = $delivery['customer_district'] ?? null;
            if (is_array($district)) {
                $used[] = __('inbox.auto_reply.district', ['name' => $district['name'] ?? '', 'zone' => $district['zone'] ?? '']);
            }
        }
        foreach (is_array($facts['knowledge'] ?? null) ? $facts['knowledge'] : [] as $k) {
            if (is_array($k) && is_string($k['title'] ?? null)) {
                $used[] = __('inbox.auto_reply.knowledge', ['title' => $k['title']]);
            }
        }
        if (is_string($facts['shop_notes'] ?? null)) {
            $used[] = __('inbox.auto_reply.notes');
        }

        return array_map(static fn (mixed $s): string => is_string($s) ? $s : '', $used);
    }

    /** Median seconds from a customer's message to the AI reply that answered it (sent ones, last 7 days). */
    private static function medianAi(CarbonInterface $since): ?int
    {
        $replies = ConversationMessage::query()
            ->where('direction', MessageDirection::Out->value)
            ->where('meta->author', 'ai')
            ->where('meta->holding', false)
            ->whereNotNull('sent_at')
            ->where('created_at', '>=', $since)
            ->latest('id')->limit(2000)->get(['id', 'meta', 'sent_at']);
        $inbound = ConversationMessage::query()->whereIn('id', $replies->map(static fn (ConversationMessage $m): int => is_int($m->meta['ai_for'] ?? null) ? $m->meta['ai_for'] : 0))->get(['id', 'created_at'])->keyBy('id');

        $gaps = [];
        foreach ($replies as $reply) {
            $in = $inbound->get(is_int($reply->meta['ai_for'] ?? null) ? $reply->meta['ai_for'] : 0);
            if ($in !== null && $in->created_at !== null && $reply->sent_at !== null) {
                $gaps[] = max(0, $reply->sent_at->getTimestamp() - $in->created_at->getTimestamp());
            }
        }

        return self::median($gaps);
    }

    /** Median seconds from a customer's message to a staff member's first reply after it (last 7 days). */
    private static function medianHumans(CarbonInterface $since): ?int
    {
        $rows = ConversationMessage::query()
            ->whereIn('kind', MessageKind::sentValues())
            ->where('created_at', '>=', $since)
            ->orderBy('conversation_id')->orderBy('id')
            ->limit(5000)
            ->get(['id', 'conversation_id', 'direction', 'sender_user_id', 'created_at']);

        $gaps = [];
        $waiting = [];
        foreach ($rows as $m) {
            if ($m->direction === MessageDirection::In) {
                $waiting[$m->conversation_id] ??= $m->created_at?->getTimestamp();
            } elseif ($m->sender_user_id !== null && isset($waiting[$m->conversation_id]) && $m->created_at !== null) {
                $gaps[] = max(0, $m->created_at->getTimestamp() - (int) $waiting[$m->conversation_id]);
                unset($waiting[$m->conversation_id]);
            } else {
                unset($waiting[$m->conversation_id]); // answered by the AI
            }
        }

        return self::median($gaps);
    }

    /** @param  list<int>  $values */
    private static function median(array $values): ?int
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $mid = intdiv(count($values), 2);

        return count($values) % 2 === 1 ? $values[$mid] : intdiv($values[$mid - 1] + $values[$mid], 2);
    }

    /**
     * What the AI reads (Figma "Knowledge sources"): listed products, our delivery rate card.
     *
     * @return array{products: int, knowledge: int, rate_card: string|null}
     */
    private static function sources(DeliveryChargeResolver $rates): array
    {
        try {
            $courier = $rates->publishedRates()['courier']->name;
        } catch (Throwable) {
            $courier = null;
        }

        return [
            'products' => app(ProductListing::class)->count(new ProductListingFilters),
            'knowledge' => KnowledgeEntry::query()->where('is_active', true)->count(),
            'rate_card' => $courier,
        ];
    }

    private static function view(Request $request, AutoReplySettings $settings, AiSettings $ai): InboxAutoReplyResource
    {
        $rates = app(DeliveryChargeResolver::class);
        $since = now()->subDays(7);
        $replied = ConversationMessage::query()
            ->where('direction', MessageDirection::Out->value)
            ->where('meta->author', 'ai')
            ->where('meta->holding', false)
            ->whereIn('delivery_status', [DeliveryStatus::Sent->value, DeliveryStatus::Delivered->value, DeliveryStatus::Read->value])
            ->where('created_at', '>=', $since)
            ->distinct()
            ->count('conversation_id');

        $reasons = [];
        ConversationMessage::query()
            ->where('system_event', SystemEvent::AiHandedOver->value)
            ->where('created_at', '>=', $since)
            ->get(['meta'])
            ->each(function (ConversationMessage $m) use (&$reasons): void {
                $reason = is_string($m->meta['reason'] ?? null) ? $m->meta['reason'] : 'other';
                $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
            });

        $conversations = ConversationMessage::query()
            ->where('direction', MessageDirection::In->value)
            ->where('created_at', '>=', $since)
            ->distinct()
            ->count('conversation_id');

        $connected = false;
        foreach (AiProvider::cases() as $p) {
            $connected = $connected || $ai->connected($p);
        }

        return new InboxAutoReplyResource($settings->all() + [
            'provider_connected' => $connected,
            'stats' => [
                'conversations' => $conversations,
                'replied' => $replied,
                'handed_over' => array_sum($reasons),
                'reasons' => $reasons,
                'median_first_reply_seconds' => ['ai' => self::medianAi($since), 'humans' => self::medianHumans($since)],
            ],
            'sources' => self::sources($rates),
            'can' => ['update' => (bool) $request->user()?->can(Permission::SettingsManageIntegrations->value)],
        ]);
    }
}
