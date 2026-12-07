<?php

declare(strict_types=1);

namespace App\Domain\Notification\Drivers;

use App\Domain\Notification\Contracts\SmsBalanceSource;
use App\Domain\Notification\Contracts\SmsGateway;
use App\Domain\Notification\DTOs\SmsBalance;
use App\Domain\Notification\DTOs\SmsResult;
use App\Domain\Notification\Services\MessagingSettings;
use App\Domain\Notification\Support\SmsSegments;
use App\Domain\Notification\Support\SmsTariff;
use App\Support\PhoneNumber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Facades\Log;

/**
 * REVE SMS reseller API (the owner's provider, 2026-11-13), served for us from
 * `https://smpp.ajuratech.com:7790`.
 *
 * Contract, from the provider's own Postman collections and API sheet, plus a probe of
 * the live endpoint with dummy credentials on 2026-11-13:
 *   POST {base_url}/sendtext   JSON {apikey, secretkey, callerID, toUser, messageContent}
 *   → HTTP 200 ALWAYS, body {"Status": "...", "Text": "...", "Message_ID": "..."}
 *   errors seen: Status 109 "Invalid api key/secret key", 114 "Inappropriate request
 *   parameter" — both with an empty Message_ID.
 * We POST a JSON body rather than the documented GET query string so the API key and
 * secret never sit in a URL (proxy logs, exception messages).
 *
 * NOT yet confirmed with a real account: the success Status value and whether Bangla
 * (UCS-2) needs a flag. So "accepted" is decided by the provider handing back a
 * Message_ID — every error observed returns an empty one — rather than by guessing the
 * success code; a refusal is never mistaken for a send, and an accepted message is never
 * retried into a duplicate. The first real send with `php artisan toymart:sms:test`
 * settles both questions; record the answer here.
 *
 * Recipients go as 8801XXXXXXXXX (E.164 without the plus), the provider's format.
 * Nothing here logs the body (an OTP in a log is a credential), the secret, or a full
 * phone number (rule 20). Cost is the configured tariff, never the provider's word.
 *
 * Credentials come from MessagingSettings: entered at Admin → Integrations → Messaging
 * (encrypted in `settings`), with SMS_REVE_* env as the fallback.
 *
 * Balance (2026-12-08): the provider's "SMSServer" Postman collection lists
 *   POST {server}/api/v2/balance   JSON {apikey, secretkey, clienttransid}
 * on the same server software as `sendtext`, with the same key and secret. The collection
 * has NO sample response, so the reply is read defensively (see {@see self::balance()}):
 * a figure is shown only when the provider plainly gives one, never a guessed or zero one.
 * The API sheet also lists a billing-portal `smsClientBalance.jsp?client=CLIENT_ID`; it is
 * not used because it takes no secret at all. The first real check settles the response
 * shape and the unit; record both here.
 */
final readonly class ReveSmsGateway implements SmsBalanceSource, SmsGateway
{
    public function __construct(private Http $http, private SmsTariff $tariff, private MessagingSettings $settings) {}

    public function send(string $e164Phone, string $body, string $template): SmsResult
    {
        $segments = SmsSegments::count($body);
        // Admin → Integrations → Messaging first, env as the fallback; read per send, so a
        // credential changed in the admin applies to the next message without a restart.
        $config = $this->settings->reve();
        $masked = PhoneNumber::tryParse($e164Phone)?->masked() ?? '***';

        foreach (['base_url', 'api_key', 'secret_key', 'sender_id'] as $key) {
            if (! is_string($config[$key] ?? null) || $config[$key] === '') {
                return SmsResult::rejected("reve driver is not configured: {$key} is missing.", $segments);
            }
        }

        try {
            $response = $this->http
                ->timeout($config['timeout'])
                ->acceptJson()
                ->asJson()
                ->post(rtrim((string) $config['base_url'], '/').'/sendtext', [
                    'apikey' => $config['api_key'],
                    'secretkey' => $config['secret_key'],
                    'callerID' => $config['sender_id'],
                    'toUser' => ltrim($e164Phone, '+'),
                    'messageContent' => $body,
                ]);
        } catch (ConnectionException $e) {
            Log::warning('sms.reve.connection_failed', ['to' => $masked, 'template' => $template, 'exception' => $e::class]);

            return SmsResult::rejected('reve: could not reach the SMS provider.', $segments);
        }

        $payload = $response->json();
        $status = is_array($payload) ? (string) ($payload['Status'] ?? '') : '';
        $text = is_array($payload) ? (string) ($payload['Text'] ?? '') : '';
        $messageId = is_array($payload) ? trim((string) ($payload['Message_ID'] ?? '')) : '';

        if ($response->successful() && $messageId !== '') {
            Log::info('sms.reve.accepted', ['to' => $masked, 'template' => $template, 'status' => $status, 'text' => $text, 'segments' => $segments]);

            return SmsResult::accepted($messageId, $segments, $this->tariff->costFor($segments));
        }

        Log::warning('sms.reve.rejected', ['to' => $masked, 'template' => $template, 'http' => $response->status(), 'status' => $status, 'text' => $text]);

        return SmsResult::rejected(
            $text !== '' ? "reve {$status}: {$text}" : "reve: unexpected response (HTTP {$response->status()}).",
            $segments,
        );
    }

    /**
     * The account balance, from `POST {base_url}/api/v2/balance`.
     *
     * The response shape is unconfirmed, so a figure is taken only from a numeric field
     * whose name contains "balance" (top level or one level down), or from a body that is
     * nothing but a number. Anything else is "unavailable" with the provider's Status/Text,
     * which is how its other endpoints report errors.
     */
    public function balance(): SmsBalance
    {
        $config = $this->settings->reve();
        foreach (['base_url', 'api_key', 'secret_key'] as $key) {
            if (! is_string($config[$key] ?? null) || $config[$key] === '') {
                return SmsBalance::notConfigured("reve driver is not configured: {$key} is missing.");
            }
        }

        try {
            $response = $this->http
                ->timeout($config['timeout'])
                ->acceptJson()
                ->asJson()
                ->post(rtrim((string) $config['base_url'], '/').'/api/v2/balance', [
                    'apikey' => $config['api_key'],
                    'secretkey' => $config['secret_key'],
                    // Our reference for the request; the provider echoes nothing we rely on.
                    'clienttransid' => (string) random_int(100000000, 999999999),
                ]);
        } catch (ConnectionException $e) {
            Log::warning('sms.reve.balance.connection_failed', ['exception' => $e::class]);

            return SmsBalance::unavailable('reve: could not reach the SMS provider.');
        }

        $payload = $response->json();
        $amount = $response->successful() ? $this->balanceFrom($payload, $response->body()) : null;
        if ($amount !== null) {
            return SmsBalance::available($amount);
        }

        $status = is_array($payload) ? trim((string) ($payload['Status'] ?? $payload['status'] ?? '')) : '';
        $text = is_array($payload) ? trim((string) ($payload['Text'] ?? $payload['text'] ?? $payload['message'] ?? '')) : '';
        Log::warning('sms.reve.balance.unreadable', ['http' => $response->status(), 'status' => $status, 'text' => $text]);

        return SmsBalance::unavailable(
            $text !== '' ? trim("reve {$status}").": {$text}" : "reve: unexpected balance response (HTTP {$response->status()}).",
        );
    }

    /** A numeric "balance" field, or a bare-number body; null when neither is there. */
    private function balanceFrom(mixed $payload, string $body): ?string
    {
        if (is_array($payload)) {
            foreach ([$payload, ...array_values(array_filter($payload, is_array(...)))] as $level) {
                foreach ($level as $key => $value) {
                    if (is_string($key) && str_contains(strtolower($key), 'balance') && ($number = $this->number($value)) !== null) {
                        return $number;
                    }
                }
            }

            return null;
        }

        return $this->number($body);
    }

    private function number(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (! is_string($value)) {
            return null;
        }
        $clean = str_replace(',', '', trim($value));

        return is_numeric($clean) ? $clean : null;
    }
}
