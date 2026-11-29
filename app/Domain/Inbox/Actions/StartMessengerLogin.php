<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Exceptions\MetaConnectionFailed;
use App\Domain\Inbox\Services\MetaPageLogin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Continue with Facebook", step 1: a one-time `state` bound to the signed-in staff member (so a
 * code arriving on someone else's session is refused — CSRF for the login redirect), and the
 * Facebook dialog URL the admin navigates to. Nothing is written to the database.
 */
final readonly class StartMessengerLogin
{
    public const string STATE_KEY = 'inbox:fb-login:state:';

    /** Set beside the state when the owner ticked "Also ask for Instagram permissions" (F7). */
    public const string INSTAGRAM_KEY = 'inbox:fb-login:instagram:';

    public function __construct(private MetaPageLogin $login) {}

    /** @return array{url: string, redirect_uri: string} */
    public function handle(int $userId, bool $instagram = false): array
    {
        if (! $this->login->configured()) {
            throw new MetaConnectionFailed('Add the Meta app first: its App ID and App secret.', 'not_configured');
        }

        $state = Str::random(48);
        $ttl = now()->addMinutes((int) config('inbox.oauth_ttl_minutes', 10));
        Cache::put(self::STATE_KEY.$state, $userId, $ttl);
        if ($instagram) {
            Cache::put(self::INSTAGRAM_KEY.$state, true, $ttl);
        }

        return ['url' => $this->login->dialogUrl($state, $instagram), 'redirect_uri' => MetaPageLogin::redirectUri()];
    }
}
