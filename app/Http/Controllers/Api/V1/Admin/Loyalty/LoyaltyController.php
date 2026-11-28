<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Loyalty;

use App\Domain\Loyalty\Actions\UpdateLoyaltySettings;
use App\Domain\Loyalty\Enums\LoyaltyEntryType;
use App\Domain\Loyalty\Models\LoyaltyAccount;
use App\Domain\Loyalty\Models\LoyaltyTransaction;
use App\Domain\Loyalty\Queries\LoyaltyMembers;
use App\Domain\Loyalty\Queries\LoyaltyOverview;
use App\Domain\Loyalty\Services\LoyaltySettings;
use App\Domain\Loyalty\Services\PointsCalculator;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Loyalty\UpdateLoyaltySettingsRequest;
use App\Http\Requests\Admin\Reports\ReportQuery;
use App\Http\Resources\Admin\Loyalty\LoyaltyEntryResource;
use App\Http\Resources\Admin\Loyalty\LoyaltyMemberResource;
use App\Http\Resources\Admin\Loyalty\LoyaltyOverviewResource;
use App\Http\Resources\Admin\Loyalty\LoyaltySettingsResource;
use App\Models\User;
use App\Support\Money;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Loyalty (Figma B · 49 overview, B · 50 program settings, the Members and Points ledger tabs).
 * Owner decision 2026-11-28: earn only — points are earned on delivery and shown, never spent at
 * checkout yet. Read with loyalty.view; the settings are saved with settings.update.
 */
final class LoyaltyController extends ApiController
{
    public const int MEMBERS_PER_PAGE = 25;

    public const int LEDGER_PER_PAGE = 20;

    /** Sample goods value the settings page shows the earn rule on ("৳1,950 earns 19 points"). */
    public const string EXAMPLE_BASIS = '1950.00';

    /** `GET /loyalty/overview` — every figure on B · 49, computed by the server. */
    #[OpenApiResponse(403, 'Missing loyalty.view (`forbidden`)')]
    public function overview(LoyaltySettings $settings): LoyaltyOverviewResource
    {
        $this->authorize('viewAny', LoyaltyAccount::class);
        $program = $settings->program();

        return new LoyaltyOverviewResource([
            'enabled' => $program->enabled,
            'saved' => $settings->saved(),
            'figures' => LoyaltyOverview::compute($program),
            'top_members' => LoyaltyMembers::top($program, 5),
            'recent' => array_values(LoyaltyTransaction::query()->with(['customer', 'order', 'creator'])->orderByDesc('id')->limit(5)->get()->all()),
        ]);
    }

    /**
     * `GET /loyalty/members` — page-numbered, 25 a page. Phones are masked (rule 20). Anything
     * not listed is a 400 (rule 16).
     */
    #[QueryParameter('filter[search]', 'Name, or 4+ phone digits.', type: 'string')]
    #[QueryParameter('filter[tier]', 'A tier code, e.g. `gold`.', type: 'string')]
    #[QueryParameter('sort', 'Sort field; prefix `-` for descending.', type: "'spend'|'-spend'|'points'|'-points'|'last_order'|'-last_order'", default: '-spend')]
    #[QueryParameter('page', 'Page number, from 1.', type: 'int', default: 1)]
    #[OpenApiResponse(400, 'Unlisted parameter, filter or sort (`bad-request`)')]
    #[OpenApiResponse(403, 'Missing loyalty.view (`forbidden`)')]
    public function members(Request $request, LoyaltySettings $settings): AnonymousResourceCollection
    {
        $this->authorize('viewAny', LoyaltyAccount::class);
        $program = $settings->program();

        $query = ReportQuery::from($request, ['search', 'tier'], ['sort', 'page']);
        $tiers = array_map(static fn ($t): string => $t->code, $program->tiers);
        $filters = ['search' => $query->search(), 'tier' => $query->filterIn('tier', $tiers)];
        $sort = $query->sort(LoyaltyMembers::SORTS, '-spend');

        return LoyaltyMemberResource::collection(
            LoyaltyMembers::paginate($program, $filters, $sort, self::MEMBERS_PER_PAGE, self::page($request))->withQueryString(),
        );
    }

    /** `GET /loyalty/ledger` — every member's ledger rows, newest first, cursor-paginated (20). */
    #[QueryParameter('filter[type]', 'earned|bonus|adjusted|reversed', type: 'string')]
    #[QueryParameter('cursor', 'From the previous page\'s `meta.next_cursor`.', type: 'string')]
    #[OpenApiResponse(400, 'Unlisted parameter or filter (`bad-request`)')]
    #[OpenApiResponse(403, 'Missing loyalty.view (`forbidden`)')]
    public function ledger(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', LoyaltyTransaction::class);
        $query = ReportQuery::from($request, ['type'], ['cursor']);
        $type = $query->filterIn('type', LoyaltyEntryType::values());

        $rows = LoyaltyTransaction::query()
            ->with(['customer', 'order', 'creator'])
            ->when($type !== null, static fn ($q) => $q->where('type', $type))
            ->orderByDesc('id')
            ->cursorPaginate(self::LEDGER_PER_PAGE)
            ->withQueryString();

        return LoyaltyEntryResource::collection($rows);
    }

    /** `GET /loyalty/settings` — the program (placeholder defaults until saved). */
    #[OpenApiResponse(403, 'Missing loyalty.view (`forbidden`)')]
    public function settings(LoyaltySettings $settings): LoyaltySettingsResource
    {
        $this->authorize('viewAny', LoyaltyAccount::class);

        return self::settingsView($settings);
    }

    /** `PUT /loyalty/settings` — save the whole program (settings.update; audited). */
    #[OpenApiResponse(403, 'Missing settings.update (`forbidden`)')]
    public function updateSettings(UpdateLoyaltySettingsRequest $request, UpdateLoyaltySettings $update, LoyaltySettings $settings): LoyaltySettingsResource
    {
        $userId = $request->user()?->getAuthIdentifier();
        $update->handle($request->program(), is_int($userId) ? $userId : null);
        $settings->refresh();

        return self::settingsView($settings);
    }

    private static function settingsView(LoyaltySettings $settings): LoyaltySettingsResource
    {
        $program = $settings->program();
        $row = $settings->row();
        $by = $row?->updated_by === null ? null : User::query()->find($row->updated_by);

        return new LoyaltySettingsResource([
            'program' => $program,
            'saved' => $row !== null,
            'updated_at' => $row?->updated_at?->toIso8601String(),
            'updated_by' => $by === null ? null : ['id' => $by->id, 'name' => $by->name],
            'example' => [
                'basis' => self::EXAMPLE_BASIS,
                'points' => PointsCalculator::points(Money::of(self::EXAMPLE_BASIS), $program, $program->tiers[0]),
            ],
        ]);
    }

    private static function page(Request $request): int
    {
        $page = $request->query('page', '1');
        if (! is_string($page) || ! ctype_digit($page) || (int) $page < 1) {
            throw new BadRequestHttpException('`page` must be a positive integer.');
        }

        return (int) $page;
    }
}
