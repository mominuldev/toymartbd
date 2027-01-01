<?php

declare(strict_types=1);

namespace App\Http\Problems;

use App\Domain\Ai\Exceptions\AiException;
use App\Domain\Content\Blocks\Exceptions\DraftConflict;
use App\Domain\Content\Exceptions\StorefrontCacheNotCleared;
use App\Domain\Customer\Exceptions\PhoneAlreadyRegistered;
use App\Domain\Seo\SearchConsole\SearchConsoleException;
use App\Http\Resources\Admin\Content\CmsHomeDraftResource;
use App\Support\Logging\RequestId;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * An RFC 9457 problem document: `{ type, title, status, detail, errors? }`
 * served as `application/problem+json`.
 *
 * Validation `errors` is a flat list of `{ field, message }` — one entry per
 * message, `field` in dot notation (`items.0.qty`). A list rather than a keyed
 * object so it maps onto one simple OpenAPI schema and keeps message order.
 */
final readonly class ProblemDetails implements Responsable
{
    public const string CONTENT_TYPE = 'application/problem+json';

    /**
     * @param  list<array{field: string, message: string, line?: int}>|null  $errors  `line`: a file import's row (redirect CSV)
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>|null  $debug  only ever set when app.debug is true
     * @param  array<string, mixed>  $extensions  RFC 9457 extension members for a specific `type` (e.g. `usages` on media-in-use)
     */
    public function __construct(
        public ProblemType $type,
        public int $status,
        public string $detail,
        public ?array $errors = null,
        public array $headers = [],
        public ?array $debug = null,
        public array $extensions = [],
    ) {}

    public static function make(ProblemType $type, ?string $detail = null): self
    {
        return new self($type, $type->status(), $detail ?? $type->defaultDetail());
    }

    public static function fromThrowable(Throwable $e): self
    {
        $problem = match (true) {
            $e instanceof ValidationException => new self(
                ProblemType::ValidationError,
                $e->status,
                ProblemType::ValidationError->defaultDetail(),
                self::flattenErrors($e->errors()),
            ),
            $e instanceof AuthenticationException => self::make(ProblemType::Unauthenticated),
            // "Create an account" for a registered phone: its own stable type (storefront, 2026-11-20).
            $e instanceof PhoneAlreadyRegistered => self::make(ProblemType::PhoneAlreadyRegistered, $e->getMessage()),
            // AI messages are ours (no key, no prompt, no provider body), so safe to show.
            $e instanceof AiException => match ($e->reason) {
                AiException::NOT_CONFIGURED => self::make(ProblemType::AiNotConfigured),
                AiException::CAP_REACHED => self::make(ProblemType::AiCapReached),
                AiException::NOT_SHARED => self::make(ProblemType::AiNotShared, $e->getMessage()),
                default => new self(ProblemType::AiUnavailable, 503, $e->getMessage(), [['field' => 'ai', 'message' => $e->reason]]),
            },
            // Search Console (audit S-3): a fixed, translated detail and the reason code — never Google's text.
            $e instanceof SearchConsoleException => $e->reason === SearchConsoleException::NOT_CONNECTED
                ? self::make(ProblemType::SearchConsoleNotConnected, (string) __('seo.search_console.problem.not_connected'))
                : new self(ProblemType::SearchConsoleUnavailable, 503, (string) __('seo.search_console.problem.unavailable', ['why' => __('seo.search_console.reason.'.$e->reason)]), [['field' => 'search_console', 'message' => $e->reason]]),
            // Section builder: the editor needs the current draft to offer "load theirs" or "keep mine".
            $e instanceof DraftConflict => new self(ProblemType::DraftConflict, 409, $e->getMessage(), extensions: [
                'draft' => CmsHomeDraftResource::forPlacement($e->placement)->resolve(),
            ]),
            // "Clear cache": our own translated text, shown on the 503 too.
            $e instanceof StorefrontCacheNotCleared => self::make(ProblemType::fromStatus($e->getStatusCode()), $e->getMessage()),
            $e instanceof HttpExceptionInterface => self::fromHttpException($e),
            default => self::make(ProblemType::ServerError),
        };

        if (config('app.debug') === true && $problem->status >= 500) {
            return new self($problem->type, $problem->status, $problem->detail, $problem->errors, $problem->headers, [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        }

        return $problem;
    }

    private static function fromHttpException(HttpExceptionInterface $e): self
    {
        $status = $e->getStatusCode();
        // Laravel's maintenance middleware throws a plain 503 HttpException (with `Retry-After` from
        // `artisan down --retry`, kept below); only the maintenance flag tells it apart from a
        // feature-level 503 such as DeliveryQuoteUnavailable.
        $type = $status === 503 && app()->isDownForMaintenance()
            ? ProblemType::Maintenance
            : ProblemType::fromStatus($status);

        /** @var array<string, string> $headers */
        $headers = $e->getHeaders();

        return new self($type, $status, self::safeDetail($e, $type), headers: $headers);
    }

    /**
     * Only 4xx messages written deliberately (e.g. a Policy deny reason or an
     * `abort(409, '…')`) are passed through. 5xx and not-found never are:
     * ModelNotFoundException names the model class and ids.
     */
    private static function safeDetail(HttpExceptionInterface $e, ProblemType $type): string
    {
        $message = $e->getMessage();

        if ($message === ''
            || $e->getStatusCode() >= 500
            || $type === ProblemType::NotFound
            || $type === ProblemType::MethodNotAllowed
            || $e->getPrevious() instanceof ModelNotFoundException) {
            return $type->defaultDetail();
        }

        return $message;
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     * @return list<array{field: string, message: string}>
     */
    private static function flattenErrors(array $errors): array
    {
        $flat = [];

        foreach ($errors as $field => $messages) {
            foreach ($messages as $message) {
                $flat[] = ['field' => (string) $field, 'message' => $message];
            }
        }

        return $flat;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        // The X-Request-Id (AssignRequestId), so a customer can quote it to support.
        $requestId = Context::get(RequestId::CONTEXT_KEY);

        return array_filter([
            'type' => $this->type->uri(),
            'title' => $this->type->title(),
            'status' => $this->status,
            'detail' => $this->detail,
            'errors' => $this->errors,
            ...$this->extensions,
            'request_id' => is_string($requestId) ? $requestId : null,
            'debug' => $this->debug,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  Request  $request
     */
    public function toResponse($request): JsonResponse
    {
        return new JsonResponse(
            $this->toArray(),
            $this->status,
            [...$this->headers, 'Content-Type' => self::CONTENT_TYPE],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }
}
