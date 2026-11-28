<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Inbox;

use App\Domain\Inbox\Actions\UpdateFollowUpSettings;
use App\Domain\Inbox\Enums\FollowUpStatus;
use App\Domain\Inbox\Models\InboxFollowUp;
use App\Domain\Inbox\Queries\FollowUpStats;
use App\Domain\Inbox\Services\FollowUpSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Inbox\UpdateInboxFollowUpSettingsRequest;
use App\Http\Resources\Admin\Inbox\InboxFollowUpResource;
use App\Http\Resources\Admin\Inbox\InboxFollowUpSettingsResource;
use App\Models\Enums\Permission;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Inbox › Follow-ups (docs/_design/10-inbox-free-replies.md, F8): automatic reminders inside Meta's
 * 24-hour window to customers who asked and went quiet, judged by rules (no AI). Read with inbox.view;
 * the settings are written with inbox.manage_saved_replies.
 */
final class InboxFollowUpController extends ApiController
{
    public const int PER_PAGE = 25;

    /** `GET /inbox/follow-ups/settings` */
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function settings(Request $request, FollowUpSettings $settings): InboxFollowUpSettingsResource
    {
        $this->authorize(Permission::InboxView->value);

        return self::view($request, $settings);
    }

    /** `PUT /inbox/follow-ups/settings` — the whole card. */
    #[OpenApiResponse(403, 'Missing inbox.manage_saved_replies (`forbidden`)')]
    public function update(UpdateInboxFollowUpSettingsRequest $request, UpdateFollowUpSettings $update, FollowUpSettings $settings): InboxFollowUpSettingsResource
    {
        $id = $request->user()?->getAuthIdentifier();
        $update->handle($request->values(), is_int($id) ? $id : null);

        return self::view($request, $settings);
    }

    /**
     * `GET /inbox/follow-ups/stats` — the KPI tiles: counts only, the last 14 days for sent, replied and
     * ordered after.
     *
     * @return array{watching: int, planned: int, sent: int, replied: int, ordered: int, days: int}
     */
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function stats(FollowUpStats $stats): array
    {
        $this->authorize(Permission::InboxView->value);

        return $stats->counts();
    }

    /**
     * `GET /inbox/follow-ups` — cursor-paginated. `filter[status]`: `watching` (soonest judged first),
     * `upcoming` (planned, soonest first), `sent` (sent or replied, newest first), `skipped` (newest
     * first). Without it, every plan but the cancelled ones, newest first.
     */
    #[QueryParameter('filter[status]', 'watching, upcoming, sent or skipped.', type: "'watching'|'upcoming'|'sent'|'skipped'")]
    #[QueryParameter('cursor', 'Opaque cursor from `meta.next_cursor`.', type: 'string')]
    #[OpenApiResponse(400, 'Unlisted filter (`bad-request`)')]
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize(Permission::InboxView->value);
        $ordered = false;

        $query = QueryBuilder::for(InboxFollowUp::query()->with('conversation'), $request)
            ->allowedFilters(AllowedFilter::callback('status', static function (Builder $query, mixed $value) use (&$ordered): void {
                $ordered = true;
                match ($value) {
                    'watching' => $query->where('status', FollowUpStatus::Watching->value)->orderBy('inbound_at')->orderBy('id'),
                    'upcoming' => $query->where('status', FollowUpStatus::Planned->value)->orderBy('next_due_at')->orderBy('id'),
                    'sent' => $query->whereIn('status', [FollowUpStatus::Sent->value, FollowUpStatus::Replied->value])->orderByDesc('id'),
                    'skipped' => $query->where('status', FollowUpStatus::Skipped->value)->orderByDesc('id'),
                    default => throw new BadRequestHttpException('filter[status] must be one of: watching, upcoming, sent, skipped.'),
                };
            }));
        // Building the query runs the filter callback.
        $builder = $query->getEloquentBuilder();
        if (! $ordered) {
            $builder->where('status', '!=', FollowUpStatus::Cancelled->value)->orderByDesc('id');
        }

        return InboxFollowUpResource::collection($builder->cursorPaginate(self::PER_PAGE)->withQueryString());
    }

    private static function view(Request $request, FollowUpSettings $settings): InboxFollowUpSettingsResource
    {
        return new InboxFollowUpSettingsResource($settings->all() + [
            'can_update' => (bool) $request->user()?->can(Permission::InboxManageSavedReplies->value),
        ]);
    }
}
