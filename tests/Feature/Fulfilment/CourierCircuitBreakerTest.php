<?php

declare(strict_types=1);

use App\Domain\Fulfilment\Services\CourierCircuitBreaker;

// AUDIT A-16 (batch 8): the failure count is atomic (add + increment) and keeps its old window,
// an hour from the latest failure.

beforeEach(function (): void {
    config(['couriers.circuit_breaker.failure_threshold' => 3, 'couriers.circuit_breaker.open_minutes' => 5]);
});

it('opens after the threshold of failures and resets the count', function (): void {
    $breaker = app(CourierCircuitBreaker::class);

    $breaker->recordFailure('pathao');
    $breaker->recordFailure('pathao');
    expect($breaker->failures('pathao'))->toBe(2)
        ->and($breaker->isOpen('pathao'))->toBeFalse();

    $breaker->recordFailure('pathao');
    expect($breaker->isOpen('pathao'))->toBeTrue()
        ->and($breaker->failures('pathao'))->toBe(0)
        ->and($breaker->retryAfterSeconds('pathao'))->toBeGreaterThan(290);
});

it('keeps the count for an hour from the latest failure, not the first', function (): void {
    $breaker = app(CourierCircuitBreaker::class);

    $breaker->recordFailure('redx');
    $this->travel(50)->minutes();
    $breaker->recordFailure('redx');
    $this->travel(50)->minutes(); // 100 minutes after the first, 50 after the latest

    expect($breaker->failures('redx'))->toBe(2);

    $this->travel(11)->minutes(); // 61 minutes after the latest
    expect($breaker->failures('redx'))->toBe(0);
});

it('counts per provider and closes on success', function (): void {
    $breaker = app(CourierCircuitBreaker::class);

    $breaker->recordFailure('carrybee');
    $breaker->recordFailure('steadfast');
    expect($breaker->failures('carrybee'))->toBe(1)->and($breaker->failures('steadfast'))->toBe(1);

    $breaker->recordSuccess('carrybee');
    expect($breaker->failures('carrybee'))->toBe(0)->and($breaker->failures('steadfast'))->toBe(1);
});
