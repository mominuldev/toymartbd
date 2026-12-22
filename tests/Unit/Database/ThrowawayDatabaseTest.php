<?php

declare(strict_types=1);

use Tests\Support\ThrowawayDatabase;

it('allows SQLite, in memory or on disk', function (): void {
    ThrowawayDatabase::assert('sqlite', ':memory:', false);
    ThrowawayDatabase::assert('sqlite', '/tmp/x/load.sqlite', false);
})->throwsNoExceptions();

it('allows a MySQL database named *_testing', function (): void {
    ThrowawayDatabase::assert('mysql', 'toymartbd_testing', false);
})->throwsNoExceptions();

it('refuses the local development database', function (): void {
    ThrowawayDatabase::assert('mysql', 'toymartbd', false);
})->throws(RuntimeException::class, 'Refusing to run tests on the mysql database "toymartbd"');

it('names the cached config as the likely cause', function (): void {
    ThrowawayDatabase::assert('mysql', 'toymartbd', true);
})->throws(RuntimeException::class, 'php artisan config:clear');

it('refuses a name that only contains "testing"', function (): void {
    ThrowawayDatabase::assert('mysql', 'testing_live', false);
})->throws(RuntimeException::class);
