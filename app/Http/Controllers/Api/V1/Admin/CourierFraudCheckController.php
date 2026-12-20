<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Ordering\Models\Order;
use App\Domain\Risk\Actions\RemoveBdCourierAccount;
use App\Domain\Risk\Actions\SaveBdCourierAccount;
use App\Domain\Risk\Models\FraudCheckAccount;
use App\Domain\Risk\Services\BdCourierAccount;
use App\Domain\Risk\Services\CourierFraudCheck;
use App\Domain\Risk\Services\FraudCheckSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Risk\CourierFraudCheckRequest;
use App\Http\Requests\Admin\Risk\OrderFraudCheckRequest;
use App\Http\Requests\Admin\Risk\SaveBdCourierAccountRequest;
use App\Http\Requests\Admin\Risk\TestBdCourierAccountRequest;
use App\Http\Requests\Admin\Risk\UpdateFraudCheckSettingsRequest;
use App\Http\Resources\Admin\Risk\BdCourierAccountResource;
use App\Http\Resources\Admin\Risk\BdCourierTestResource;
use App\Http\Resources\Admin\Risk\CourierFraudCheckResource;
use App\Http\Resources\Admin\Risk\CourierFraudCheckView;
use App\Support\PhoneNumber;
use Illuminate\Http\Response;

/**
 * The courier fraud check through BD Courier (rule 24e; Figma `FraudCheck / Panel`, B · 40 Risk
 * rules · V2): a phone's record at every courier for Create order, Order detail and Phone lookup,
 * and the BD Courier key on the Risk rules page. When BD Courier gives no answer (its plan limit,
 * an outage, a refused or missing key) and the owner's switch is on, the connected couriers' own
 * official checks stand in (CourierFraudCheckView). The record is external evidence — returned on
 * its own, never added to our score (rule 24), and it never holds or cancels an order (rules 23,
 * 24b). Lookups may call BD Courier; that never happens inside a transaction (rule 4).
 */
final class CourierFraudCheckController extends ApiController
{
    /** `GET /risk/fraud-check?phone=…&refresh=1` — needs risk.view. */
    public function phone(CourierFraudCheckRequest $request, CourierFraudCheckView $view): CourierFraudCheckResource
    {
        return new CourierFraudCheckResource($view->forPhone($request->phone(), $request->refresh()));
    }

    /** `GET /orders/{order}/fraud-check?refresh=1` — needs orders.view on the order. */
    public function order(OrderFraudCheckRequest $request, Order $order, CourierFraudCheckView $view): CourierFraudCheckResource
    {
        $phone = PhoneNumber::tryParse((string) $order->shipping_phone);
        if ($phone === null) {
            return new CourierFraudCheckResource(['source' => CourierFraudCheck::SOURCE, 'connected' => false, 'reason' => 'provider_error', 'fetched_at' => null, 'summary' => null, 'couriers' => [], 'reports' => []]);
        }

        return new CourierFraudCheckResource($view->forPhone($phone, $request->refresh()));
    }

    /** `GET /risk/providers/bdcourier` — the masked account; needs risk.view. */
    public function account(BdCourierAccount $account, FraudCheckSettings $settings): BdCourierAccountResource
    {
        $this->authorize('view', FraudCheckAccount::class);

        return new BdCourierAccountResource(self::describe($account, $settings));
    }

    /**
     * `PUT /risk/fraud-check/settings` — the switch "Use the connected couriers' own checks when
     * BD Courier gives no answer". Needs risk.manage_rules.
     */
    public function settings(UpdateFraudCheckSettingsRequest $request, FraudCheckSettings $settings, BdCourierAccount $account): BdCourierAccountResource
    {
        $settings->save($request->useCourierChecks(), $request->user()?->id);

        return new BdCourierAccountResource(self::describe($account, $settings));
    }

    /** @return array{connected: bool, key_hint: string|null, base_url: string|null, default_base_url: string, updated_at: string|null, use_courier_checks: bool} */
    private static function describe(BdCourierAccount $account, FraudCheckSettings $settings): array
    {
        return $account->describe() + ['use_courier_checks' => $settings->useCourierChecks()];
    }

    /** `PUT /risk/providers/bdcourier` — save the key / base URL; needs risk.manage_rules. Audited without the key. */
    public function save(SaveBdCourierAccountRequest $request, SaveBdCourierAccount $save, BdCourierAccount $account, FraudCheckSettings $settings): BdCourierAccountResource
    {
        $save->handle($request->apiKey(), $request->baseUrl(), $request->user()?->id);

        return new BdCourierAccountResource(self::describe($account, $settings));
    }

    /** `DELETE /risk/providers/bdcourier` — forget the key; needs risk.manage_rules. */
    public function remove(RemoveBdCourierAccount $remove): Response
    {
        $this->authorize('update', FraudCheckAccount::class);
        $remove->handle(request()->user()?->id);

        return response()->noContent();
    }

    /** `POST /risk/providers/bdcourier/test` — check a key without saving it; needs risk.manage_rules. */
    public function test(TestBdCourierAccountRequest $request, BdCourierAccount $account): BdCourierTestResource
    {
        return new BdCourierTestResource($account->test($request->apiKey(), $request->baseUrl()));
    }
}
