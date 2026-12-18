<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Settings;

use App\Domain\Notification\Actions\SendTestSms;
use App\Domain\Notification\Actions\SyncMessengerTemplates;
use App\Domain\Notification\Actions\UpdateMessagingSettings;
use App\Domain\Notification\Exceptions\MessengerTemplateSyncFailed;
use App\Domain\Notification\Models\MessengerTemplate;
use App\Domain\Notification\Queries\MessengerTemplateOverview;
use App\Domain\Notification\Queries\SmsAccountBalance;
use App\Domain\Notification\Services\MessagingSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Settings\SendTestSmsRequest;
use App\Http\Requests\Admin\Settings\SyncMessengerTemplatesRequest;
use App\Http\Requests\Admin\Settings\UpdateMessagingSettingsRequest;
use App\Http\Resources\Admin\MessagingSettingsResource;
use App\Http\Resources\Admin\MessengerTemplateRowResource;
use App\Http\Resources\Admin\MessengerTemplateSyncResource;
use App\Http\Resources\Admin\SmsBalanceResource;
use App\Http\Resources\Admin\SmsTestResultResource;
use App\Models\Enums\Permission;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Admin → Integrations → Messaging (owner request 2026-11-13): SMS provider credentials
 * entered in the admin, stored encrypted in `settings`, env as the fallback. Every
 * endpoint needs settings.manage_integrations (super_admin and manager — owner decision 2026-11-13) — even
 * reading, because the screen is about credentials. Secrets are never returned.
 */
final class MessagingSettingsController extends ApiController
{
    /** `GET /settings/messaging` — effective values; secrets only as set/source/last-4 hint. */
    public function show(MessagingSettings $settings): MessagingSettingsResource
    {
        $this->authorize(Permission::SettingsManageIntegrations->value);

        return new MessagingSettingsResource($settings->adminView());
    }

    /** `PUT /settings/messaging` — blank secret = keep; `clear_*` = remove. Audited (`credential_changed`). */
    public function update(UpdateMessagingSettingsRequest $request, UpdateMessagingSettings $update, MessagingSettings $settings): MessagingSettingsResource
    {
        $userId = $request->user()?->getAuthIdentifier();
        $update->handle($request->toData(), is_int($userId) ? $userId : null);

        return new MessagingSettingsResource($settings->adminView());
    }

    /**
     * `POST /settings/messaging/test` — sends ONE real SMS through the configured driver and
     * reports what the provider said. Rate-limited; no transaction around the provider call.
     */
    #[OpenApiResponse(429, 'Too many test sends (`too-many-requests`)')]
    public function test(SendTestSmsRequest $request, SendTestSms $send): SmsTestResultResource
    {
        $result = $send->handle($request->phone(), $request->locale());

        return new SmsTestResultResource(['driver' => $send->driver(), 'result' => $result]);
    }

    /**
     * `GET /settings/messaging/balance` — the SMS provider's account balance, read live.
     * Rate-limited; nothing stored. A driver without a balance API answers `unsupported`.
     */
    #[OpenApiResponse(429, 'Too many balance checks (`too-many-requests`)')]
    public function balance(SmsAccountBalance $balance): SmsBalanceResource
    {
        $this->authorize(Permission::SettingsManageIntegrations->value);

        return new SmsBalanceResource(['driver' => $balance->driver(), 'balance' => $balance->get()]);
    }

    /**
     * `GET /settings/messaging/messenger-templates` — every order update × language as a Messenger
     * utility template on the Page, made from the current WhatsApp copy, with Meta's status.
     */
    public function messengerTemplates(MessengerTemplateOverview $overview): AnonymousResourceCollection
    {
        $this->authorize('viewAny', MessengerTemplate::class);

        return MessengerTemplateRowResource::collection($overview->rows());
    }

    /**
     * `POST /settings/messaging/messenger-templates/sync` — "Sync to Messenger": creates each
     * missing template on the Page (`category: UTILITY`) and re-reads the rest. 409 when the Page
     * is not connected or Meta refused its token (reconnect, with `pages_utility_messaging`);
     * 503 when Meta cannot be reached. Rate-limited.
     */
    #[OpenApiResponse(409, 'Page not connected, or its token refused by Meta (`conflict`)')]
    #[OpenApiResponse(503, 'Meta unreachable (`service-unavailable`)')]
    #[OpenApiResponse(429, 'Too many syncs (`too-many-requests`)')]
    public function syncMessengerTemplates(SyncMessengerTemplatesRequest $request, SyncMessengerTemplates $sync): MessengerTemplateSyncResource
    {
        try {
            return new MessengerTemplateSyncResource($sync->handle());
        } catch (MessengerTemplateSyncFailed $e) {
            throw $e->configuration ? new ConflictHttpException($e->getMessage(), $e) : new ServiceUnavailableHttpException(null, $e->getMessage(), $e);
        } catch (RuntimeException $e) {
            throw new ServiceUnavailableHttpException(null, (string) __('notifications.messenger_sync_failed', ['code' => 'unreachable']), $e);
        }
    }
}
