<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Mints the Next.js storefront's server token (P3-API-05, SYSTEM-ARCHITECTURE §5).
 *
 * The token is a Sanctum personal access token owned by a dedicated service
 * account that is inactive, roleless and has an unusable random password: it
 * can never sign in to the admin, and EnsureActiveStaffSession refuses every
 * bearer token on the admin API anyway. It is granted `storefront:read` and `storefront:write`
 * (audit S-14). v1 routes check `storefront:read` only — `storefront:write` is added now so every
 * token issued from here on carries it, and v2 can require it on checkout, OTP, password reset and
 * payment writes without a token change.
 *
 * Expiry (audit S-14): `--expires-days=N`, or STOREFRONT_TOKEN_TTL_DAYS, makes the token expire
 * after N days (none by default — an expiring token needs a rotation routine; launch-check warns
 * 14 days ahead). `--rotate --grace-hours=H` keeps the old token(s) valid for H more hours instead
 * of revoking them at once, so the storefront's env can be switched with no 401 window.
 *
 * The plain-text token is printed once; Sanctum stores only its SHA-256 hash.
 * It goes into the storefront's server-side env (never NEXT_PUBLIC_*, rule 28).
 */
#[Signature('toymart:storefront-token
    {--rotate : Revoke every existing storefront token first}
    {--grace-hours= : With --rotate: keep the old token(s) valid for this many hours instead of revoking them now}
    {--expires-days= : Expire the new token after this many days (default STOREFRONT_TOKEN_TTL_DAYS; none when unset)}')]
#[Description('Issue the storefront server API token (printed once).')]
final class IssueStorefrontToken extends Command
{
    public const string SERVICE_EMAIL = 'storefront@service.toymartbd.internal';

    public const string TOKEN_NAME = 'storefront-server';

    /** @var list<string> */
    public const array ABILITIES = ['storefront:read', 'storefront:write'];

    public function handle(): int
    {
        $account = User::query()->firstOrCreate(
            ['email' => self::SERVICE_EMAIL],
            [
                'name' => 'Storefront server (service account)',
                'password' => Hash::make(Str::random(64)),
                'is_active' => false,
            ],
        );

        $grace = $this->option('grace-hours');
        $grace = is_scalar($grace) ? trim((string) $grace) : '';
        $days = $this->option('expires-days') ?? config('sanctum.storefront_token_days');
        $days = is_scalar($days) ? trim((string) $days) : '';
        if (($grace !== '' && ! ctype_digit($grace)) || ($days !== '' && (! ctype_digit($days) || (int) $days < 1))) {
            $this->components->error('--grace-hours must be a whole number of hours and --expires-days a whole number of days (at least 1).');

            return self::INVALID;
        }

        if ($this->option('rotate') === true) {
            $old = $account->tokens()->where('name', self::TOKEN_NAME);
            if ((int) $grace > 0) {
                $until = now()->addHours((int) $grace);
                // Never lengthen a token that already expires sooner.
                $kept = (clone $old)->where(static fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $until))->update(['expires_at' => $until]);
                $this->components->info("{$kept} existing storefront token(s) stay valid until {$until->toIso8601String()}; switch the storefront env before then.");
            } else {
                $revoked = $old->delete();
                $this->components->info("Revoked {$revoked} existing storefront token(s).");
            }
        }

        $expiresAt = $days !== '' ? now()->addDays((int) $days) : null;
        $token = $account->createToken(self::TOKEN_NAME, self::ABILITIES, $expiresAt);

        if ($expiresAt !== null) {
            $this->components->warn("It expires {$expiresAt->toIso8601String()}: rotate before then (`--rotate --grace-hours=24`).");
        }

        $this->components->info('Storefront token issued with abilities: '.implode(', ', self::ABILITIES));
        $this->components->warn('Copy it now; it is not stored and will not be shown again.');
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
