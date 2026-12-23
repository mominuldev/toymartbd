<?php

declare(strict_types=1);

namespace App\Domain\Content\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * "Clear cache" got no confirmation from the storefront. The message is ours and translated,
 * so ProblemDetails shows it even on the 503.
 */
final class StorefrontCacheNotCleared extends HttpException
{
    /** The address or secret is missing or wrong: trying again cannot help. */
    public static function misconfigured(string $message): self
    {
        return new self(409, $message);
    }

    public static function unreachable(string $message, ?Throwable $previous = null): self
    {
        return new self(503, $message, $previous);
    }
}
