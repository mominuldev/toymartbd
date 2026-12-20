<?php

declare(strict_types=1);

use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Models\NotificationTemplate;
use App\Domain\Notification\Models\NotificationTemplateVersion;
use App\Domain\Notification\Services\TemplateMeasurer;
use App\Domain\Notification\Support\TemplateCatalog;

/*
 * Audit D-13: the rebrand edited two applied migrations. On a database that ran them afterwards,
 * "Toy Mart BD" became "Smart Junior BD" and a stale birthday row kept its batch-1 copy. The
 * forward-fix migration repairs both and leaves an admin's own edits alone.
 */

function runRebrandFix(): void
{
    (require database_path('migrations/2026_12_30_300000_fix_rebranded_notification_template_copy.php'))->up();
}

it('turns "Smart Junior BD" back into "Smart Junior", keeping the old copy as a version', function (): void {
    $row = NotificationTemplate::for('order.placed', NotificationChannel::Sms);
    $row->forceFill(['body_en' => 'Smart Junior BD: order {order_number} placed. Track: {tracking_url}'])->saveQuietly();
    $versions = NotificationTemplateVersion::query()->where('notification_template_id', $row->id)->count();

    runRebrandFix();

    $row->refresh();
    expect($row->body_en)->toBe('Smart Junior: order {order_number} placed. Track: {tracking_url}')
        ->and($row->chars_en)->toBe(app(TemplateMeasurer::class)->measure('order.placed', NotificationChannel::Sms, 'en', $row->body_en)['chars'])
        ->and(NotificationTemplateVersion::query()->where('notification_template_id', $row->id)->count())->toBeGreaterThan($versions);
});

it('moves a birthday row still holding the batch-1 copy to the catalog copy', function (): void {
    $sms = NotificationTemplate::for('customer.birthday', NotificationChannel::Sms);
    $sms->forceFill([
        'body_en' => 'Happy birthday, {name}! Warm wishes from everyone at Smart Junior BD. {store_url}',
        'body_bn' => 'শুভ জন্মদিন, {name}! Smart Junior-এর সবার পক্ষ থেকে শুভেচ্ছা। {store_url}',
    ])->saveQuietly();

    runRebrandFix();

    $copy = TemplateCatalog::find('customer.birthday')['channels']['sms'];
    expect($sms->refresh()->body_en)->toBe($copy['body_en'])
        ->and($sms->body_bn)->toBe($copy['body_bn']);
});

it('leaves an edited birthday row and clean rows alone', function (): void {
    $sms = NotificationTemplate::for('customer.birthday', NotificationChannel::Sms);
    $sms->forceFill(['body_en' => 'Happy birthday from the shop! {store_url}'])->saveQuietly();
    $before = NotificationTemplate::query()->orderBy('id')->get(['id', 'body_en', 'body_bn', 'updated_at'])->toArray();

    runRebrandFix();

    expect(NotificationTemplate::query()->orderBy('id')->get(['id', 'body_en', 'body_bn', 'updated_at'])->toArray())->toBe($before);
});
