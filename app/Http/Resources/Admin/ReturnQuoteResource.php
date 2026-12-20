<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Domain\Payment\Models\Refund;
use App\Http\Resources\ApiResource;
use App\Support\Money;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * The Issue refund dialog's breakdown (ReturnQuote): per line, the delivery charge, the
 * total and whether it was capped at what is still refundable. Every figure is the
 * server's (rule 1); amounts are null without refunds.view, so staff who may open a return
 * but not see money still get the quantities back.
 *
 * @property array{lines: list<array{order_item_id: int, quantity: int, amount: Money}>, goods: Money, shipping: Money, computed: Money, refundable: Money, total: Money, capped: bool} $resource
 */
#[SchemaName('ReturnQuote')]
final class ReturnQuoteResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $quote = $this->resource;
        $money = $request->user()?->can('viewAny', Refund::class) ?? false;
        $show = static fn (Money $m): ?string => $money ? $m->toDecimal() : null;

        return [
            /** @var list<array{order_item_id: int, quantity: int, amount: string|null}> */
            'lines' => array_map(static fn (array $line): array => [
                'order_item_id' => $line['order_item_id'],
                'quantity' => $line['quantity'],
                /** @var string|null */
                'amount' => $show($line['amount']),
            ], $quote['lines']),
            /** @var string|null */
            'goods' => $show($quote['goods']),
            /** @var string|null */
            'shipping' => $show($quote['shipping']),
            /**
             * What the units and delivery come to before the cap.
             *
             * @var string|null
             */
            'computed' => $show($quote['computed']),
            /** @var string|null */
            'refundable' => $show($quote['refundable']),
            /**
             * What the refund will be: `computed`, capped at `refundable`.
             *
             * @var string|null
             */
            'total' => $show($quote['total']),
            'capped' => $money && $quote['capped'],
        ];
    }
}
