<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront\LiveChat;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * The widget's public configuration in one language (docs/api/live-chat.md). `online` = inside
 * office hours (Dhaka time); outside, `back_at` says when the team is next in and
 * `offline_message` has it filled in. `quick_questions` are codes the widget labels through its
 * own i18n; `talk_to_person` is always present. No allowed-domain list, no setting the widget does
 * not need.
 *
 * @property array<string, mixed> $resource
 */
#[SchemaName('LiveChatConfig')]
final class LiveChatConfigResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            /** @var bool */
            'enabled' => $r['enabled'],
            /** @var 'bn'|'en' */
            'locale' => $r['locale'],
            /** @var string */
            'team_name' => $r['team_name'],
            /** @var string */
            'greeting' => $r['greeting'],
            /** @var list<'order_status'|'delivery_charge'|'stock'|'talk_to_person'> */
            'quick_questions' => $r['quick_questions'],
            /** @var 'off'|'optional' */
            'ask_identity' => $r['ask_identity'],
            /** @var bool */
            'online' => $r['online'],
            /** @var string|null When the team is next in (ISO 8601), while offline. */
            'back_at' => $r['back_at'],
            /** @var string|null The offline message with `{back_at}` filled in; null while online. */
            'offline_message' => $r['offline_message'],
            /** @var bool */
            'hide_on_checkout' => $r['hide_on_checkout'],
        ];
    }
}
