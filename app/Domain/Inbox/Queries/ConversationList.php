<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Queries;

use App\Domain\Customer\Models\Customer;
use App\Domain\Inbox\Enums\ConversationStatus;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Ordering\Models\Order;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * The inbox list (Figma B · 22 left column), cursor-paginated.
 *
 * Filters (all already allowlisted by the controller, rule 16):
 *   view    the tabs (F5, docs/_design/10-inbox-free-replies.md):
 *             waiting  open, waiting on a staff reply (needs_human), not marked "Not a customer";
 *                      LONGEST WAIT FIRST (oldest last_inbound_at)
 *             unread   unread_count > 0, open or resolved
 *             mine     assigned to the viewer
 *             open     status open
 *             done     status resolved
 *           and, kept for API v1 (rule 13): all (no view filter) and needs_human (an alias of waiting).
 *           Every view but waiting is newest activity first.
 *   channel whatsapp | messenger | live_chat | web_form
 *   status  open | resolved            (no status = both)
 *   search  a name (contact or linked customer), 4+ phone digits, or an order number prefix
 *   customer_id  one linked customer's conversations (customer details, Conversations tab)
 *
 * {@see counts()} gives the tab counts under every filter except `view`.
 */
final readonly class ConversationList
{
    /** Accepted `filter[view]` values: the F5 tabs, then the v1 aliases. */
    public const array VIEWS = ['waiting', 'unread', 'mine', 'open', 'done', 'all', 'needs_human'];

    /** The views sorted longest wait first. */
    private const array WAIT_ORDER = ['waiting', 'needs_human'];

    /**
     * @param  array{view: string, channel: ?string, status: ?string, search: ?string, customer_id?: ?int}  $filters
     * @return CursorPaginator<int, Conversation>
     */
    public function paginate(array $filters, int $userId, int $perPage): CursorPaginator
    {
        $query = $this->base($filters);
        $this->applyView($query, $filters['view'], $userId);
        $query->with(['customer:id,name,phone', 'assignee:id,name']);

        if (in_array($filters['view'], self::WAIT_ORDER, true)) {
            // Longest wait first: the customer who wrote earliest and is still unanswered.
            return $query->orderBy('last_inbound_at')->orderBy('id')->cursorPaginate($perPage);
        }

        return $query
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->cursorPaginate($perPage);
    }

    /**
     * @param  array{view: string, channel: ?string, status: ?string, search: ?string, customer_id?: ?int}  $filters
     * @return array{waiting: int, unread: int, mine: int, open: int, done: int, all: int, needs_human: int}
     */
    public function counts(array $filters, int $userId): array
    {
        $counts = [];
        foreach (self::VIEWS as $view) {
            $query = $this->base($filters);
            $this->applyView($query, $view, $userId);
            $counts[$view] = $query->count();
        }

        /** @var array{waiting: int, unread: int, mine: int, open: int, done: int, all: int, needs_human: int} $counts */
        return $counts;
    }

    /**
     * @param  array{view: string, channel: ?string, status: ?string, search: ?string, customer_id?: ?int}  $filters
     * @return Builder<Conversation>
     */
    private function base(array $filters): Builder
    {
        $query = Conversation::query();

        if ($filters['channel'] !== null) {
            $query->where('channel', $filters['channel']);
        }
        if ($filters['status'] !== null) {
            $query->where('status', $filters['status']);
        }
        if ($filters['search'] !== null) {
            $this->applySearch($query, $filters['search']);
        }
        if (($filters['customer_id'] ?? null) !== null) {
            $query->where('customer_id', $filters['customer_id']);
        }

        return $query;
    }

    /** @param  Builder<Conversation>  $query */
    private function applyView(Builder $query, string $view, int $userId): void
    {
        match ($view) {
            'waiting', 'needs_human' => $query
                ->where('status', ConversationStatus::Open->value)
                ->where('needs_human', true)
                ->whereNull('not_customer_at'),
            'unread' => $query->where('unread_count', '>', 0),
            'mine' => $query->where('assigned_to', $userId),
            'open' => $query->where('status', ConversationStatus::Open->value),
            'done' => $query->where('status', ConversationStatus::Resolved->value),
            default => null,
        };
    }

    /** @param  Builder<Conversation>  $query */
    private function applySearch(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '%_\\').'%';
        $digits = preg_replace('/\D+/', '', $search) ?? '';
        $phone = PhoneNumber::tryParse($search);

        $query->where(function (Builder $q) use ($like, $search, $digits, $phone): void {
            $q->where('contact_name', 'like', $like)
                ->orWhereIn('customer_id', Customer::query()->select('id')->where('name', 'like', $like));

            if ($phone !== null) {
                $q->orWhere('contact_phone', $phone->e164())
                    ->orWhereIn('customer_id', Customer::query()->select('id')->where('phone', $phone->e164()));
            } elseif (strlen($digits) >= 4) {
                $q->orWhere('contact_phone', 'like', '%'.$digits.'%')
                    ->orWhereIn('customer_id', Customer::query()->select('id')->where('phone', 'like', '%'.$digits.'%'));
            }

            $q->orWhereIn('customer_id', Order::query()->select('customer_id')->where('number', 'like', addcslashes(strtoupper($search), '%_\\').'%'));
        });
    }
}
