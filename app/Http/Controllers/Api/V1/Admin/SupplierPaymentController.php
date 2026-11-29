<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Purchasing\Actions\RecordSupplierPayment;
use App\Domain\Purchasing\Actions\ReverseSupplierPayment;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Purchasing\ReverseSupplierPaymentRequest;
use App\Http\Requests\Admin\Purchasing\StoreSupplierPaymentRequest;
use App\Http\Resources\Admin\SupplierPaymentResource;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Supplier payments (PRD N-10). Immutable once recorded; each writes one
 * `supplier_payment` ledger entry (cash out, not revenue) through Finance. A mistaken one is
 * reversed — a new reversal row and a mirror ledger entry — never edited or deleted.
 */
final class SupplierPaymentController extends ApiController
{
    public const int PER_PAGE = 25;

    /** `GET /suppliers/{supplier}/payments` — newest first, cursor-paginated; needs finance.view. No filters. */
    #[QueryParameter('cursor', 'Opaque cursor from `meta.next_cursor`.', type: 'string')]
    public function index(Request $request, Supplier $supplier): AnonymousResourceCollection
    {
        $this->authorize('viewAny', SupplierPayment::class);

        $unknown = array_diff(array_keys($request->query()), ['cursor']);
        if ($unknown !== []) {
            abort(400, 'Unknown query parameter: '.implode(', ', $unknown).'.');
        }

        $payments = SupplierPayment::query()
            ->with(['purchase:id,number', 'reversal.reverser:id,name'])
            ->where('supplier_id', $supplier->id)
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->cursorPaginate(self::PER_PAGE)
            ->withQueryString();

        return SupplierPaymentResource::collection($payments);
    }

    /**
     * `POST /suppliers/{supplier}/payments` — needs finance.record_supplier_payments and an
     * `Idempotency-Key`. 422 when `purchase_id` belongs to another supplier or is a draft/cancelled PO.
     */
    #[OpenApiResponse(403, 'Missing finance.record_supplier_payments (`forbidden`)')]
    public function store(StoreSupplierPaymentRequest $request, Supplier $supplier, RecordSupplierPayment $record): JsonResponse
    {
        $payment = $record->handle($supplier, $request->toData(), $request->user()?->id);

        return (new SupplierPaymentResource($payment->load(['purchase:id,number', 'reversal'])))->response()->setStatusCode(201);
    }

    /**
     * `POST /suppliers/{supplier}/payments/{payment}/reverse` — undo a mistaken payment with a
     * required reason: a reversal dated today (Dhaka) and the mirror `supplier_payment` ledger
     * entry (cash back in, not revenue). The PO's paid/due amounts and the supplier balance
     * follow. Needs finance.record_supplier_payments and an `Idempotency-Key`. Returns the payment
     * with its `reversal`.
     */
    #[OpenApiResponse(403, 'Missing finance.record_supplier_payments (`forbidden`)')]
    #[OpenApiResponse(404, 'The payment does not belong to this supplier (`not-found`)')]
    #[OpenApiResponse(409, 'The payment has already been reversed (`conflict`)')]
    public function reverse(ReverseSupplierPaymentRequest $request, Supplier $supplier, SupplierPayment $payment, ReverseSupplierPayment $reverse): JsonResponse
    {
        $reverse->handle($supplier, $payment, $request->reason(), $request->user()?->id);

        return (new SupplierPaymentResource($payment->fresh()?->load(['purchase:id,number', 'reversal.reverser:id,name']) ?? $payment))->response()->setStatusCode(201);
    }
}
