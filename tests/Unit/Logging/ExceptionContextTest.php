<?php

declare(strict_types=1);

use App\Support\Logging\ExceptionContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;

// Audit S-9: what a log line may say about an exception.

it('keeps only the SQLSTATE and driver code of a query exception, never the SQL or its bindings', function (): void {
    $pdo = new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '01712345678' for key 'customers.phone'");
    $pdo->errorInfo = ['23000', 1062, "Duplicate entry '01712345678' for key 'customers.phone'"];
    $e = new QueryException('mysql', 'insert into addresses (line, landmark) values (?, ?)', ['House 12, Road 5, Dhanmondi', 'Opposite the mosque'], $pdo);

    $context = ExceptionContext::of($e);

    expect($context['exception'])->toBe(QueryException::class)
        ->and($context['message'])->toBe('SQLSTATE[23000] 1062')
        ->and(json_encode($context))->not->toContain('Dhanmondi')
        ->not->toContain('mosque')
        ->not->toContain('01712345678')
        ->not->toContain('insert into');
});

it('keeps only the status of an HTTP client exception, never the provider body', function (): void {
    $e = new RequestException(new Response(new GuzzleHttp\Psr7\Response(500, [], '{"recipient_address":"House 12, Road 5, Dhanmondi"}')));

    expect(ExceptionContext::message($e))->toBe('HTTP 500');
});

it('keeps the first line of any other message, shortened, with a trailing SQL clause cut', function (): void {
    expect(ExceptionContext::message(new RuntimeException("Booking failed\nbody: secret")))->toBe('Booking failed')
        ->and(ExceptionContext::message(new RuntimeException('Wrapped: SQLSTATE[HY000] (Connection: mysql, SQL: update orders set note = \'House 12\')')))->toBe('Wrapped: SQLSTATE[HY000]')
        ->and(mb_strlen(ExceptionContext::message(new RuntimeException(str_repeat('x', 500)))))->toBe(201);
});
