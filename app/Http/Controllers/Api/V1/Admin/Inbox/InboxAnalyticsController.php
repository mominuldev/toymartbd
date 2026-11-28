<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Inbox;

use App\Domain\Ai\Inbox\Analytics\InboxAnalytics;
use App\Domain\Reporting\Queries\Sales\SalesAnalytics;
use App\Domain\Reporting\Support\DateRange;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Reports\ReportQuery;
use App\Http\Resources\Admin\Inbox\InboxAnalyticsResource;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Inbox analytics (F10, docs/_design/10-inbox-free-replies.md): who answered the customers who
 * wrote — free saved replies, the AI or the team — how fast, the AI spend and what the free
 * answers saved. Read-only; reports.view (the analytics policy), because it shows AI spend.
 * Definitions: {@see InboxAnalytics}.
 */
final class InboxAnalyticsController extends ApiController
{
    /** `GET /inbox/analytics` */
    #[QueryParameter('range', 'Preset: today, 7d, 30d, this_month, last_month or custom (needs filter[from] and filter[to]). Default 7d, or custom when dates are given.', type: 'string', default: '7d')]
    #[QueryParameter('filter[from]', 'Custom range: first Dhaka date (inclusive), YYYY-MM-DD.', type: 'string', format: 'date')]
    #[QueryParameter('filter[to]', 'Custom range: last Dhaka date (inclusive), YYYY-MM-DD.', type: 'string', format: 'date')]
    #[OpenApiResponse(400, 'Unlisted parameter or filter, an unknown preset, a malformed or future date, or a range over 400 days (`bad-request`)')]
    #[OpenApiResponse(403, 'Missing reports.view (`forbidden`)')]
    public function index(Request $request, InboxAnalytics $analytics): InboxAnalyticsResource
    {
        $this->authorize('view', SalesAnalytics::class);

        $query = ReportQuery::from($request, ['from', 'to'], ['range']);
        $from = $query->date('from');
        $to = $query->date('to');
        $preset = $query->choice('range', DateRange::presets(), $from !== null || $to !== null ? DateRange::CUSTOM : DateRange::DEFAULT_PRESET);

        try {
            $range = DateRange::fromPreset($preset, $from, $to);
        } catch (InvalidArgumentException $e) {
            throw new BadRequestHttpException($e->getMessage());
        }
        if ($range->period()->days() > ReportQuery::MAX_BUCKETS) {
            throw new BadRequestHttpException('The range is longer than '.ReportQuery::MAX_BUCKETS.' days.');
        }

        return new InboxAnalyticsResource($analytics->report($range));
    }
}
