<?php

declare(strict_types=1);

use App\Domain\Tracking\Enums\DispatchStatus;
use App\Domain\Tracking\Models\TrackingEvent;
use App\Domain\Tracking\Support\SentPayloadScrubber;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;
use Tests\Support\RoleMatrix;

/*
 * Audit FU-A4 (rule 20): Meta CAPI `ph`/`em`/`fn`/`ln`/`ct`/`external_id` and GA4's
 * `sha256_*` are unsalted SHA-256 — a BD mobile number is recovered from its hash in
 * seconds. They are redacted before the "as sent" payload is stored, and again on the way out
 * of the tracking-event detail, so rows stored earlier never show a hash to a settings.view
 * holder either. The marker keeps "this was sent" visible.
 */

const HASH_PHONE_META = 'c327520f85b0c6058fed05dfc0a63d8755f325b6ea1b550824f4a8e380d75de1';

/** A Meta and a GA4 body exactly as the drivers build them, hashed user data included. */
function hashedSentPayload(): array
{
    return [
        'meta' => ['data' => [['event_name' => 'Purchase', 'user_data' => [
            'em' => [hash('sha256', 'rahela@example.com')],
            'ph' => [HASH_PHONE_META],
            'fn' => [hash('sha256', 'rahela')],
            'ln' => [hash('sha256', 'akter')],
            'ct' => [hash('sha256', 'dhaka')],
            'country' => [hash('sha256', 'bd')],
            'external_id' => [hash('sha256', '42')],
        ]]]],
        'ga4' => ['user_data' => [
            'sha256_email_address' => [hash('sha256', 'rahela@example.com')],
            'sha256_phone_number' => [hash('sha256', '+8801712345678')],
            'address' => [['sha256_first_name' => hash('sha256', 'rahela'), 'sha256_last_name' => hash('sha256', 'akter'), 'country' => 'BD']],
        ]],
    ];
}

/** @return list<string> */
function identifierHashes(): array
{
    return [
        HASH_PHONE_META, hash('sha256', '+8801712345678'), hash('sha256', 'rahela@example.com'),
        hash('sha256', 'rahela'), hash('sha256', 'akter'), hash('sha256', 'dhaka'), hash('sha256', '42'),
    ];
}

it('redacts every hashed identifier before the sent payload is stored', function (): void {
    $scrubbed = SentPayloadScrubber::scrub(hashedSentPayload());

    $json = (string) json_encode($scrubbed);
    foreach (identifierHashes() as $hash) {
        expect($json)->not->toContain($hash);
    }
    $user = $scrubbed['meta']['data'][0]['user_data'];
    expect($user['ph'])->toBe(SentPayloadScrubber::REDACTED)
        ->and($user['em'])->toBe(SentPayloadScrubber::REDACTED)
        ->and($user['external_id'])->toBe(SentPayloadScrubber::REDACTED)
        // The country hash is the same for every order: not personal, kept.
        ->and($user['country'])->toBe([hash('sha256', 'bd')])
        ->and($scrubbed['ga4']['user_data']['sha256_phone_number'])->toBe(SentPayloadScrubber::REDACTED)
        ->and($scrubbed['meta']['data'][0]['event_name'])->toBe('Purchase');
});

it('never returns a stored identifier hash from the event detail, to any role that may open it', function (Role $role, bool $allowed): void {
    $event = TrackingEvent::query()->create([
        'event_id' => (string) Str::uuid(),
        'event_name' => 'purchase',
        'source' => 'server',
        'value' => '1250.00',
        'currency' => 'BDT',
        // A row stored before the redaction: the hashes are in the database.
        'payload' => ['items' => [], 'sent' => hashedSentPayload()],
        'consent_state' => ['analytics' => true, 'ads' => true, 'mode' => 'opt_in', 'policy_version' => '2026-11'],
        'ga4_status' => DispatchStatus::Sent->value,
        'meta_status' => DispatchStatus::Sent->value,
        'occurred_at' => now(),
        'dispatched_at' => now(),
        'created_at' => now(),
    ]);

    RoleMatrix::assertFor($this, $role, $allowed, function () use ($event, $allowed) {
        $response = $this->getJson('/api/v1/admin/tracking/events/'.$event->id);
        if ($allowed) {
            $response->assertOk()
                ->assertJsonPath('payload.sent.meta.data.0.user_data.ph', SentPayloadScrubber::REDACTED)
                ->assertJsonPath('payload.sent.ga4.user_data.sha256_phone_number', SentPayloadScrubber::REDACTED);
            foreach (identifierHashes() as $hash) {
                expect($response->getContent())->not->toContain($hash);
            }
        }

        return $response;
    });
})->with(RoleMatrix::dataset(Permission::SettingsView));

it('also hides them from a custom role holding settings.view without customers.view_pii', function (): void {
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->create()->refresh();
    $user->givePermissionTo(Permission::SettingsView->value);
    $this->actingAs($user, 'web');
    $event = TrackingEvent::query()->create([
        'event_id' => (string) Str::uuid(), 'event_name' => 'purchase', 'source' => 'server', 'currency' => 'BDT',
        'payload' => ['sent' => hashedSentPayload()], 'consent_state' => [], 'ga4_status' => DispatchStatus::Sent->value,
        'meta_status' => DispatchStatus::Sent->value, 'occurred_at' => now(), 'created_at' => now(),
    ]);

    expect($this->getJson('/api/v1/admin/tracking/events/'.$event->id)->assertOk()->getContent())->not->toContain(HASH_PHONE_META);
});
