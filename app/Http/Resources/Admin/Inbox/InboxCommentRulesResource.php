<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * Inbox › Comments › Comment rules (F6). `can_update`: the viewer holds inbox.manage_saved_replies.
 *
 * @property array<string, mixed> $resource
 */
#[SchemaName('InboxCommentRules')]
final class InboxCommentRulesResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            /** @var bool */
            'thank_praise' => $r['thank_praise'],
            /** @var bool */
            'hide_phone' => $r['hide_phone'],
            /** @var list<string> */
            'blocked_words' => $r['blocked_words'],
            /** @var 'hide'|'delete' */
            'blocked_action' => $r['blocked_action'],
            /** @var 'hide'|'flag' */
            'complaints' => $r['complaints'],
            /** @var bool */
            'like_comments' => $r['like_comments'],
            /** @var bool */
            'can_update' => $r['can_update'],
        ];
    }
}
