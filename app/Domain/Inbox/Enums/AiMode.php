<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/** A conversation's AI switch (chat header): `auto` follows the auto-reply settings, `off` never auto-answers. */
enum AiMode: string
{
    case Auto = 'auto';
    case Off = 'off';
}
