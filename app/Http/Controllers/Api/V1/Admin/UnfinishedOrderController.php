<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Cart\Exceptions\CartClosed;
use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Ordering\Actions\RecordCartFollowUp;
use App\Domain\Ordering\Enums\UnfinishedStatus;
use App\Domain\Ordering\Models\CartFollowUp;
use App\Domain\Ordering\Queries\OrderComposerLookups;
use App\Domain\Ordering\Queries\UnfinishedOrders;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Unfinished\StoreCartFollowUpRequest;
use App\Http\Resources\Admin\CartFollowUpResource;
use App\Http\Resources\Admin\UnfinishedOrderDetailResource;
use App\Http\Resources\Admin\UnfinishedOrderResource;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Unfinished orders (Figma B · 02b 789:76264, docs/api/unfinished-orders.md): checkouts that
 * captured a phone but were never placed, for staff to call. Nothing here messages a
 * customer. Turning one into an order is `POST /orders` with `source_cart_id`.
 */
final class UnfinishedOrderController extends ApiController
{
    public const int PER_PAGE = 25;

    /**
     * `GET /unfinished-orders/summary` — tab counts, open cart value, the oldest not-contacted
     * checkout, and what staff recovered: placed total and, separately, delivered total.
     *
     * @return array{counts: array<string, int>, open: int, open_value: string, oldest_not_contacted_at: string|null, recovered: int, recovered_placed: string, recovered_delivered: string, idle_minutes: int, window_days: int}
     */
    public function summary(UnfinishedOrders $orders): array
    {
        $this->authorize('viewAny', CartFollowUp::class);

        return $orders->summary();
    }

    /**
     * `GET /unfinished-orders` — newest change first, cursor-paginated. Filters:
     * `filter[status]` and `filter[search]` (customer name or phone digits).
     */
    #[QueryParameter('filter[status]', 'Follow-up status.', type: "'not_contacted'|'follow_up'|'converted'|'dropped'")]
    #[QueryParameter('filter[search]', 'Customer name or phone digits.', type: 'string')]
    #[QueryParameter('cursor', 'Opaque cursor from `meta.next_cursor`.', type: 'string')]
    #[OpenApiResponse(400, 'Unlisted filter or unknown status (`bad-request`)')]
    public function index(Request $request, UnfinishedOrders $orders): AnonymousResourceCollection
    {
        $this->authorize('viewAny', CartFollowUp::class);

        $page = QueryBuilder::for($orders->query(), $request)
            ->allowedFilters(
                AllowedFilter::callback('status', static function (Builder $query, mixed $value): void {
                    $status = is_string($value) ? UnfinishedStatus::tryFrom($value) : null;
                    if ($status === null) {
                        throw new BadRequestHttpException('filter[status] must be one of: '.implode(', ', UnfinishedStatus::values()).'.');
                    }
                    UnfinishedOrders::whereStatus($query, $status);
                }),
                AllowedFilter::callback('search', static function (Builder $query, mixed $value): void {
                    if (is_string($value) && trim($value) !== '') {
                        UnfinishedOrders::whereSearch($query, mb_substr($value, 0, 64));
                    }
                }),
            )
            ->cursorPaginate(self::PER_PAGE)
            ->withQueryString();

        $orders->decorate(collect($page->items())->whereInstanceOf(Cart::class));

        return UnfinishedOrderResource::collection($page);
    }

    /**
     * `GET /unfinished-orders/{cart}` — one unfinished order with its lines (current price,
     * stock and whether it can still be sold) and the whole call log. 404 when the cart is
     * not on the list.
     */
    #[OpenApiResponse(404, 'Not an unfinished order (`not-found`)')]
    public function show(int $cart, UnfinishedOrders $orders, OrderComposerLookups $lookups): UnfinishedOrderDetailResource
    {
        $this->authorize('view', CartFollowUp::class);

        $model = $this->find($orders, $cart);
        $orders->decorate(collect([$model]));
        /** @var \Illuminate\Database\Eloquent\Collection<int, CartItem> $lines */
        $lines = $model->getAttribute('lines');
        $lines->load('variant.product.images');
        $stock = $lookups->variantsById($lines->pluck('variant_id')->unique()->values()->all());

        return new UnfinishedOrderDetailResource($model, array_map(
            static fn (array $row): array => ['available' => $row['available'], 'sellable' => $row['sellable']],
            $stock,
        ));
    }

    /** `POST /unfinished-orders/{cart}/follow-ups` — log a call. 409 once the checkout became an order. */
    #[OpenApiResponse(404, 'Not an unfinished order (`not-found`)')]
    #[OpenApiResponse(409, 'The checkout is already closed (`conflict`)')]
    public function storeFollowUp(StoreCartFollowUpRequest $request, Cart $cart, UnfinishedOrders $orders, RecordCartFollowUp $record): JsonResponse
    {
        // Route-model bound, so a missing cart is a 404 before the FormRequest validates the
        // body (EndpointProblemContractTest); `find` 404s a cart that is not on the list.
        $this->find($orders, $cart->id);

        try {
            $followUp = $record->handle($cart->id, $request->outcome(), $request->note(), $request->callbackAt(), $request->user()?->id);
        } catch (CartClosed) {
            throw new ConflictHttpException((string) __('orders.unfinished.closed'));
        }

        return (new CartFollowUpResource($followUp))->response()->setStatusCode(201);
    }

    private function find(UnfinishedOrders $orders, int $cart): Cart
    {
        $model = $orders->query()->where('carts.id', $cart)->first();
        if (! $model instanceof Cart) {
            throw new NotFoundHttpException;
        }

        return $model;
    }
}
