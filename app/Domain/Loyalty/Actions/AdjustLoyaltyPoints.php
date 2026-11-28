<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Actions;

use App\Domain\Customer\Models\Customer;
use App\Domain\Loyalty\Enums\AdjustmentDirection;
use App\Domain\Loyalty\Enums\AdjustmentReason;
use App\Domain\Loyalty\Enums\LoyaltyEntryType;
use App\Domain\Loyalty\Exceptions\LoyaltyAdjustmentRefused;
use App\Domain\Loyalty\Models\LoyaltyTransaction;
use App\Domain\Loyalty\Services\LoyaltyLedger;
use App\Domain\Loyalty\Services\LoyaltySettings;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use App\Support\DhakaDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Staff add or deduct points by hand (Figma B · 51 "Adjust balance"; `loyalty.adjust`). A new
 * `adjusted` row with a reason from the fixed list and an optional staff-only note — the
 * ledger is never edited (rule 8). Audited in `audit_sensitive` in the same transaction.
 *
 * Above the program's adjustment limit only the owner may adjust (`$unlimited`); a deduction
 * may not take the balance below zero. Both checked under the member's row lock.
 */
final readonly class AdjustLoyaltyPoints
{
    public function __construct(private LoyaltyLedger $ledger, private LoyaltySettings $settings) {}

    public function handle(
        Customer $customer,
        AdjustmentDirection $direction,
        int $points,
        AdjustmentReason $reason,
        ?string $note,
        ?int $userId,
        bool $unlimited,
    ): LoyaltyTransaction {
        $limit = $this->settings->program()->adjustLimitPoints;
        if (! $unlimited && $points > $limit) {
            throw LoyaltyAdjustmentRefused::overLimit($limit);
        }

        return DB::transaction(function () use ($customer, $direction, $points, $reason, $note, $userId): LoyaltyTransaction {
            $account = $this->ledger->lock($customer->id);
            $before = $account->points_balance;
            $signed = $direction === AdjustmentDirection::Deduct ? -$points : $points;
            if ($before + $signed < 0) {
                throw LoyaltyAdjustmentRefused::belowZero($before);
            }

            $note = $note === null || trim($note) === '' ? null : trim($note);
            $row = $this->ledger->append($account, LoyaltyEntryType::Adjusted, $signed, 'adjust:'.Str::uuid()->toString(), DhakaDate::today(), null, [
                'source_type' => 'adjustment',
                'reason' => $reason,
                'note' => $note,
                'created_by' => $userId,
            ]);

            AuditSensitive::query()->create([
                'user_id' => $userId,
                'action' => AuditAction::LoyaltyPointsAdjusted,
                'model_type' => $customer->getMorphClass(),
                'model_id' => $customer->id,
                'before' => ['points_balance' => $before],
                'after' => [
                    'points_balance' => $row->balance_after,
                    'direction' => $direction->value,
                    'points' => $points,
                    'reason' => $reason->value,
                    'note' => $note,
                ],
            ]);

            return $row;
        });
    }
}
