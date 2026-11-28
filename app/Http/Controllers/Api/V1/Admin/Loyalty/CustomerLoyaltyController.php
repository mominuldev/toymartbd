<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Loyalty;

use App\Domain\Customer\Models\Customer;
use App\Domain\Loyalty\Actions\AdjustLoyaltyPoints;
use App\Domain\Loyalty\Models\LoyaltyAccount;
use App\Domain\Loyalty\Models\LoyaltyTransaction;
use App\Domain\Loyalty\Queries\CustomerLoyalty;
use App\Domain\Loyalty\Services\LoyaltySettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Loyalty\AdjustLoyaltyPointsRequest;
use App\Http\Requests\Admin\Reports\ReportQuery;
use App\Http\Resources\Admin\Loyalty\CustomerLoyaltyResource;
use App\Http\Resources\Admin\Loyalty\LoyaltyEntryResource;
use App\Models\Enums\Role;
use App\Models\User;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * A customer's loyalty (Figma B · 51): balances and tier, their points ledger, and the
 * staff adjustment. Read with loyalty.view; adjust with loyalty.adjust (audited).
 */
final class CustomerLoyaltyController extends ApiController
{
    public const int LEDGER_PER_PAGE = 10;

    /** `GET /customers/{customer}/loyalty` */
    #[OpenApiResponse(403, 'Missing loyalty.view (`forbidden`)')]
    public function show(Request $request, Customer $customer, LoyaltySettings $settings): CustomerLoyaltyResource
    {
        $this->authorize('view', LoyaltyAccount::class);

        return self::view($customer, $settings, $request->user());
    }

    /** `GET /customers/{customer}/loyalty/ledger` — newest first, cursor-paginated (10), with the running balance. */
    #[QueryParameter('cursor', 'From the previous page\'s `meta.next_cursor`.', type: 'string')]
    #[OpenApiResponse(400, 'Unlisted parameter (`bad-request`)')]
    #[OpenApiResponse(403, 'Missing loyalty.view (`forbidden`)')]
    public function ledger(Request $request, Customer $customer): AnonymousResourceCollection
    {
        $this->authorize('viewAny', LoyaltyTransaction::class);
        ReportQuery::from($request, [], ['cursor']);

        $query = LoyaltyTransaction::query()->where('customer_id', $customer->id);
        $rows = (clone $query)->with(['customer', 'order', 'creator'])->orderByDesc('id')->cursorPaginate(self::LEDGER_PER_PAGE)->withQueryString();

        return LoyaltyEntryResource::collection($rows)->additional(['meta' => ['total' => $query->count()]]);
    }

    /**
     * `POST /customers/{customer}/loyalty/adjustments` — needs `Idempotency-Key`. 201 with the
     * customer's loyalty after the adjustment. 422 when above the limit (not the owner) or when
     * a deduction would take the balance below zero.
     */
    #[OpenApiResponse(403, 'Missing loyalty.adjust (`forbidden`)')]
    #[OpenApiResponse(422, 'Invalid, above the staff limit, or below zero')]
    public function adjust(AdjustLoyaltyPointsRequest $request, Customer $customer, AdjustLoyaltyPoints $adjust, LoyaltySettings $settings): JsonResponse
    {
        $user = $request->user();
        $userId = $user?->getAuthIdentifier();
        $adjust->handle(
            $customer,
            $request->direction(),
            $request->points(),
            $request->reason(),
            $request->note(),
            is_int($userId) ? $userId : null,
            self::isOwner($user),
        );

        return self::view($customer, $settings, $user)->response()->setStatusCode(201);
    }

    private static function view(Customer $customer, LoyaltySettings $settings, ?Authenticatable $user): CustomerLoyaltyResource
    {
        $program = $settings->program();

        return new CustomerLoyaltyResource([
            'loyalty' => CustomerLoyalty::for($customer->id, $program),
            'enabled' => $program->enabled,
            'adjust_limit_points' => $program->adjustLimitPoints,
            'can_exceed_limit' => self::isOwner($user),
        ]);
    }

    /** The owner (super_admin) may adjust above the program's limit. */
    private static function isOwner(?Authenticatable $user): bool
    {
        return $user instanceof User && $user->hasRole(Role::SuperAdmin->value);
    }
}
