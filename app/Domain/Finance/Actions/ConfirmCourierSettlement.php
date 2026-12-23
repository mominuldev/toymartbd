<?php

declare(strict_types=1);

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Enums\SettlementReview;
use App\Domain\Finance\Enums\SettlementStatus;
use App\Domain\Finance\Enums\SettlementVariance;
use App\Domain\Finance\Events\CourierSettlementReconciled;
use App\Domain\Finance\Exceptions\SettlementRefused;
use App\Domain\Finance\Models\CourierSettlement;
use App\Domain\Finance\Models\CourierSettlementItem;
use App\Domain\Finance\Services\Receivables;
use App\Domain\Finance\Settlement\SettlementMatcher;
use App\Support\DhakaDate;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Confirms a reviewed settlement (§4.5): refused while any variance line has no decision.
 * Marks every bookable line (clean match, or an accepted short) `booked_at`, sets the
 * settlement `reconciled`, and — after commit — CourierSettlementReconciled lets Finance's
 * Settlement listener write the ledger. A second confirm is a 409; a replayed event writes
 * nothing (the ledger is idempotent per line).
 *
 * Lines were matched at import, and the money may have been recorded since (another statement,
 * or "Record COD received"). So each line is checked again under a lock on its order; one that
 * would book the same cash twice becomes a variance to decide on, and the confirm is refused.
 */
final readonly class ConfirmCourierSettlement
{
    public function __construct(private Receivables $receivables) {}

    /** @throws SettlementRefused */
    public function handle(CourierSettlement $settlement, ?int $userId): CourierSettlement
    {
        $result = DB::transaction(function () use ($settlement, $userId): CourierSettlement|int {
            $locked = CourierSettlement::query()->lockForUpdate()->findOrFail($settlement->id);
            if ($locked->status === SettlementStatus::Reconciled) {
                throw SettlementRefused::alreadyReconciled();
            }
            $unresolved = $locked->unresolvedCount();
            if ($unresolved > 0) {
                throw SettlementRefused::unresolved($unresolved);
            }

            $bookable = $locked->items()->orderBy('id')->get()->filter(static fn (CourierSettlementItem $i): bool => $i->isBookable());
            $stale = $this->flagAlreadyPaid($bookable);
            if ($stale > 0) {
                return $stale; // commits the new variances; the refusal is thrown outside
            }

            $now = DhakaDate::instant();
            $bookable->each(static fn (CourierSettlementItem $i) => $i->forceFill(['booked_at' => $now])->save());

            $locked->forceFill([
                'status' => SettlementStatus::Reconciled,
                'confirmed_by' => $userId,
                'confirmed_at' => $now,
            ])->save();

            event(new CourierSettlementReconciled($locked->id));

            return $locked;
        });

        return is_int($result) ? throw SettlementRefused::unresolved($result) : $result;
    }

    /**
     * @param  Collection<int, CourierSettlementItem>  $items
     * @return int how many lines now need a decision
     */
    private function flagAlreadyPaid(Collection $items): int
    {
        // The lock RecordCodReceived takes, in id order, so neither can pass the other's check.
        DB::table('orders')->whereIn('id', $items->pluck('order_id')->unique()->all())->orderBy('id')->lockForUpdate()->pluck('id');
        $settled = SettlementMatcher::settledShipmentIds($items->pluck('shipment_id')->all());

        $flagged = 0;
        foreach ($items as $item) {
            $variance = match (true) {
                in_array($item->shipment_id, $settled, true) => SettlementVariance::AlreadySettled,
                $item->cod_amount->greaterThan(Money::zero()) && $item->cod_amount->greaterThan($this->receivables->forOrder((int) $item->order_id)) => SettlementVariance::ExceedsReceivable,
                default => null,
            };
            if ($variance !== null) {
                $item->forceFill(['variance_type' => $variance, 'review_status' => SettlementReview::Pending])->save();
                $flagged++;
            }
        }
        if ($flagged > 0) {
            CourierSettlement::query()->whereKey($items->first()?->settlement_id)->update([
                'variance_count' => CourierSettlementItem::query()->where('settlement_id', $items->first()?->settlement_id)->where('variance_type', '!=', SettlementVariance::None->value)->count(),
            ]);
        }

        return $flagged;
    }
}
