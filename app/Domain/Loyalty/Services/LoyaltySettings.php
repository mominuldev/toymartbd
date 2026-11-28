<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Services;

use App\Domain\Loyalty\DTOs\LoyaltyProgram;
use App\Models\Enums\SettingGroup;
use App\Models\Setting;

/**
 * The loyalty program as the owner saved it (`settings` key `loyalty.program`, group
 * `loyalty`), or {@see LoyaltyProgram::placeholder()} until anyone has. Read per instance;
 * call {@see refresh()} after a save.
 */
final class LoyaltySettings
{
    public const string KEY = 'loyalty.program';

    private ?LoyaltyProgram $program = null;

    private ?Setting $row = null;

    private bool $loaded = false;

    public function program(): LoyaltyProgram
    {
        if ($this->program === null) {
            $value = $this->row()?->value;
            /** @var array<string, mixed>|null $value */
            $this->program = is_array($value) ? LoyaltyProgram::fromArray($value) : LoyaltyProgram::placeholder();
        }

        return $this->program;
    }

    /** False while the placeholder defaults apply (nobody has saved the page). */
    public function saved(): bool
    {
        return $this->row() !== null;
    }

    /** The saved row, for "Last saved by … at …". */
    public function row(): ?Setting
    {
        if (! $this->loaded) {
            $this->row = Setting::query()->where('group', SettingGroup::Loyalty->value)->find(self::KEY);
            $this->loaded = true;
        }

        return $this->row;
    }

    public function refresh(): void
    {
        $this->program = null;
        $this->row = null;
        $this->loaded = false;
    }
}
