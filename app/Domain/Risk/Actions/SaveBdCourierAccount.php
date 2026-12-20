<?php

declare(strict_types=1);

namespace App\Domain\Risk\Actions;

use App\Domain\Risk\Models\FraudCheckAccount;
use App\Domain\Risk\Services\BdCourierAccount;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use Illuminate\Support\Facades\DB;

/**
 * Fraud & risk › Risk rules › BD Courier: save the API key and base URL (`PUT
 * /risk/providers/bdcourier`, risk.manage_rules). A blank key keeps the saved one, so the base
 * URL can change without retyping it. The key is encrypted by the model cast and never logged;
 * the audit row (`credential_changed`) says WHICH fields changed and the key's last four
 * characters, never the key (rule 20).
 */
final readonly class SaveBdCourierAccount
{
    public function handle(?string $apiKey, ?string $baseUrl, ?int $userId): FraudCheckAccount
    {
        return DB::transaction(static function () use ($apiKey, $baseUrl, $userId): FraudCheckAccount {
            $account = FraudCheckAccount::query()->where('code', BdCourierAccount::CODE)->lockForUpdate()->first()
                ?? new FraudCheckAccount(['code' => BdCourierAccount::CODE]);
            $credentials = $account->credentials ?? [];
            $changed = [];

            $key = trim((string) $apiKey);
            if ($key !== '' && $key !== ($credentials['api_key'] ?? null)) {
                $credentials['api_key'] = $key;
                $changed[] = 'api_key';
            }
            $url = BdCourierAccount::normaliseBaseUrl($baseUrl);
            if ($url !== ($credentials['base_url'] ?? null)) {
                $credentials['base_url'] = $url;
                $changed[] = 'base_url';
            }

            if ($changed === [] && $account->exists) {
                return $account;
            }

            $account->credentials = $credentials;
            $account->updated_by = $userId;
            $account->save();

            $after = ['integration' => 'bdcourier', 'changed' => $changed];
            if (in_array('api_key', $changed, true)) {
                $after['key_hint'] = '••••'.mb_substr($key, -4);
            }
            AuditSensitive::query()->create([
                'user_id' => $userId,
                'action' => AuditAction::CredentialChanged,
                'model_type' => $account->getMorphClass(),
                'model_id' => $account->id,
                'before' => null,
                'after' => $after,
            ]);

            return $account;
        });
    }
}
