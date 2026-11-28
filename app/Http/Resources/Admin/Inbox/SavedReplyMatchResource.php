<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Domain\Inbox\DTOs\TriggerMatch;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * The answer of the "would a customer get a free answer?" tester (Figma B · 48 Auto + test).
 * `filler`: the message is only a greeting, "ok", "?" or an emoji — nothing answers it on its own.
 *
 * @property array{match: TriggerMatch|null, filler: bool} $resource
 */
#[SchemaName('InboxSavedReplyMatch')]
final class SavedReplyMatchResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $match = $this->resource['match'];

        return [
            /** @var bool */
            'matched' => $match !== null,
            /** @var bool */
            'filler' => $this->resource['filler'],
            /** @var array{id: int, name: string, shortcut: string}|null */
            'reply' => $match === null ? null : ['id' => $match->reply->id, 'name' => $match->reply->name, 'shortcut' => $match->reply->shortcut],
            /** @var 'exact'|'words'|null */
            'kind' => $match?->kind->value,
            /** @var string|null The line or rule that matched, as written. */
            'trigger' => $match?->trigger,
        ];
    }
}
