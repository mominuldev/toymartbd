<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/*
 * Audit D-23: the orphan report reads every listed reference column and never writes.
 */

it('reports no orphans on a clean database', function (): void {
    $this->artisan('toymart:db:orphans')->assertSuccessful();
});

it('counts a reference to a missing parent and fails', function (): void {
    // An existing database from before the D-23 foreign keys could hold this. SQLite checks a
    // deferred key at commit, and RefreshDatabase rolls back, so the orphan can be planted.
    DB::statement('PRAGMA defer_foreign_keys = ON');
    DB::table('slug_history')->insert([
        'sluggable_type' => 'product', 'sluggable_id' => 1, 'old_slug' => 'old', 'new_slug' => 'new',
        'user_id' => 999_999, 'created_at' => now(),
    ]);

    $this->artisan('toymart:db:orphans')
        ->expectsOutputToContain('1 orphaned value(s)')
        ->assertFailed();
});
