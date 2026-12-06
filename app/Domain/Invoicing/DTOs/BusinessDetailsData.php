<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\DTOs;

/**
 * One save of Store settings › Business. `values` is keyed by CompanyDetails::BUSINESS_FIELDS
 * (null removes the saved value); `whatsapp` is E.164 or null; `messenger` is the Facebook Page
 * username or numeric id behind `https://m.me/{value}`, or null; `social` is keyed by
 * CompanyDetails::SOCIAL_KEYS' fields — a trimmed https profile URL, or null to remove it.
 */
final readonly class BusinessDetailsData
{
    /**
     * @param  array<string, string|null>  $values
     * @param  array<string, string|null>  $social
     */
    public function __construct(public array $values, public ?string $whatsapp, public ?string $messenger = null, public array $social = []) {}
}
