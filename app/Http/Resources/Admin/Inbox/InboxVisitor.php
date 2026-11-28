<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Domain\Customer\Support\CustomerPhoneMask;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Models\Conversation;
use App\Models\Enums\Permission;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The VISITOR panel of a live-chat thread (Figma B · 57), as one viewer may see it; null on every
 * other channel. Presence comes from the visitor's widget: online (seen in the last minute and not
 * gone), typing, left, the current page, pages this visit, where they came from, returning or new.
 *
 * The phone the visitor typed is masked unless the viewer holds customers.view_pii (rule 20), and
 * the customer it matches is ALWAYS `verified: false` — nothing proves the visitor owns that
 * number. The matched customer's id is shown only with customers.view.
 */
final class InboxVisitor
{
    /**
     * @return array{online: bool, typing: bool, last_seen_at: string|null, left_at: string|null, returning: bool, visits: int, device: string|null, locale: string, current_page: string|null, source: string|null, started_on: array{path: string|null, source: string|null}, pages: list<array{path: string, at: string}>, left_message_at: string|null, name: string|null, phone_masked: string|null, phone: string|null, customer: array{id: int, verified: false}|null}|null
     */
    public static function for(Conversation $conversation, Request $request): ?array
    {
        if ($conversation->channel !== InboxChannel::LiveChat) {
            return null;
        }
        $s = $conversation->liveChatSession;
        if ($s === null) {
            return null;
        }
        $user = $request->user();
        $can = static fn (Permission $p): bool => $user instanceof User && $user->checkPermissionTo($p->value);

        return [
            'online' => $s->isOnline(),
            'typing' => $s->isTyping(),
            'last_seen_at' => $s->last_seen_at?->toIso8601String(),
            'left_at' => $s->left_at?->toIso8601String(),
            'returning' => $s->visit_count > 1,
            'visits' => $s->visit_count,
            'device' => $s->device,
            'locale' => $s->locale === 'en' ? 'en' : 'bn',
            'current_page' => $s->current_path,
            'source' => $s->source,
            'started_on' => ['path' => $s->started_path, 'source' => $s->started_source],
            'pages' => $s->pages ?? [],
            'left_message_at' => $s->left_message_at?->toIso8601String(),
            'name' => $s->visitor_name,
            'phone_masked' => $s->visitor_phone === null ? null : CustomerPhoneMask::mask($s->visitor_phone),
            'phone' => $s->visitor_phone !== null && $can(Permission::CustomersViewPii) ? $s->visitor_phone : null,
            'customer' => $s->customer_id !== null && $can(Permission::CustomersView) ? ['id' => $s->customer_id, 'verified' => false] : null,
        ];
    }
}
