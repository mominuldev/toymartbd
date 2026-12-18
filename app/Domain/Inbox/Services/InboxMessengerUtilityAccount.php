<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Notification\Contracts\MessengerUtilityAccount;
use App\Domain\Notification\DTOs\MessengerSendResult;
use App\Domain\Notification\DTOs\MessengerTemplateResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * The Inbox's Facebook Page, lent to Notification for Messenger utility messages through its
 * contract (rule 2). One Page, one stored Page token — never a second copy of the secret.
 *
 * From Meta's "Send a utility message" page (read 2026-12-18), UNVERIFIED against a live Page:
 *  - Create: `POST /{page-id}/message_templates` `{name, language, category: UTILITY,
 *    parameter_format: NAMED, components: [{type: BODY, text, example: {body_text_named_params}}]}`;
 *    answer `{id, status, category}`. Meta says approval comes "within seconds of creation".
 *  - Read: `GET /{page-id}/message_templates?name=…`. The page's list example shows no `status`;
 *    we ask for it with `fields` — ASSUMED to work as on the WhatsApp Business Account endpoint.
 *  - Send: `POST /{page-id}/messages` `{recipient: {id: PSID}, messaging_type: UTILITY,
 *    message: {template: {name, language: {code}, components: [{type: body, parameters:
 *    [{type: text, parameter_name, text}]}]}}}`; answer `{recipient_id, message_id}`.
 *  - Meta's examples pass the token as an `access_token` query parameter; like
 *    {@see \App\Domain\Inbox\Drivers\MessengerDriver} we send it as a Bearer header, so it can
 *    never appear in a logged URL.
 *  - Whether the customer must have written to the Page before, and any time limit after their
 *    last message, are NOT stated on that page. A linked chat means they have written to us.
 */
final readonly class InboxMessengerUtilityAccount implements MessengerUtilityAccount
{
    public function __construct(private InboxChannelSettings $settings) {}

    public function canSend(): bool
    {
        return $this->settings->driver(InboxChannel::Messenger) === 'messenger'
            && $this->settings->isSet(InboxChannel::Messenger, 'page_id')
            && $this->settings->isSet(InboxChannel::Messenger, 'page_access_token');
    }

    public function recipient(int $customerId): ?string
    {
        $psid = Conversation::query()
            ->where('channel', InboxChannel::Messenger->value)
            ->where('customer_id', $customerId)
            ->whereNull('not_customer_at')
            ->orderByDesc('last_inbound_at')
            ->orderByDesc('id')
            ->value('external_thread_id');

        return is_string($psid) && $psid !== '' ? $psid : null;
    }

    public function createTemplate(string $name, string $language, string $body, array $examples): MessengerTemplateResult
    {
        if (! $this->canSend()) {
            return MessengerTemplateResult::failed('not_configured', configuration: true);
        }

        $named = [];
        foreach ($examples as $param => $example) {
            $named[] = ['param_name' => $param, 'example' => $example];
        }
        $component = ['type' => 'BODY', 'text' => $body];
        if ($named !== []) {
            $component['example'] = ['body_text_named_params' => $named];
        }

        $response = $this->call(fn (PendingRequest $http): Response => $http->post($this->url('message_templates'), [
            'name' => $name,
            'language' => $language,
            'category' => 'UTILITY',
            'parameter_format' => 'NAMED',
            'components' => [$component],
        ]), 'create_template');

        if ($response->successful()) {
            $status = $response->json('status');

            return MessengerTemplateResult::found(is_string($status) && $status !== '' ? $status : 'PENDING', self::id($response->json('id')));
        }

        return MessengerTemplateResult::failed(self::error($response), configuration: $response->status() === 401 || $response->status() === 403);
    }

    public function findTemplate(string $name, string $language): MessengerTemplateResult
    {
        if (! $this->canSend()) {
            return MessengerTemplateResult::failed('not_configured', configuration: true);
        }

        $response = $this->call(fn (PendingRequest $http): Response => $http->get($this->url('message_templates'), [
            'name' => $name,
            'fields' => 'id,name,language,status,category',
        ]), 'find_template');

        if (! $response->successful()) {
            return MessengerTemplateResult::failed(self::error($response), configuration: $response->status() === 401 || $response->status() === 403);
        }

        $rows = $response->json('data');
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row) && ($row['name'] ?? null) === $name && ($row['language'] ?? null) === $language) {
                $status = $row['status'] ?? null;

                return MessengerTemplateResult::found(is_string($status) && $status !== '' ? $status : 'PENDING', self::id($row['id'] ?? null));
            }
        }

        return MessengerTemplateResult::missing();
    }

    public function sendTemplate(string $psid, string $name, string $language, array $parameters, string $template): MessengerSendResult
    {
        if (! $this->canSend()) {
            return MessengerSendResult::rejected('not_configured');
        }

        $values = [];
        foreach ($parameters as $param => $value) {
            $values[] = ['type' => 'text', 'parameter_name' => $param, 'text' => $value];
        }
        $components = $values === [] ? [] : [['type' => 'body', 'parameters' => $values]];

        $response = $this->call(fn (PendingRequest $http): Response => $http->post($this->url('messages'), [
            'recipient' => ['id' => $psid],
            'messaging_type' => 'UTILITY',
            'message' => ['template' => ['name' => $name, 'language' => ['code' => $language], 'components' => $components]],
        ]), 'send', $template);

        if ($response->successful()) {
            $id = $response->json('message_id');

            return is_string($id) && $id !== ''
                ? MessengerSendResult::accepted(mb_substr($id, 0, 128))
                : MessengerSendResult::rejected('provider_error: accepted without a message id');
        }

        return MessengerSendResult::rejected(self::error($response));
    }

    /**
     * One Graph call. Unreachable, 5xx and 429 throw (the job retries); anything else is returned.
     *
     * @param  callable(PendingRequest): Response  $request
     */
    private function call(callable $request, string $operation, ?string $template = null): Response
    {
        $timeout = config('inbox.timeout', 10);
        $http = Http::withToken((string) $this->settings->get(InboxChannel::Messenger, 'page_access_token'))
            ->acceptJson()
            ->timeout(is_int($timeout) ? $timeout : 10);

        try {
            $response = $request($http);
        } catch (ConnectionException) {
            throw new RuntimeException('Messenger Graph API unreachable.');
        }

        if (! $response->successful()) {
            // The Graph error code and HTTP status only — never the token, PSID or body (rule 20).
            Log::warning('notifications.messenger.refused', ['operation' => $operation, 'template' => $template, 'status' => $response->status(), 'code' => $response->json('error.code')]);
        }
        if ($response->serverError() || $response->status() === 429) {
            throw new RuntimeException("Messenger Graph API answered {$response->status()}.");
        }

        return $response;
    }

    private function url(string $edge): string
    {
        $version = config('inbox.graph_version');
        $base = config('inbox.graph_base_url');

        return rtrim(is_string($base) && $base !== '' ? $base : 'https://graph.facebook.com', '/')
            .'/'.(is_string($version) && $version !== '' ? $version : 'v27.0')
            .'/'.rawurlencode((string) $this->settings->get(InboxChannel::Messenger, 'page_id'))
            .'/'.$edge;
    }

    /** `provider_error:{graph code}: {Meta's message}` — Meta's message names the problem, never a secret. */
    private static function error(Response $response): string
    {
        $code = $response->json('error.code');
        $code = is_int($code) || is_string($code) ? (string) $code : (string) $response->status();
        $message = $response->json('error.error_user_msg') ?? $response->json('error.message');

        return mb_substr('provider_error:'.$code.(is_string($message) && $message !== '' ? ': '.$message : ''), 0, 500);
    }

    private static function id(mixed $id): ?string
    {
        return is_string($id) || is_int($id) ? (string) $id : null;
    }
}
