<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Inbox\Services\LiveChatSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Guards every live-chat visitor endpoint except the public widget config (docs/api/live-chat.md):
 *
 *  - live chat must be switched on (Integrations › Live chat) → otherwise 409 `conflict`;
 *  - the visitor's browser Origin, forwarded by the storefront server as `X-Visitor-Origin`, must
 *    be one of the Allowed websites → otherwise 403 `forbidden`. An empty list is not checked.
 *
 * Runs after `auth:sanctum` + `storefront:read`, so only the storefront server reaches it.
 */
final class EnsureLiveChatAvailable
{
    public const string ORIGIN_HEADER = 'X-Visitor-Origin';

    public function __construct(private LiveChatSettings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->settings->enabled()) {
            throw new ConflictHttpException('Live chat is switched off.');
        }
        $origin = $request->headers->get(self::ORIGIN_HEADER);
        if (! $this->settings->originAllowed(is_string($origin) ? $origin : null)) {
            throw new AccessDeniedHttpException('This website may not use live chat.');
        }

        return $next($request);
    }
}
