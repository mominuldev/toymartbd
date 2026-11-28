<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Settings;

use App\Domain\Inbox\Actions\UpdateLiveChatSettings;
use App\Domain\Inbox\Enums\ConversationStatus;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\LiveChatSession;
use App\Domain\Inbox\Services\LiveChatSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Inbox\UpdateLiveChatSettingsRequest;
use App\Http\Resources\Admin\Inbox\LiveChatSettingsResource;
use App\Models\Enums\Permission;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;

/** Integrations › Live chat (Figma B · 56, docs/api/live-chat.md). Read: settings.view. Write: settings.manage_integrations, audited. */
final class LiveChatSettingsController extends ApiController
{
    /** `GET /settings/live-chat` */
    #[OpenApiResponse(403, 'Missing settings.view (`forbidden`)')]
    public function show(Request $request, LiveChatSettings $settings): LiveChatSettingsResource
    {
        $this->authorize(Permission::SettingsView->value);

        return self::view($request, $settings);
    }

    /** `PUT /settings/live-chat` — the whole screen; one audit row naming what changed. */
    #[OpenApiResponse(403, 'Missing settings.manage_integrations (`forbidden`)')]
    public function update(UpdateLiveChatSettingsRequest $request, UpdateLiveChatSettings $update, LiveChatSettings $settings): LiveChatSettingsResource
    {
        $id = $request->user()?->getAuthIdentifier();
        $update->handle($request->values(), $request->boolean('ai_enabled'), is_int($id) ? $id : null);

        return self::view($request, $settings);
    }

    private static function view(Request $request, LiveChatSettings $settings): LiveChatSettingsResource
    {
        $open = Conversation::query()->where('channel', InboxChannel::LiveChat->value)->where('status', ConversationStatus::Open->value);

        return new LiveChatSettingsResource($settings->all() + [
            'ai_enabled' => $settings->aiEnabled(),
            'ai_active' => $settings->aiActive(),
            'online_now' => $settings->isOpen(),
            'stats' => [
                'open' => (clone $open)->count(),
                'waiting' => (clone $open)->where('needs_human', true)->count(),
                'visitors_online' => LiveChatSession::query()->whereNull('left_at')->where('last_seen_at', '>=', now()->subSeconds(LiveChatSession::ONLINE_SECONDS))->count(),
            ],
            'can' => ['update' => (bool) $request->user()?->can(Permission::SettingsManageIntegrations->value)],
        ]);
    }
}
