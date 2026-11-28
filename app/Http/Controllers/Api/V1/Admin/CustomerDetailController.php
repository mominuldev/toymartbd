<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Customer\Models\Customer;
use App\Domain\Fulfilment\Services\CourierHistoryLookup;
use App\Domain\Reporting\Queries\Customers\CustomerActivityFeed;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Reports\ReportQuery;
use App\Http\Resources\Admin\CourierRecordResource;
use App\Http\Resources\Admin\Customers\CustomerActivityEventResource;
use App\Models\Enums\Permission;
use App\Models\User;
use App\Support\PhoneNumber;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The customer details page (Figma B · 55 703:59796) beyond the profile itself
 * ({@see CustomerController::show()}): the activity timeline and the couriers' record of the
 * customer's phone. Both read-only.
 */
final class CustomerDetailController extends ApiController
{
    public const int PER_PAGE = 20;

    /**
     * `GET /customers/{customer}/activity` — needs customers.view. Orders placed, delivered and
     * cancelled, returns, refunds paid, staff notes and — only for a viewer with inbox.view —
     * Inbox conversations (latest message preview only), newest first in Dhaka-agnostic UTC
     * instants. Cursor-paginated, 20 a page; `meta.next_cursor` is null on the last page.
     * Anything not listed below is a 400 (rule 16).
     */
    #[QueryParameter('filter[type]', 'orders|messages|returns|notes (all when absent).', type: 'string')]
    #[QueryParameter('cursor', 'Opaque cursor from `meta.next_cursor`.', type: 'string')]
    #[OpenApiResponse(400, 'Unlisted parameter or filter, an invalid value, or a cursor this feed did not issue (`bad-request`)')]
    #[OpenApiResponse(403, 'Missing customers.view (`forbidden`)')]
    public function activity(Request $request, Customer $customer, CustomerActivityFeed $feed): AnonymousResourceCollection
    {
        $this->authorize('view', $customer);

        $query = ReportQuery::from($request, ['type'], ['cursor']);
        $group = $query->filterIn('type', CustomerActivityFeed::GROUPS);
        $cursor = $request->query('cursor');
        if ($cursor !== null && (! is_string($cursor) || $cursor === '')) {
            throw new BadRequestHttpException('cursor must be the opaque string from meta.next_cursor.');
        }
        /** @var User $user */
        $user = $request->user();

        try {
            $page = $feed->page($customer->id, $group, $cursor, self::PER_PAGE, $user->checkPermissionTo(Permission::InboxView->value));
        } catch (InvalidArgumentException $e) {
            throw new BadRequestHttpException($e->getMessage(), $e);
        }

        return CustomerActivityEventResource::collection($page['events'])->additional(['meta' => [
            'per_page' => self::PER_PAGE,
            /** @var string|null */
            'next_cursor' => $page['next_cursor'],
        ]]);
    }

    /**
     * `GET /customers/{customer}/courier-record` — needs customers.view and risk.view. What each
     * courier officially reports about the customer's phone, beside our score and never added
     * to it (rule 24); a courier that cannot answer says why, never a zero (rule 33b). Asked on
     * demand and cached per phone by CourierHistoryLookup; never inside a transaction (rule 4).
     * Carries no phone number.
     */
    #[OpenApiResponse(403, 'Missing customers.view or risk.view (`forbidden`)')]
    public function courierRecord(Customer $customer, CourierHistoryLookup $lookup): CourierRecordResource
    {
        $this->authorize('viewRisk', $customer);

        $phone = PhoneNumber::tryParse($customer->phone);

        return new CourierRecordResource(['checked_at' => now()->toIso8601String(), 'providers' => $phone === null ? [] : $lookup->forPhone($phone)]);
    }
}
