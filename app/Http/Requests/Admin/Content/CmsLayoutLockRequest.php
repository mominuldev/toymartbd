<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Content;

use App\Domain\Content\Blocks\Models\CmsBlock;
use App\Http\Requests\ApiFormRequest;

/** `POST {layout}/lock` — `token` is a uuid the browser tab made for itself; `force` takes the lock over. */
final class CmsLayoutLockRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CmsBlock::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['token' => ['required', 'uuid'], 'force' => ['sometimes', 'boolean']];
    }

    public function token(): string
    {
        return $this->string('token')->lower()->toString();
    }

    public function force(): bool
    {
        return $this->boolean('force');
    }
}
