<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Fulfilment\Enums\ShipmentStatus;
use App\Domain\Fulfilment\Models\Shipment;
use App\Domain\Invoicing\Pdf\CourierLabelPdf;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Order\OrderLabelsRequest;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * Courier parcel labels for orders (owner request 2026-12-19): printable from the moment an
 * order is confirmed until it ships, so a parcel can be packed and labelled before a courier is
 * booked. Before booking the label carries our order number as its barcode and the amount still
 * due as the COD; once the courier has issued a consignment id it carries that instead (the
 * shipment's own label, {@see ShipmentLabelController}). Same template and settings for both.
 */
final class OrderLabelController extends ApiController
{
    /** Statuses a parcel label can be printed in: confirmed, and not yet delivered or closed. */
    public const array PRINTABLE = [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::ReadyToShip, OrderStatus::Shipped];

    /** A shipment in one of these is no longer the parcel's live consignment. */
    private const array DEAD_SHIPMENTS = [ShipmentStatus::Cancelled, ShipmentStatus::Failed, ShipmentStatus::Returned];

    /** `GET /orders/{order}/label` — one order's parcel label as `application/pdf`. */
    #[OpenApiResponse(200, 'The label PDF', mediaType: 'application/pdf', type: 'string', format: 'binary')]
    #[OpenApiResponse(409, 'The order is not confirmed yet, or already delivered or closed (`conflict`)')]
    public function show(OrderLabelsRequest $request, Order $order, CourierLabelPdf $pdf): Response
    {
        abort_unless(self::printable($order), 409, 'A courier label can be printed once the order is confirmed and until it ships.');
        $order->loadMissing('items');

        return self::pdf($pdf->render([['order' => $order, 'shipment' => self::liveShipments([$order->id])->get($order->id)]], $request->labelLocale()), 'label-'.$order->number.'.pdf', []);
    }

    /**
     * `POST /orders/bulk/labels` — the selected orders' labels in one PDF, in the order requested.
     * Orders that do not exist or are not printable (not confirmed yet, delivered, cancelled…) are
     * left out and listed in `X-Orders-Skipped`; if nothing is printable it is a 409.
     */
    #[OpenApiResponse(200, 'The labels PDF; header `X-Orders-Skipped` lists ids left out', mediaType: 'application/pdf', type: 'string', format: 'binary')]
    #[OpenApiResponse(409, 'None of the orders can be labelled (`conflict`)')]
    public function bulk(OrderLabelsRequest $request, CourierLabelPdf $pdf): Response
    {
        $ids = $request->orderIds();
        $orders = Order::query()->with('items')->whereKey($ids)->get()->filter(self::printable(...))->keyBy('id');
        $skipped = array_values(array_filter($ids, static fn (int $id): bool => ! $orders->has($id)));
        abort_if($orders->isEmpty(), 409, 'None of these orders can be labelled: confirm them first.');

        $shipments = self::liveShipments($orders->keys()->all());
        $labels = [];
        foreach ($ids as $id) {
            if ($orders->has($id)) {
                $labels[] = ['order' => $orders[$id], 'shipment' => $shipments->get($id)];
            }
        }

        return self::pdf($pdf->render($labels, $request->labelLocale()), 'labels-'.now()->format('Ymd-His').'.pdf', $skipped);
    }

    public static function printable(Order $order): bool
    {
        return in_array($order->status, self::PRINTABLE, true);
    }

    /**
     * Each order's latest shipment that has a consignment id and is still live, keyed by order id.
     *
     * @param  list<int>  $orderIds
     * @return Collection<int, Shipment>
     */
    private static function liveShipments(array $orderIds): Collection
    {
        return Shipment::query()->with('provider')
            ->whereIn('order_id', $orderIds)
            ->whereNotNull('consignment_id')
            ->whereNotIn('status', array_map(static fn (ShipmentStatus $s): string => $s->value, self::DEAD_SHIPMENTS))
            ->orderBy('id')
            ->get()
            ->keyBy('order_id');
    }

    /** @param  list<int>  $skipped */
    private static function pdf(string $bytes, string $filename, array $skipped): Response
    {
        return response($bytes, 200, array_filter([
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
            'X-Orders-Skipped' => $skipped === [] ? null : implode(',', $skipped),
        ]));
    }
}
