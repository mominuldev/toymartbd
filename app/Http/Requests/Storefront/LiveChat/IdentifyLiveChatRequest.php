<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront\LiveChat;

use App\Domain\Inbox\Services\LiveChatSettings;
use App\Support\PhoneNumber;
use Closure;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * `PUT /storefront/live-chat/identity` — the visitor's optional name and mobile (owner decision
 * 2026-11-28). At least one. The phone is a Bangladeshi mobile 013–019 only (rule 30: 010/011/012
 * and 06x refused) and is stored E.164; an invalid one is never echoed. 409 when Integrations ›
 * Live chat says not to ask (`ask_identity: off`).
 */
final class IdentifyLiveChatRequest extends LiveChatRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        if (app(LiveChatSettings::class)->all()['ask_identity'] === 'off') {
            throw new ConflictHttpException('This shop does not ask visitors who they are.');
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'required_without:phone', 'string', 'max:80'],
            /** A Bangladeshi mobile, 013–019 (rule 30), e.g. "01712345678" or "+8801712345678". */
            'phone' => ['nullable', 'required_without:name', 'string', 'max:32', self::phoneRule()],
        ];
    }

    public static function phoneRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== null && (! is_string($value) || ! PhoneNumber::isValid($value))) {
                $fail((string) __('checkout.phone.invalid'));
            }
        };
    }

    public function visitorName(): ?string
    {
        $name = trim($this->string('name')->toString());

        return $name === '' ? null : $name;
    }

    public function phoneE164(): ?string
    {
        $phone = trim($this->string('phone')->toString());

        return $phone === '' ? null : PhoneNumber::parse($phone)->e164();
    }
}
