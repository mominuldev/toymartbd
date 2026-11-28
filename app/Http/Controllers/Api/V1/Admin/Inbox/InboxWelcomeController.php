<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Inbox;

use App\Domain\Inbox\Actions\UpdateWelcomeSettings;
use App\Domain\Inbox\Services\WelcomeSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Inbox\UpdateInboxWelcomeRequest;
use App\Http\Resources\Admin\Inbox\InboxWelcomeSettingsResource;
use App\Models\Enums\Permission;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;

/**
 * Inbox › Saved replies › Welcome message (docs/_design/10-inbox-free-replies.md, F3): the shared saved
 * reply that greets a new or returning customer on WhatsApp and Messenger by itself, free. Read with
 * inbox.view; written with inbox.manage_saved_replies.
 */
final class InboxWelcomeController extends ApiController
{
    /** `GET /inbox/welcome` */
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function show(Request $request, WelcomeSettings $settings): InboxWelcomeSettingsResource
    {
        $this->authorize(Permission::InboxView->value);

        return self::view($request, $settings);
    }

    /** `PUT /inbox/welcome` — the whole screen. */
    #[OpenApiResponse(403, 'Missing inbox.manage_saved_replies (`forbidden`)')]
    public function update(UpdateInboxWelcomeRequest $request, UpdateWelcomeSettings $update, WelcomeSettings $settings): InboxWelcomeSettingsResource
    {
        $id = $request->user()?->getAuthIdentifier();
        $update->handle($request->values(), is_int($id) ? $id : null);

        return self::view($request, $settings);
    }

    private static function view(Request $request, WelcomeSettings $settings): InboxWelcomeSettingsResource
    {
        return new InboxWelcomeSettingsResource($settings->all() + [
            'can_update' => (bool) $request->user()?->can(Permission::InboxManageSavedReplies->value),
        ]);
    }
}
