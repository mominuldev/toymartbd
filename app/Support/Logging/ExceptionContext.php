<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Illuminate\Database\QueryException;
use Illuminate\Http\Client\RequestException;
use PDOException;
use Throwable;

/**
 * What a log line may say about an exception (audit S-9, CLAUDE.md rule 20).
 *
 * `$e->getMessage()` is not safe to log: a QueryException's message is the SQL **with its
 * bindings** (a phone number, an address line), a duplicate-key message quotes the value, and an
 * HTTP client exception's message carries the provider's response body. This keeps the class, the
 * code and a message with those parts removed. RedactSensitiveData still masks phones, e-mails and
 * secrets in whatever remains. `tests/Arch/LoggingTest.php` forbids `getMessage()` inside a
 * `Log::` call, so this is the one way to put an exception in a log line.
 */
final class ExceptionContext
{
    private const int MAX_MESSAGE = 200;

    /** @return array{exception: class-string<Throwable>, code: int|string, message: string} */
    public static function of(Throwable $e): array
    {
        return [
            'exception' => $e::class,
            'code' => $e->getCode(),
            'message' => self::message($e),
        ];
    }

    public static function message(Throwable $e): string
    {
        if ($e instanceof QueryException || $e instanceof PDOException) {
            // "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '…'" — keep the
            // state and the driver's error number only; the rest quotes values and the SQL.
            $info = $e instanceof QueryException ? $e->errorInfo : ($e->errorInfo ?? null);
            $driverCode = is_array($info) && isset($info[1]) && is_scalar($info[1]) ? ' '.$info[1] : '';

            return 'SQLSTATE['.(is_array($info) && isset($info[0]) && is_scalar($info[0]) ? $info[0] : $e->getCode()).']'.$driverCode;
        }

        if ($e instanceof RequestException) {
            return 'HTTP '.$e->response->status();
        }

        $first = strtok($e->getMessage(), "\r\n");
        $text = $first === false ? '' : $first;

        // Belt and braces for a QueryException wrapped in another exception's message.
        $text = (string) preg_replace('/\s*\((?:Connection: [^)]*?, )?SQL: .*$/s', '', $text);

        return mb_strlen($text) > self::MAX_MESSAGE ? mb_substr($text, 0, self::MAX_MESSAGE).'…' : $text;
    }
}
