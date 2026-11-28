<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront\LiveChat;

use App\Domain\Inbox\Models\LiveChatSession;
use App\Domain\Inbox\Services\LiveChatSettings;
use App\Http\Requests\ApiFormRequest;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Base for the live-chat visitor requests (docs/api/live-chat.md). The storefront server forwards
 * the visitor's opaque token as `X-Chat-Session`; an unknown, malformed or expired one is 404
 * `not-found`, and the widget starts a new session. Only the hash is ever looked up.
 *
 * Query parameters are an allowlist (rule 16): anything not in {@see self::allowedQuery()} → 400.
 */
abstract class LiveChatRequest extends ApiFormRequest
{
    public const string SESSION_HEADER = 'X-Chat-Session';

    private ?LiveChatSession $resolved = null;

    public function authorize(): bool
    {
        return true;
    }

    /** @return list<string> */
    protected function allowedQuery(): array
    {
        return [];
    }

    protected function prepareForValidation(): void
    {
        $unknown = array_diff(array_keys($this->query->all()), $this->allowedQuery());
        if ($unknown !== []) {
            $allowed = $this->allowedQuery();
            throw new BadRequestHttpException('Unknown query parameter(s): '.implode(', ', $unknown).'. Allowed: '.($allowed === [] ? 'none' : implode(', ', $allowed)).'.');
        }
    }

    public function chatSession(): LiveChatSession
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }
        $token = $this->header(self::SESSION_HEADER);
        $session = LiveChatSession::findByToken(is_string($token) ? $token : null);
        if ($session === null) {
            throw new NotFoundHttpException('No live chat session for this token; start a new one.');
        }

        return $this->resolved = $session;
    }

    /**
     * The store's own hosts (Allowed websites): a referrer from them is not a traffic source.
     *
     * @return list<string>
     */
    protected function ownHosts(): array
    {
        $hosts = [];
        foreach (app(LiveChatSettings::class)->all()['allowed_domains'] as $domain) {
            $hosts[] = explode(':', $domain)[0];
        }
        $storefront = parse_url((string) config('inbox.storefront_url'), PHP_URL_HOST);
        if (is_string($storefront)) {
            $hosts[] = strtolower($storefront);
        }

        return array_values(array_unique($hosts));
    }
}
