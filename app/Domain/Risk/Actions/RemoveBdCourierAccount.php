<?php

declare(strict_types=1);

namespace App\Domain\Risk\Actions;

use App\Domain\Risk\Models\FraudCheckAccount;
use App\Domain\Risk\Services\BdCourierAccount;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use Illuminate\Support\Facades\DB;

/**
 * Forget the BD Courier key (`DELETE /risk/providers/bdcourier`, risk.manage_rules). Phone checks
 * then show "BD Courier is not connected" — never zeros (rule 33b). Stored answers stay: they are
 * dated records of what BD Courier said. Audited without the key (rule 20).
 */
final readonly class RemoveBdCourierAccount
{
    public function handle(?int $userId): void
    {
        DB::transaction(static function () use ($userId): void {
            $account = FraudCheckAccount::query()->where('code', BdCourierAccount::CODE)->lockForUpdate()->first();
            if ($account === null) {
                return;
            }

            AuditSensitive::query()->create([
                'user_id' => $userId,
                'action' => AuditAction::CredentialChanged,
                'model_type' => $account->getMorphClass(),
                'model_id' => $account->id,
                'before' => null,
                'after' => ['integration' => 'bdcourier', 'changed' => ['removed']],
            ]);
            $account->delete();
        });
    }
}
