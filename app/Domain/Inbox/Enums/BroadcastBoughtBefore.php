<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/**
 * The "Bought before" audience switch (F9): `yes` = the chat's linked customer has a delivered order;
 * `no` = it has none (a chat linked to no customer counts as no); `any` = either.
 */
enum BroadcastBoughtBefore: string
{
    case Any = 'any';
    case Yes = 'yes';
    case No = 'no';
}
