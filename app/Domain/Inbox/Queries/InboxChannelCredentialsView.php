<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Queries;

use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Services\InboxChannels;
use App\Domain\Inbox\Services\InboxChannelSettings;
use App\Domain\Inbox\Services\MetaPageLogin;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * What Admin → Integrations → Messaging shows for the WhatsApp and Messenger inbox: the
 * driver, the account id, and for each secret ONLY whether it is set, where from and a
 * last-4 hint — never the value. Readiness comes from {@see InboxChannels::summary()}, so the
 * screen, the Integrations hub and the inbox header can never disagree. `verified` is always
 * what the driver says (false: no real Meta account has been connected).
 *
 * @phpstan-type SecretState array{set: bool, hint: ?string, source: ?string}
 * @phpstan-type LastCheck array{ok: bool, checked_at: string, display_name: ?string, display_number: ?string, quality_rating: ?string, error_code: ?string, error_message: ?string}
 *
 * @phpstan-import-type Activity from InboxChannelActivity
 *
 * @phpstan-type InstagramView array{state: 'connected'|'not_connected'|'needs_facebook', account_id: ?string, username: ?string, connected_at: ?string, enabled: bool, driver: string, webhook_url: string, webhook_ready: bool, send_ready: bool, verified: bool, last_check: ?LastCheck}
 * @phpstan-type ChannelView array{channel: string, driver: string, driver_source: string, account_id: ?string, account_id_source: ?string, business_account_id: ?string, business_account_id_source: ?string, human_agent: bool, human_agent_source: string, send_token: SecretState, app_secret: SecretState, verify_token: SecretState, webhook_url: string, webhook_ready: bool, send_ready: bool, verified: bool, last_check: ?LastCheck, connection: array{state: 'connected'|'reconnect'|'not_connected', reason: ?string, since: ?string}, activity: Activity, page_name: ?string, connected_at: ?string, connected_by: ?string, app_id: ?string, app_id_source: ?string, login_config_id: ?string, login_config_id_source: ?string, login_ready: bool, oauth_redirect_uri: ?string}
 */
final readonly class InboxChannelCredentialsView
{
    /** Graph errors that mean the saved token no longer works: only signing in again fixes them. */
    private const array RECONNECT_CODES = ['meta_190', 'not_subscribed'];

    public function __construct(private InboxChannelSettings $settings, private InboxChannels $channels, private InboxChannelActivity $activity, private MetaPageLogin $login) {}

    /** @return array{whatsapp: ChannelView, messenger: ChannelView, instagram: InstagramView} */
    public function get(): array
    {
        $summary = [];
        foreach ($this->channels->summary() as $row) {
            $summary[$row['channel']] = $row;
        }

        return [
            'whatsapp' => $this->channel(InboxChannel::WhatsApp, $summary['whatsapp']),
            'messenger' => $this->channel(InboxChannel::Messenger, $summary['messenger']),
            'instagram' => $this->instagram($summary['instagram']),
        ];
    }

    /**
     * Instagram (F7): reached through the Messenger Page, so "needs Facebook" until a Page is
     * connected; "connected" once the Page's Instagram account is saved.
     *
     * @param  array{channel: string, driver: string, verified: bool, webhook_ready: bool, send_ready: bool}  $summary
     * @return InstagramView
     */
    private function instagram(array $summary): array
    {
        $pageReady = $this->settings->isSet(InboxChannel::Messenger, 'page_id') && $this->settings->isSet(InboxChannel::Messenger, 'page_access_token');
        $accountId = $this->settings->get(InboxChannel::Instagram, 'account_id');
        $driver = $this->settings->driver(InboxChannel::Instagram);

        return [
            'state' => ! $pageReady ? 'needs_facebook' : ($accountId === null ? 'not_connected' : 'connected'),
            'account_id' => $accountId,
            'username' => $this->settings->get(InboxChannel::Instagram, 'username'),
            'connected_at' => $this->settings->stored(InboxChannel::Instagram, 'connected_at'),
            'enabled' => $driver === 'instagram',
            'driver' => $driver,
            'webhook_url' => rtrim((string) config('app.url'), '/').'/api/v1/webhooks/inbox/instagram',
            'webhook_ready' => $summary['webhook_ready'],
            'send_ready' => $summary['send_ready'],
            'verified' => $summary['verified'],
            'last_check' => self::lastCheck($this->settings->lastCheck(InboxChannel::Instagram)),
        ];
    }

    /**
     * @param  array{channel: string, driver: string, verified: bool, webhook_ready: bool, send_ready: bool}  $summary
     * @return ChannelView
     */
    private function channel(InboxChannel $channel, array $summary): array
    {
        $idName = InboxChannelSettings::ACCOUNT_ID[$channel->value];

        return [
            'channel' => $channel->value,
            'driver' => $this->settings->driver($channel),
            'driver_source' => $this->settings->source($channel, 'driver') ?? 'env',
            'account_id' => $this->settings->get($channel, $idName),
            'account_id_source' => $this->settings->source($channel, $idName),
            // WhatsApp only (template sync); null for Messenger.
            'business_account_id' => $channel === InboxChannel::WhatsApp ? $this->settings->get($channel, 'business_account_id') : null,
            'business_account_id_source' => $channel === InboxChannel::WhatsApp ? $this->settings->source($channel, 'business_account_id') : null,
            // Messenger only (HUMAN_AGENT tag, 7 days); always false for WhatsApp.
            'human_agent' => $channel === InboxChannel::Messenger && $this->settings->enabled($channel, 'human_agent'),
            'human_agent_source' => $channel === InboxChannel::Messenger ? $this->settings->flagSource($channel, 'human_agent') : 'env',
            'send_token' => $this->secret($channel, InboxChannelSettings::SEND_TOKEN[$channel->value]),
            'app_secret' => $this->secret($channel, 'app_secret'),
            'verify_token' => $this->secret($channel, 'verify_token'),
            // What to paste into Meta's "Callback URL": absolute, from APP_URL.
            'webhook_url' => rtrim((string) config('app.url'), '/').'/api/v1/webhooks/inbox/'.$channel->value,
            'webhook_ready' => $summary['webhook_ready'],
            'send_ready' => $summary['send_ready'],
            'verified' => $summary['verified'],
            'last_check' => $lastCheck = self::lastCheck($this->settings->lastCheck($channel)),
            'connection' => $this->connection($channel, $summary['send_ready'], $lastCheck),
            'activity' => $this->activity->for($channel),
            // Messenger: "Continue with Facebook" (Inbox › Channels › Facebook Page).
            'page_name' => $channel === InboxChannel::Messenger ? $this->settings->stored($channel, 'page_name') : null,
            'connected_at' => $channel === InboxChannel::Messenger ? $this->settings->stored($channel, 'connected_at') : null,
            'connected_by' => $channel === InboxChannel::Messenger ? $this->connectedBy() : null,
            'app_id' => $channel === InboxChannel::Messenger ? $this->settings->get($channel, 'app_id') : null,
            'app_id_source' => $channel === InboxChannel::Messenger ? $this->settings->source($channel, 'app_id') : null,
            'login_config_id' => $channel === InboxChannel::Messenger ? $this->settings->get($channel, 'login_config_id') : null,
            'login_config_id_source' => $channel === InboxChannel::Messenger ? $this->settings->source($channel, 'login_config_id') : null,
            'login_ready' => $channel === InboxChannel::Messenger && $this->login->configured(),
            'oauth_redirect_uri' => $channel === InboxChannel::Messenger ? MetaPageLogin::redirectUri() : null,
        ];
    }

    /**
     * `not_connected` (no account id or send token), `reconnect` (Meta refused the token, or the
     * Page dropped our app — the last test said so, or a send failed with error 190 after the
     * last good test / connection), otherwise `connected`. `since` is when the problem was seen.
     *
     * @param  LastCheck|null  $lastCheck
     * @return array{state: 'connected'|'reconnect'|'not_connected', reason: ?string, since: ?string}
     */
    private function connection(InboxChannel $channel, bool $sendReady, ?array $lastCheck): array
    {
        if (! $sendReady) {
            return ['state' => 'not_connected', 'reason' => null, 'since' => null];
        }
        if ($lastCheck !== null && ! $lastCheck['ok'] && in_array($lastCheck['error_code'], self::RECONNECT_CODES, true)) {
            return ['state' => 'reconnect', 'reason' => $lastCheck['error_code'], 'since' => $lastCheck['checked_at']];
        }

        $failed = $this->activity->lastTokenFailureAt($channel);
        $goodSince = $lastCheck !== null && $lastCheck['ok'] ? Carbon::parse($lastCheck['checked_at']) : null;
        $connectedAt = $channel === InboxChannel::Messenger ? $this->settings->stored($channel, 'connected_at') : null;
        if ($connectedAt !== null && ($goodSince === null || Carbon::parse($connectedAt)->greaterThan($goodSince))) {
            $goodSince = Carbon::parse($connectedAt);
        }
        if ($failed !== null && ($goodSince === null || $failed->greaterThan($goodSince))) {
            return ['state' => 'reconnect', 'reason' => 'meta_190', 'since' => $failed->toIso8601String()];
        }

        return ['state' => 'connected', 'reason' => null, 'since' => null];
    }

    /** Name of the staff member who connected the Page with Facebook, or null. */
    private function connectedBy(): ?string
    {
        $id = $this->settings->stored(InboxChannel::Messenger, 'connected_by');

        return $id !== null && ctype_digit($id) ? User::query()->whereKey((int) $id)->value('name') : null;
    }

    /**
     * @param  array<string, mixed>|null  $raw
     * @return LastCheck|null
     */
    private static function lastCheck(?array $raw): ?array
    {
        if ($raw === null || ! is_string($raw['checked_at'] ?? null)) {
            return null;
        }
        $text = static fn (string $k): ?string => is_string($raw[$k] ?? null) ? $raw[$k] : null;

        return [
            'ok' => ($raw['ok'] ?? false) === true,
            'checked_at' => $raw['checked_at'],
            'display_name' => $text('display_name'),
            'display_number' => $text('display_number'),
            'quality_rating' => $text('quality_rating'),
            'error_code' => $text('error_code'),
            'error_message' => $text('error_message'),
        ];
    }

    /** @return array{set: bool, hint: ?string, source: ?string} */
    private function secret(InboxChannel $channel, string $name): array
    {
        $source = $this->settings->source($channel, $name);

        return ['set' => $source !== null, 'hint' => $this->settings->hint($channel, $name), 'source' => $source];
    }
}
