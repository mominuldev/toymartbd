<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Models\LiveChatSession;
use Illuminate\Support\Str;

/**
 * Starts a visitor's live-chat session, or resumes the one their token names (docs/api/live-chat.md).
 *
 * A new session gets an opaque random token (48 characters, ~285 bits) that is returned ONCE — the
 * storefront server keeps it in an httpOnly cookie and forwards it as `X-Chat-Session`; only its
 * SHA-256 is stored. A token that is unknown, malformed or expired starts a fresh session (and a
 * fresh token): the old thread is not reachable without the token, by design.
 *
 * No conversation exists until the visitor's first message ({@see ReceiveLiveChatMessage}), so an
 * opened-and-closed widget leaves nothing in the admin Inbox.
 */
final readonly class StartLiveChatSession
{
    public function __construct(private RecordLiveChatPresence $presence) {}

    /**
     * @param  list<string>  $ownHosts
     * @return array{session: LiveChatSession, token: string|null} `token` only when the session is new
     */
    public function handle(?string $token, string $locale, ?string $path, ?string $referrer, ?string $utmSource, ?string $userAgent, array $ownHosts = []): array
    {
        $existing = LiveChatSession::findByToken($token);
        if ($existing !== null) {
            return ['session' => $this->presence->visit($existing, $path, $referrer, $utmSource, $locale, $userAgent, $ownHosts), 'token' => null];
        }

        $token = Str::random(48);
        $session = new LiveChatSession([
            'public_id' => strtolower((string) Str::ulid()),
            'token_hash' => LiveChatSession::hashToken($token),
            'locale' => $locale === 'en' ? 'en' : 'bn',
            'expires_at' => now()->addDays(LiveChatSession::LIFETIME_DAYS),
        ]);

        return ['session' => $this->presence->visit($session, $path, $referrer, $utmSource, $locale, $userAgent, $ownHosts, created: true), 'token' => $token];
    }
}
