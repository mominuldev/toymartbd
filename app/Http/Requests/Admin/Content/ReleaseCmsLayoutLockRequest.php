<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Content;

use App\Domain\Content\Blocks\Models\CmsBlock;
use App\Http\Requests\ApiFormRequest;

/** `DELETE {layout}/lock` — `token` is the one the lock was taken with. */
final class ReleaseCmsLayoutLockRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CmsBlock::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['token' => ['required', 'uuid']];
    }

    public function token(): string
    {
        return $this->string('token')->lower()->toString();
    }
}
