<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Content;

use App\Domain\Content\Blocks\Models\CmsLayoutVersion;
use App\Http\Requests\ApiFormRequest;

/** `GET /content/home/compare` — each side is `live`, `draft` or a version's id. */
final class CompareCmsLayoutRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', CmsLayoutVersion::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'string', 'regex:/^(?:live|draft|[1-9]\d{0,17})$/'],
            'to' => ['required', 'string', 'regex:/^(?:live|draft|[1-9]\d{0,17})$/'],
        ];
    }

    public function from(): string
    {
        return $this->string('from')->toString();
    }

    public function to(): string
    {
        return $this->string('to')->toString();
    }
}
