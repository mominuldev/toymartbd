<?php

declare(strict_types=1);

namespace App\Domain\Notification\DTOs;

/** What Meta answered to one Messenger utility send. The cost is applied by the job from config. */
final readonly class MessengerSendResult
{
    public function __construct(
        public bool $accepted,
        public ?string $providerMessageId,
        public ?string $error = null,
    ) {}

    public static function accepted(string $providerMessageId): self
    {
        return new self(true, $providerMessageId);
    }

    public static function rejected(string $error): self
    {
        return new self(false, null, $error);
    }
}
