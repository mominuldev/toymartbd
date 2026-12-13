<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Domain\Cart\Models\CartItem;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Ordering\Models\CartFollowUp;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * An unfinished order (the list row, as `unfinished`) with its lines (to prefill the create-order screen, which re-prices
 * them — the price here is the variant's current price, never a client sum) and the whole
 * call log, oldest first.
 */
#[SchemaName('UnfinishedOrderDetail')]
final class UnfinishedOrderDetailResource extends ApiResource
{
    /**
     * @param  array<int, array{available: int, sellable: bool}>  $stock  variant id → stock now
     */
    public function __construct(mixed $resource, private readonly array $stock = [])
    {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Collection<int, CartItem> $lines */
        $lines = $this->resource->getAttribute('lines');
        /** @var Collection<int, CartFollowUp> $log */
        $log = $this->resource->getAttribute('follow_ups');

        return [
            'unfinished' => new UnfinishedOrderResource($this->resource),
            /** @var list<array{variant_id: int, product_name: string, product_name_bn: string|null, variant_name: string|null, sku: string, price: string, quantity: int, available: int, sellable: bool, image_url: string|null}> */
            'lines' => $lines->map(function (CartItem $item): array {
                $variant = $item->variant;
                $images = $variant->product->images->sortBy('position');
                $image = $images->firstWhere('variant_id', $variant->id) ?? $images->firstWhere('is_primary', true) ?? $images->first();
                $stock = $this->stock[$variant->id] ?? ['available' => 0, 'sellable' => false];

                return [
                    'variant_id' => $variant->id,
                    'product_name' => $variant->product->name,
                    'product_name_bn' => $variant->product->name_bn,
                    'variant_name' => $variant->name,
                    'sku' => $variant->sku,
                    'price' => $variant->price->toDecimal(),
                    'quantity' => $item->quantity,
                    'available' => $stock['available'],
                    'sellable' => $stock['sellable'],
                    'image_url' => $image instanceof ProductImage ? $image->url(160) : null,
                ];
            })->values()->all(),
            'follow_ups' => CartFollowUpResource::collection($log->values()),
        ];
    }
}
