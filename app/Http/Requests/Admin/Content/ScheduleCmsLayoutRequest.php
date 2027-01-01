<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Content;

use App\Domain\Content\Blocks\Models\CmsLayoutSchedule;
use App\Http\Requests\ApiFormRequest;
use App\Support\DhakaDate;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Validation\Validator;

/**
 * `POST /content/home/schedule` — publish the draft as it is now at `publish_at`. ISO 8601;
 * without an offset (a datetime-local input) the time is Asia/Dhaka wall-clock time. It must be
 * in the future, and within a year.
 */
final class ScheduleCmsLayoutRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CmsLayoutSchedule::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'publish_at' => ['required', 'string', 'date'],
            'note' => ['sometimes', 'nullable', 'string', 'max:191'],
            'lock_version' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('publish_at')) {
                return;
            }
            $now = CarbonImmutable::now('UTC');
            if (! $this->publishAt()->greaterThan($now)) {
                $validator->errors()->add('publish_at', (string) __('cms_layout.publish_at_future'));
            } elseif ($this->publishAt()->greaterThan($now->addYear())) {
                $validator->errors()->add('publish_at', (string) __('cms_layout.publish_at_too_far'));
            }
        }];
    }

    public function publishAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('publish_at')->toString(), DhakaDate::zone())->utc();
    }

    public function note(): ?string
    {
        $note = $this->input('note');

        return is_string($note) && trim($note) !== '' ? trim($note) : null;
    }

    public function lockVersion(): ?int
    {
        return $this->filled('lock_version') ? $this->integer('lock_version') : null;
    }
}
