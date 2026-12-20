<?php

declare(strict_types=1);

namespace App\Domain\Risk\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A courier fraud-check aggregator account (DATABASE-DESIGN §3.6) — today only BD Courier.
 * `credentials` (api_key, base_url) is encrypted at rest and hidden from serialisation; the
 * key is never returned, logged or audited — only its last four characters are shown (rule 20).
 *
 * @property int $id
 * @property string $code
 * @property array<string, mixed>|null $credentials
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class FraudCheckAccount extends Model
{
    /** @var list<string> */
    protected $fillable = ['code', 'credentials', 'updated_by'];

    /** @var list<string> */
    protected $hidden = ['credentials'];

    public function apiKey(): string
    {
        $key = $this->credentials['api_key'] ?? null;

        return is_string($key) ? trim($key) : '';
    }

    public function baseUrl(): ?string
    {
        $url = $this->credentials['base_url'] ?? null;

        return is_string($url) && trim($url) !== '' ? trim($url) : null;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array'];
    }
}
