<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Actions;

use App\Domain\Loyalty\DTOs\LoyaltyProgram;
use App\Domain\Loyalty\Services\LoyaltySettings;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use App\Models\Enums\SettingGroup;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Saves the loyalty program (Figma B · 50; settings.update). Applies to points earned from the
 * next delivery on — rows already in the ledger keep the rules they were earned under. Every
 * save is audited with the changed fields before and after (B · 50 "written to the Activity log").
 */
final readonly class UpdateLoyaltySettings
{
    public function __construct(private LoyaltySettings $settings) {}

    public function handle(LoyaltyProgram $program, ?int $userId): void
    {
        DB::transaction(function () use ($program, $userId): void {
            $this->settings->refresh();
            $before = $this->settings->program()->toArray();
            $after = $program->toArray();

            Setting::put(LoyaltySettings::KEY, $after, SettingGroup::Loyalty, false, $userId);

            $changedBefore = [];
            $changedAfter = [];
            foreach ($after as $field => $value) {
                if (($before[$field] ?? null) !== $value) {
                    $changedBefore[$field] = $before[$field] ?? null;
                    $changedAfter[$field] = $value;
                }
            }

            AuditSensitive::query()->create([
                'user_id' => $userId,
                'action' => AuditAction::LoyaltySettingsChanged,
                'before' => $changedBefore,
                'after' => $changedAfter,
            ]);
        });
        $this->settings->refresh();
    }
}
