<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inventory;

use App\Domain\Inventory\Models\StockLevel;
use App\Domain\Inventory\Models\StockLocation;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/**
 * `POST /inventory/replenishment/quote` — the inventory list's selection (bulk bar): how
 * short each variant is at a location and which other location can send what. Read-only,
 * so no `Idempotency-Key`; needs inventory.view. At most as many variants as one transfer
 * takes, so a plan can always be sent as a single `POST /inventory/transfers`.
 */
final class QuoteReplenishmentRequest extends ApiFormRequest
{
    public const int MAX_VARIANTS = StoreStockTransferRequest::MAX_LINES;

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', StockLevel::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** The location the variants are short at; the default location when omitted. */
            'location_id' => ['sometimes', 'nullable', 'integer', Rule::exists('stock_locations', 'id')->where('is_active', true)],
            /** The selected variants, in the order the plan should list them. */
            'variant_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_VARIANTS],
            'variant_ids.*' => ['required', 'integer', 'distinct', Rule::exists('product_variants', 'id')],
        ];
    }

    public function locationId(): int
    {
        $id = $this->input('location_id');

        return is_numeric($id) ? (int) $id : StockLocation::defaultId();
    }

    /** @return list<int> */
    public function variantIds(): array
    {
        return array_values(array_map(intval(...), (array) $this->input('variant_ids', [])));
    }
}
