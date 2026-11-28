<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/** Why the AI stopped and a person must answer. Stored as the code; the admin translates it (rule 35). */
enum HandoverReason: string
{
    case AsksForPerson = 'asks_for_person';
    case Angry = 'angry';
    case RefundReturnPayment = 'refund_return_payment';
    case Unsure = 'unsure';
    case Repeated = 'repeated';
    case FigureGuard = 'figure_guard';
    case ProviderError = 'provider_error';
    case Attachment = 'attachment';
    case LoopGuard = 'loop_guard';
    case TakenOver = 'taken_over';
    case Other = 'other';

    /** Reasons the model may give in its answer. */
    public static function fromModel(?string $value): self
    {
        $reason = self::tryFrom((string) $value);

        return in_array($reason, [self::AsksForPerson, self::Angry, self::RefundReturnPayment, self::Unsure, self::Repeated], true) ? $reason : self::Other;
    }

    /** @return list<string> */
    public static function modelValues(): array
    {
        return [self::AsksForPerson->value, self::Angry->value, self::RefundReturnPayment->value, self::Unsure->value, self::Repeated->value, self::Other->value];
    }
}
