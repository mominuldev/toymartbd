<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\DTOs;

/** Who holds a draft's editing lock (`name`), and whether it is the tab that asked (`mine`). */
final readonly class LayoutLock
{
    public function __construct(
        public string $name,
        public bool $mine,
        public int $lockVersion,
    ) {}
}
