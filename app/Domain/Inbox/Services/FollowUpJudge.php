<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Catalog\Enums\BrandStatus;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Product;
use App\Domain\Inbox\Enums\FollowUpSkipReason;
use App\Domain\Inbox\Enums\FollowUpTemperature;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxFollowUp;
use App\Domain\Inbox\Support\FollowUpLexicon;
use App\Domain\Inbox\Support\ReplyText;
use App\Domain\Ordering\Models\Order;
use Illuminate\Support\Carbon;

/**
 * Follow-up judging (F8) — rules only, no AI, no provider call.
 *
 *  - A **visit** starts with a customer message that comes after 24 hours or more without one (or
 *    their first message ever). It runs to their latest message.
 *  - **Temperature** from the visit's customer text ({@see FollowUpLexicon}) plus two facts: a product
 *    card we sent in the visit, or a catalogue product or brand name in their words, also count as
 *    "asked about a product".
 *  - **Skip reasons**, checked when judging and again before each reminder ({@see self::skipReason()}).
 */
final readonly class FollowUpJudge
{
    /** Judged this long after the customer's last message. */
    public const int JUDGE_AFTER_HOURS = 3;

    /** Hot: reminder 1 at +3 h, reminder 2 at +20 h. Warm: one reminder at +20 h. */
    public const int FIRST_HOT_HOURS = 3;

    public const int LATE_HOURS = 20;

    /** Never after this many hours from the customer's last message (Meta's window is 24). */
    public const int CAP_HOURS = 23;

    /** A gap this long without a customer message starts a new visit. */
    public const int VISIT_GAP_HOURS = 24;

    /** Catalogue look-up: words this long or longer, at most this many. */
    private const int CATALOGUE_MIN_LENGTH = 4;

    private const int CATALOGUE_MAX_WORDS = 10;

    /** "No" counts in the customer's last this many messages of the visit. */
    public const int SAID_NO_LAST = 3;

    public function __construct(
        private FollowUpSettings $settings,
        private FreeReplyGate $gate,
        private SavedReplyRenderer $renderer,
    ) {}

    /** When the conversation's current visit started; null when the customer never wrote. */
    public function visitStart(Conversation $conversation): ?Carbon
    {
        $start = null;
        ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', MessageDirection::In->value)
            ->orderByDesc('id')
            ->limit(500)
            ->get(['id', 'created_at'])
            ->each(function (ConversationMessage $m) use (&$start): bool {
                $at = $m->created_at;
                if ($at === null) {
                    return true;
                }
                if ($start instanceof Carbon && $at->lessThanOrEqualTo($start->copy()->subHours(self::VISIT_GAP_HOURS))) {
                    return false; // The gap before $start: the visit begins at $start.
                }
                $start = $at->copy();

                return true;
            });

        return $start;
    }

    /** The visit's temperature. */
    public function temperature(Conversation $conversation, Carbon $visitStart): FollowUpTemperature
    {
        $texts = $this->customerTexts($conversation, $visitStart);
        $all = implode("\n", $texts);
        $product = $this->sentProductCard($conversation, $visitStart) || $this->mentionsCatalogue($all);
        $intent = false;
        $price = false;
        foreach ($texts as $text) {
            $product = $product || FollowUpLexicon::asksProduct($text);
            $intent = $intent || FollowUpLexicon::asksIntent($text);
            $price = $price || FollowUpLexicon::asksPrice($text);
        }

        return FollowUpLexicon::temperature($product, $intent, $price);
    }

    /**
     * Why reminder `$step` (1-based) of this visit may not go at `$dueAt`; null = it may. Order matters
     * only for which reason is shown: the switches first, then the chat, then the reply.
     */
    public function skipReason(InboxFollowUp $followUp, Conversation $conversation, int $step, Carbon $dueAt): ?FollowUpSkipReason
    {
        $temperature = $followUp->temperature;

        return match (true) {
            ! $this->settings->enabled(), ! $this->settings->temperatureOn($temperature) => FollowUpSkipReason::Disabled,
            ! $this->settings->channelOn($conversation->channel) => FollowUpSkipReason::ChannelOff,
            self::notCustomer($conversation) => FollowUpSkipReason::NotCustomer,
            $this->teammateHasChat($conversation, $followUp->visit_started_at) => FollowUpSkipReason::TeammateHasChat,
            $this->orderedAt($conversation, $followUp->visit_started_at) !== null => FollowUpSkipReason::Ordered,
            $this->saidNo($conversation, $followUp->visit_started_at) => FollowUpSkipReason::SaidNo,
            ! $this->gate->stillAllowed($conversation) => FollowUpSkipReason::AutomationOff,
            $dueAt->greaterThanOrEqualTo($followUp->inbound_at->copy()->addHours(self::CAP_HOURS)) => FollowUpSkipReason::WindowClosing,
            ! $this->replyReady($temperature, $step, $conversation) => FollowUpSkipReason::ReplyNotReady,
            default => null,
        };
    }

    /** Staff marked the contact "not a customer" (F5). */
    public static function notCustomer(Conversation $conversation): bool
    {
        return $conversation->isNotCustomer();
    }

    /** A teammate owns the chat: assigned, or a staff member sent a message in this visit. */
    public function teammateHasChat(Conversation $conversation, Carbon $visitStart): bool
    {
        return $conversation->assigned_to !== null || ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->whereNotNull('sender_user_id')
            ->whereIn('kind', MessageKind::sentValues())
            ->where('created_at', '>=', $visitStart)
            ->exists();
    }

    /** When the linked customer first ordered after the visit started; null when they did not (or no customer is linked). */
    public function orderedAt(Conversation $conversation, Carbon $since): ?Carbon
    {
        if ($conversation->customer_id === null) {
            return null;
        }
        $at = Order::query()->where('customer_id', $conversation->customer_id)->where('created_at', '>=', $since)->min('created_at');

        return $at === null ? null : Carbon::parse(is_string($at) ? $at : (string) $at);
    }

    /** One of their last {@see self::SAID_NO_LAST} messages in the visit says no ("lagbe na", "দরকার নেই"). */
    public function saidNo(Conversation $conversation, Carbon $visitStart): bool
    {
        $texts = $this->customerTexts($conversation, $visitStart);
        foreach (array_slice($texts, -self::SAID_NO_LAST) as $text) {
            if (FollowUpLexicon::saysNo($text)) {
                return true;
            }
        }

        return false;
    }

    /** The reply for this step is chosen, shared, not archived and renders with every blank and product. */
    public function replyReady(FollowUpTemperature $temperature, int $step, Conversation $conversation): bool
    {
        $reply = FollowUpSettings::usable($this->settings->replyIdFor($temperature, $step));

        return $reply !== null && $this->renderer->render($reply, $conversation)->ready();
    }

    /** @return list<string> the customer's text messages in the visit, oldest first */
    private function customerTexts(Conversation $conversation, Carbon $visitStart): array
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', MessageDirection::In->value)
            ->where('kind', MessageKind::Text->value)
            ->where('created_at', '>=', $visitStart)
            ->whereNotNull('body')
            ->orderByDesc('id')
            ->limit(200)
            ->pluck('body')
            ->reverse()
            ->map(static fn (mixed $b): string => is_string($b) ? $b : '')
            ->values()
            ->all();
    }

    private function sentProductCard(Conversation $conversation, Carbon $visitStart): bool
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', MessageDirection::Out->value)
            ->where('created_at', '>=', $visitStart)
            ->where('meta->card->type', 'product')
            ->exists();
    }

    /** A brand name, or a word of an active product's name, in their text (whole words). */
    private function mentionsCatalogue(string $text): bool
    {
        $words = array_values(array_unique(array_filter(
            ReplyText::core($text),
            static fn (string $w): bool => mb_strlen($w) >= self::CATALOGUE_MIN_LENGTH && ! in_array($w, ReplyText::FILLER, true),
        )));
        if ($words === []) {
            return false;
        }
        $words = array_slice($words, 0, self::CATALOGUE_MAX_WORDS);

        $brands = Brand::query()->where('status', BrandStatus::Active->value)->get(['name', 'name_bn']);
        foreach ($brands as $brand) {
            foreach ([$brand->name, $brand->name_bn] as $name) {
                if (is_string($name) && $name !== '' && array_intersect(ReplyText::words($name), $words) !== []) {
                    return true;
                }
            }
        }

        $names = Product::query()
            ->where('status', ProductStatus::Active->value)
            ->where(static function ($q) use ($words): void {
                foreach ($words as $w) {
                    $q->orWhere('name', 'like', '%'.$w.'%')->orWhere('name_bn', 'like', '%'.$w.'%');
                }
            })
            ->limit(20)
            ->get(['name', 'name_bn']);
        foreach ($names as $product) {
            $productWords = [...ReplyText::words($product->name), ...ReplyText::words((string) $product->name_bn)];
            if (array_intersect($productWords, $words) !== []) {
                return true;
            }
        }

        return false;
    }
}
