<?php

declare(strict_types=1);

namespace App\Domain\Notification\DTOs;

/**
 * One Page-owned template as Meta reported it: its id and Meta `status` (APPROVED, REJECTED…),
 * or why it could not be read or created. `missing` = Meta has no template by that name and
 * language. `configuration` = our side is not set up (no Page or token) — nothing was asked.
 */
final readonly class MessengerTemplateResult
{
    public function __construct(
        public ?string $status,
        public ?string $id = null,
        public ?string $error = null,
        public bool $missing = false,
        public bool $configuration = false,
    ) {}

    public static function found(string $status, ?string $id): self
    {
        return new self(strtoupper($status), $id);
    }

    public static function missing(): self
    {
        return new self(null, missing: true);
    }

    public static function failed(string $error, bool $configuration = false): self
    {
        return new self(null, error: $error, configuration: $configuration);
    }
}
