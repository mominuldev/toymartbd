<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Inventory\Models\StockLevel;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Services\Replenishment;
use App\Domain\Inventory\Services\StockOverview;
use App\Domain\Inventory\Services\StockValuation;
use App\Domain\Purchasing\Services\IncomingStock;
use App\Domain\Reporting\Exports\Sheet;
use App\Domain\Reporting\Exports\Spreadsheet;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Inventory\InventoryFilters;
use App\Http\Resources\Admin\InventoryVariantPart;
use App\Support\DhakaDate;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Generator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * `GET /inventory/stock/export` — the inventory stock list as CSV or XLSX: every row the
 * list would page through, with exactly its filters (the same allowlist; anything else is
 * a 400) and in its order. Needs inventory.view (export), like the list; `unit_cost` and
 * `value` are included only with catalog.view_cost. Every figure is the server's — the
 * same state, need and transfer suggestion the list returns.
 */
final class InventoryStockExportController extends ApiController
{
    private const int CHUNK = 500;

    #[QueryParameter('filter[location_id]', 'As on GET /inventory/stock.', type: 'int')]
    #[QueryParameter('filter[state]', 'As on GET /inventory/stock.', type: "'low'|'out'|'overstock'|'idle'")]
    #[QueryParameter('filter[search]', 'As on GET /inventory/stock.', type: 'string')]
    #[QueryParameter('filter[product_id]', 'As on GET /inventory/stock.', type: 'int')]
    #[QueryParameter('filter[variant_id]', 'As on GET /inventory/stock.', type: 'int')]
    #[QueryParameter('format', 'File format.', type: "'csv'|'xlsx'", default: 'csv')]
    #[OpenApiResponse(400, 'Unknown format, or an unlisted filter, a `sort`, or an invalid filter value (`bad-request`)')]
    #[OpenApiResponse(403, 'Missing inventory.view (`forbidden`)')]
    public function __invoke(Request $request, StockOverview $overview, IncomingStock $incomingStock): BinaryFileResponse|StreamedResponse
    {
        $this->authorize('export', StockLevel::class);
        $filters = InventoryFilters::from($request, ['location_id', 'state', 'search', 'product_id', 'variant_id']);
        $format = (string) $request->query('format', Spreadsheet::CSV);
        if (! in_array($format, Spreadsheet::formats(), true)) {
            throw new BadRequestHttpException('format must be one of: '.implode(', ', Spreadsheet::formats()).'.');
        }

        $locationId = (int) $filters->locationId();
        $location = StockLocation::query()->findOrFail($locationId);
        $withCost = InventoryVariantPart::canViewCost($request);
        $others = StockLocation::query()->where('is_active', true)->whereKeyNot($locationId)->orderByDesc('is_default')->orderBy('id')->pluck('code')->all();

        $header = ['sku', 'product_name', 'product_name_bn', 'variant_name', 'location_code', 'on_hand', 'reserved', 'available', 'reorder_point', 'reorder_quantity', 'state', 'incoming', 'need', 'order_quantity', 'transfer_from', 'transfer_quantity'];
        if ($withCost) {
            array_push($header, 'unit_cost', 'value');
        }
        foreach ($others as $code) {
            $header[] = 'available_'.$code;
        }

        $query = $overview->listQuery($locationId, $filters->state(), $filters->search(), $filters->id('product_id'), $filters->id('variant_id'))
            ->with(InventoryVariantPart::RELATIONS);

        $rows = (static function () use ($query, $overview, $incomingStock, $locationId, $location, $withCost): Generator {
            foreach ($query->lazy(self::CHUNK)->chunk(self::CHUNK) as $chunk) {
                /** @var Collection<int, ProductVariant> $variants */
                $variants = collect($chunk->all());
                $ids = $variants->map(static fn (ProductVariant $v): int => $v->id)->values()->all();
                $elsewhere = $overview->elsewhere($ids, $locationId);
                $incoming = $incomingStock->forVariants($ids, $locationId);
                foreach ($variants as $variant) {
                    yield self::row($variant, $location->code, $elsewhere[$variant->id] ?? [], $incoming[$variant->id]['units'] ?? 0, $withCost);
                }
            }
        })();

        return Spreadsheet::downloadSheet(
            'stock-'.$location->code.'-'.DhakaDate::today(),
            $format,
            new Sheet('stock', $header, $rows, ['sku', 'product_name', 'product_name_bn', 'variant_name', 'location_code', 'state', 'transfer_from']),
        );
    }

    /**
     * @param  list<array{location_id: int, code: string, on_hand: int, available: int, reorder_point: int}>  $elsewhere
     * @return list<string|int|null>
     */
    private static function row(ProductVariant $variant, string $locationCode, array $elsewhere, int $incoming, bool $withCost): array
    {
        $onHand = (int) $variant->getAttribute('on_hand');
        $reserved = (int) $variant->getAttribute('reserved');
        $reorderPoint = (int) $variant->getAttribute('reorder_point');
        $reorderQuantity = (int) $variant->getAttribute('reorder_quantity');
        $need = Replenishment::need($onHand - $reserved, $reorderPoint, $reorderQuantity);
        $source = Replenishment::transferSource($need, $elsewhere);

        $row = [
            $variant->sku,
            $variant->product->name,
            $variant->product->name_bn,
            $variant->name,
            $locationCode,
            $onHand,
            $reserved,
            $onHand - $reserved,
            $reorderPoint,
            $reorderQuantity,
            StockOverview::stateOf($onHand, $reserved, $reorderPoint, $reorderQuantity) ?? '',
            $incoming,
            $need,
            Replenishment::orderQuantity($need, $reorderQuantity, $incoming),
            $source['code'] ?? '',
            $source['quantity'] ?? '',
        ];
        if ($withCost) {
            $avg = $variant->getAttribute('avg_cost');
            $unitCost = StockValuation::costBasis(is_string($avg) || is_int($avg) || is_float($avg) ? $avg : null, $variant->cost_price->toDecimal());
            array_push($row, $unitCost, StockValuation::value($onHand, $unitCost));
        }
        foreach ($elsewhere as $other) {
            $row[] = $other['available'];
        }

        return $row;
    }
}
