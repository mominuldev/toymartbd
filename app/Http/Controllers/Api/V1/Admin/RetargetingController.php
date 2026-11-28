<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Customer\Models\District;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Notification\Actions\DeleteRetargetingCampaign;
use App\Domain\Notification\Actions\PauseRetargetingCampaign;
use App\Domain\Notification\Actions\SaveRetargetingCampaign;
use App\Domain\Notification\Actions\ScheduleRetargetingCampaign;
use App\Domain\Notification\Actions\SendRetargetingTest;
use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Enums\RetargetingAudience;
use App\Domain\Notification\Enums\RetargetingStatus;
use App\Domain\Notification\Models\NotificationTemplate;
use App\Domain\Notification\Models\RetargetingCampaign;
use App\Domain\Notification\Queries\RetargetingReach;
use App\Domain\Notification\Queries\RetargetingStats;
use App\Domain\Notification\Retargeting\RetargetingMessage;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Retargeting\RetargetingReachRequest;
use App\Http\Requests\Admin\Retargeting\RetargetingTestRequest;
use App\Http\Requests\Admin\Retargeting\StoreRetargetingCampaignRequest;
use App\Http\Resources\Admin\RetargetingCampaignResource;
use App\Models\User;
use App\Support\DhakaDate;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Retargeting campaigns (Figma B · 52 overview, B · 53 builder; docs/api/retargeting.md).
 * Reading needs marketing.view; building, editing and test sends marketing.manage; the steps
 * that let messages reach customers (schedule, pause) marketing.send_campaigns. Every figure is
 * the server's (rule 1). Nothing sends from here: the scheduler run queues messages for
 * SCHEDULED campaigns, through the normal notification path, after commit.
 */
final class RetargetingController extends ApiController
{
    public const int PER_PAGE = 50;

    /**
     * `GET /retargeting/overview?from=&to=` — KPIs, the six audience cards, channels and
     * guardrails for a Dhaka-date range (default the last 30 days, at most 366).
     *
     * @return array<string, mixed>
     */
    #[QueryParameter('from', 'First Dhaka date (Y-m-d).', type: 'string')]
    #[QueryParameter('to', 'Last Dhaka date (Y-m-d).', type: 'string')]
    #[OpenApiResponse(400, 'Bad date range (`bad-request`)')]
    public function overview(Request $request, RetargetingStats $stats): array
    {
        $this->authorize('viewAny', RetargetingCampaign::class);
        [$from, $to] = self::range($request);

        return $stats->overview($from, $to, CarbonImmutable::now());
    }

    /**
     * `GET /retargeting/options` — what the builder may pick (B · 53): the staff-made MARKETING
     * templates per channel with their Meta approval state, active shared coupons (named by code,
     * never priced here), districts, and each audience's delay unit and range.
     *
     * @return array{templates: list<array{key: string, channel: string, name_en: string|null, name_bn: string|null, is_active: bool, whatsapp_status: string|null, segments_en: int|null, segments_bn: int|null}>, coupons: list<array{id: int, code: string}>, districts: list<array{id: int, name: string, name_bn: string|null}>, audiences: list<array{audience: string, available: bool, allows_once: bool, delay: array{unit: string, min: int, max: int, default: int}}>, frequency_cap_floor: int, window: array{from: string, to: string}}
     */
    public function options(): array
    {
        $this->authorize('viewAny', RetargetingCampaign::class);

        $templates = [];
        foreach ([NotificationChannel::Sms, NotificationChannel::WhatsApp] as $channel) {
            foreach (RetargetingMessage::marketingTemplates($channel)->orderBy('key')->get() as $t) {
                $templates[] = [
                    'key' => $t->key,
                    'channel' => $t->channel->value,
                    'name_en' => $t->name_en,
                    'name_bn' => $t->name_bn,
                    'is_active' => $t->is_active,
                    'whatsapp_status' => $t->whatsAppStatus()?->value,
                    'segments_en' => $t->segments_en,
                    'segments_bn' => $t->segments_bn,
                ];
            }
        }
        $window = config('retargeting.window');

        return [
            'templates' => $templates,
            'coupons' => Coupon::query()->where('is_active', true)->whereNull('customer_id')
                ->where(static fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->orderBy('code')->limit(200)->get(['id', 'code'])
                ->map(static fn (Coupon $c): array => ['id' => $c->id, 'code' => $c->code])->values()->all(),
            'districts' => District::query()->orderBy('name')->get(['id', 'name', 'name_bn'])
                ->map(static fn (District $d): array => ['id' => $d->id, 'name' => $d->name, 'name_bn' => $d->name_bn])->values()->all(),
            'audiences' => array_map(static fn (RetargetingAudience $a): array => [
                'audience' => $a->value,
                'available' => $a->available(),
                'allows_once' => $a->allowsOnce(),
                'delay' => $a->delay(),
            ], RetargetingAudience::cases()),
            'frequency_cap_floor' => max(1, (int) config('retargeting.frequency_cap_days', 7)),
            'window' => [
                'from' => is_array($window) && is_string($window['from'] ?? null) ? $window['from'] : '10:00',
                'to' => is_array($window) && is_string($window['to'] ?? null) ? $window['to'] : '20:00',
            ],
        ];
    }

    /**
     * `GET /retargeting/campaigns` — newest first, with figures. Filter: `filter[status]`.
     */
    #[QueryParameter('filter[status]', 'Campaign status.', type: "'draft'|'scheduled'|'live'|'paused'|'completed'")]
    #[QueryParameter('cursor', 'Opaque cursor from `meta.next_cursor`.', type: 'string')]
    #[OpenApiResponse(400, 'Unlisted filter (`bad-request`)')]
    public function index(Request $request, RetargetingStats $stats, RetargetingMessage $message): AnonymousResourceCollection
    {
        $this->authorize('viewAny', RetargetingCampaign::class);

        $page = QueryBuilder::for(RetargetingCampaign::class, $request)
            ->allowedFilters(AllowedFilter::callback('status', static function (Builder $query, mixed $value): void {
                $status = is_string($value) ? RetargetingStatus::tryFrom($value) : null;
                if ($status === null) {
                    throw new BadRequestHttpException('filter[status] must be one of: '.implode(', ', RetargetingStatus::values()).'.');
                }
                $query->where('status', $status->value);
            }))
            ->orderByDesc('id')
            ->cursorPaginate(self::PER_PAGE)
            ->withQueryString();

        self::decorate(collect($page->items()), $stats, $message);

        return RetargetingCampaignResource::collection($page);
    }

    public function show(RetargetingCampaign $campaign, RetargetingStats $stats, RetargetingMessage $message): RetargetingCampaignResource
    {
        $this->authorize('view', $campaign);
        self::decorate(collect([$campaign]), $stats, $message);

        return new RetargetingCampaignResource($campaign);
    }

    /** `POST /retargeting/campaigns` — save the builder as a DRAFT. Sends nothing. */
    #[OpenApiResponse(422, 'Validation failed (`validation-failed`)')]
    public function store(StoreRetargetingCampaignRequest $request, SaveRetargetingCampaign $save, RetargetingStats $stats, RetargetingMessage $message): JsonResponse
    {
        $campaign = $save->handle($request->toData(), null, self::userId($request));
        self::decorate(collect([$campaign]), $stats, $message);

        return (new RetargetingCampaignResource($campaign))->response()->setStatusCode(201);
    }

    /** `PUT /retargeting/campaigns/{id}` — edit a draft or paused campaign. */
    #[OpenApiResponse(422, 'Validation failed, or the campaign is scheduled or live (`validation-failed`)')]
    public function update(StoreRetargetingCampaignRequest $request, RetargetingCampaign $campaign, SaveRetargetingCampaign $save, RetargetingStats $stats, RetargetingMessage $message): RetargetingCampaignResource
    {
        $campaign = $save->handle($request->toData(), $campaign, self::userId($request));
        self::decorate(collect([$campaign]), $stats, $message);

        return new RetargetingCampaignResource($campaign);
    }

    /** `DELETE /retargeting/campaigns/{id}` — a draft that never sent. */
    #[OpenApiResponse(422, 'Not a draft (`validation-failed`)')]
    public function destroy(RetargetingCampaign $campaign, DeleteRetargetingCampaign $delete): Response
    {
        $this->authorize('delete', $campaign);
        $delete->handle($campaign);

        return response()->noContent();
    }

    /**
     * `POST /retargeting/campaigns/{id}/schedule` — the explicit step that lets a campaign send
     * (marketing.send_campaigns). Also resumes a paused one.
     */
    #[OpenApiResponse(422, 'Not schedulable: channel, template, date or nobody reachable (`validation-failed`)')]
    public function schedule(Request $request, RetargetingCampaign $campaign, ScheduleRetargetingCampaign $schedule, RetargetingStats $stats, RetargetingMessage $message): RetargetingCampaignResource
    {
        $this->authorize('schedule', $campaign);
        $campaign = $schedule->handle($campaign, (int) self::userId($request));
        self::decorate(collect([$campaign]), $stats, $message);

        return new RetargetingCampaignResource($campaign);
    }

    /** `POST /retargeting/campaigns/{id}/pause` — stop queuing (marketing.send_campaigns). */
    #[OpenApiResponse(422, 'Not scheduled or live (`validation-failed`)')]
    public function pause(Request $request, RetargetingCampaign $campaign, PauseRetargetingCampaign $pause, RetargetingStats $stats, RetargetingMessage $message): RetargetingCampaignResource
    {
        $this->authorize('pause', $campaign);
        $campaign = $pause->handle($campaign, (int) self::userId($request));
        self::decorate(collect([$campaign]), $stats, $message);

        return new RetargetingCampaignResource($campaign);
    }

    /**
     * `POST /retargeting/reach` — who the builder's campaign reaches right now (consent-filtered),
     * its estimated cost, first send and the message preview in Bangla and English. Reads only.
     *
     * @return array{in_audience: int, reachable: int, no_consent: int, opted_out: int, recently_messaged: int, unreachable: int, with_email: int, frequency_cap_days: int, estimated_cost: string|null, rate_confirmed: bool, first_send_at: string|null, blocker: string|null, link: string, preview: array{bn: string|null, en: string|null, sample_name: array{bn: string, en: string}}, counted_at: string}
     */
    #[OpenApiResponse(422, 'Validation failed (`validation-failed`)')]
    public function reach(RetargetingReachRequest $request, RetargetingReach $reach): array
    {
        return $reach->count(RetargetingCampaign::draft($request->toData()), CarbonImmutable::now());
    }

    /**
     * `POST /retargeting/test` — the builder's message with sample values to ONE staff number.
     *
     * @return array{accepted: bool, channel: string, recipient: string, error: string|null}
     */
    #[OpenApiResponse(422, 'Validation failed, or the channel cannot send (`validation-failed`)')]
    public function test(RetargetingTestRequest $request, SendRetargetingTest $send): array
    {
        return $send->handle(RetargetingCampaign::draft($request->toData()), $request->phone(), (string) $request->validated('locale'));
    }

    /** @param  Collection<int, RetargetingCampaign>  $campaigns */
    private static function decorate(Collection $campaigns, RetargetingStats $stats, RetargetingMessage $message): void
    {
        if ($campaigns->isEmpty()) {
            return;
        }
        $figures = $stats->forCampaigns($campaigns->pluck('id')->map(static fn ($id): int => (int) $id)->all());
        $names = NotificationTemplate::query()->whereIn('key', $campaigns->pluck('template_key')->filter()->unique()->all())
            ->get(['key', 'name_en'])->pluck('name_en', 'key');
        $pausers = User::query()->whereIn('id', $campaigns->pluck('paused_by')->filter()->unique()->all())->pluck('name', 'id');

        foreach ($campaigns as $campaign) {
            $campaign->setAttribute('stats', $figures[$campaign->id] ?? null);
            $campaign->setAttribute('template_name', $campaign->template_key === null ? null : $names->get($campaign->template_key));
            $campaign->setAttribute('paused_by_name', $campaign->paused_by === null ? null : $pausers->get($campaign->paused_by));
            $campaign->setAttribute('blocker', $message->blocker($campaign));
        }
    }

    private static function userId(Request $request): ?int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_int($id) ? $id : (is_numeric($id) ? (int) $id : null);
    }

    /** @return array{string, string} */
    private static function range(Request $request): array
    {
        $today = DhakaDate::todayDate();
        $from = $request->query('from', $today->subDays(29)->toDateString());
        $to = $request->query('to', $today->toDateString());
        foreach ([$from, $to] as $date) {
            if (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || DateTimeImmutable::createFromFormat('!Y-m-d', $date) === false) {
                throw new BadRequestHttpException('from and to must be Y-m-d dates.');
            }
        }
        if ($from > $to || (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days > 366) {
            throw new BadRequestHttpException('from must not be after to, and the range is at most 366 days.');
        }

        return [$from, $to];
    }
}
