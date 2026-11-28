<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Ai;

use App\Domain\Inbox\Models\KnowledgeEntry;
use App\Http\Requests\ApiFormRequest;

/** `POST /settings/inbox-auto-reply/knowledge` and `PUT …/knowledge/{entry}` — settings.manage_integrations. */
final class SaveKnowledgeEntryRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $entry = $this->route('entry');

        return $entry instanceof KnowledgeEntry
            ? ($this->user()?->can('update', $entry) ?? false)
            : ($this->user()?->can('create', KnowledgeEntry::class) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** A question or topic, e.g. "Do you gift-wrap?" */
            'title' => ['required', 'string', 'max:160'],
            /** Other words customers use for it, comma separated (Bangla, Banglish or English). */
            'keywords' => ['present', 'nullable', 'string', 'max:300'],
            /** The answer, in the shop's own words. The AI may quote figures written here. */
            'body' => ['required', 'string', 'max:'.KnowledgeEntry::MAX_BODY],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /** @return array{title: string, keywords: string|null, body: string, is_active: bool} */
    public function values(): array
    {
        $keywords = trim((string) $this->input('keywords', ''));

        return [
            'title' => trim($this->string('title')->toString()),
            'keywords' => $keywords === '' ? null : $keywords,
            'body' => trim($this->string('body')->toString()),
            'is_active' => $this->boolean('is_active'),
        ];
    }
}
