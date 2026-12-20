<?php

declare(strict_types=1);

use App\Domain\Notification\Actions\ReplaceUnchangedDefaultTemplate;
use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Models\NotificationTemplate;
use App\Domain\Notification\Services\TemplateMeasurer;
use App\Domain\Notification\Support\TemplateVersions;
use Illuminate\Database\Migrations\Migration;

/**
 * Forward fix for audit D-13 (docs/audits/full-review-2026-12/02-database.md). The rebrand commit
 * ran a blind search/replace over two migrations that had already been applied:
 *
 * - `2026_12_15_100000_rename_brand_in_notification_templates` lost its `/Toy Mart BD/` pattern,
 *   so on a database that ran it afterwards an English "Toy Mart BD" became "Smart Junior BD".
 * - `2026_12_02_200400_update_birthday_reminder_templates` compared rows against a baseline that
 *   already said "Smart Junior", so an untouched batch-1 birthday row kept its old copy.
 *
 * Those files are history and stay as they are. This migration repairs what they may have left
 * behind: "Smart Junior BD" becomes "Smart Junior" in every template field, then a birthday row
 * still holding the old default (as the broken rename left it) moves to the current catalog copy.
 * An admin's edit is kept; each changed row keeps its previous copy as a version and is
 * re-measured. Rows that never had the problem are untouched. Forward-only.
 */
return new class extends Migration
{
    private const FIELDS = ['subject_en', 'subject_bn', 'preheader_en', 'preheader_bn', 'body_en', 'body_bn'];

    public function up(): void
    {
        $measurer = app(TemplateMeasurer::class);

        foreach (NotificationTemplate::query()->orderBy('id')->get() as $row) {
            $changed = false;
            foreach (self::FIELDS as $field) {
                $value = $row->getAttribute($field);
                if (! is_string($value)) {
                    continue;
                }
                $fixed = (string) preg_replace('/Smart Junior BD\b/u', 'Smart Junior', $value);
                if ($fixed !== $value) {
                    $row->setAttribute($field, $fixed);
                    $changed = true;
                }
            }
            if (! $changed) {
                continue;
            }

            TemplateVersions::ensureBaseline(NotificationTemplate::query()->findOrFail($row->id));
            $en = $measurer->measure((string) $row->key, $row->channel, 'en', (string) $row->body_en);
            $bn = $measurer->measure((string) $row->key, $row->channel, 'bn', (string) $row->body_bn);
            $row->fill([
                'chars_en' => $en['chars'], 'chars_bn' => $bn['chars'],
                'segments_en' => $en['segments'], 'segments_bn' => $bn['segments'],
                'encoding_en' => $en['encoding'], 'encoding_bn' => $bn['encoding'],
            ]);
            $row->save();
            TemplateVersions::append($row, null);
        }

        // The batch-1 birthday copy, as the broken rename and the fix above leave it.
        $replace = app(ReplaceUnchangedDefaultTemplate::class);
        $replace->handle(
            'customer.birthday',
            NotificationChannel::Sms,
            'Happy birthday, {name}! Warm wishes from everyone at Smart Junior. {store_url}',
            'শুভ জন্মদিন, {name}! Smart Junior-এর সবার পক্ষ থেকে শুভেচ্ছা। {store_url}',
        );
        $replace->handle(
            'customer.birthday',
            NotificationChannel::WhatsApp,
            'Happy birthday, {name}! Everyone at Smart Junior wishes you a wonderful year ahead.',
            'শুভ জন্মদিন, {name}! Smart Junior-এর সবার পক্ষ থেকে আপনার জন্য রইল নতুন বছরের শুভেচ্ছা।',
        );
    }

    public function down(): void
    {
        // Templates are data an admin may have edited; the previous copy is kept as a version.
    }
};
