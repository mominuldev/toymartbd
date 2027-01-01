<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Content;

use App\Domain\Content\Blocks\Models\CmsLayoutVersion;
use App\Http\Requests\ApiFormRequest;

/**
 * `POST /content/home/versions/{version}/revert` — `publish` (default true) puts the old
 * version live again as a new version; false only restores it into the draft. Either way the draft
 * is replaced: `lock_version` is the draft the editor looked at (omitted: whatever it is now).
 */
final class RevertCmsLayoutRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CmsLayoutVersion::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'publish' => ['sometimes', 'boolean'],
            'lock_version' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }

    public function publish(): bool
    {
        return $this->boolean('publish', true);
    }

    public function lockVersion(): ?int
    {
        return $this->filled('lock_version') ? $this->integer('lock_version') : null;
    }
}
