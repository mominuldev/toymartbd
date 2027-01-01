<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Content;

use App\Domain\Content\Blocks\Actions\CancelLayoutSchedule;
use App\Domain\Content\Blocks\Actions\ScheduleLayoutPublish;
use App\Domain\Content\Blocks\Exceptions\NothingToPublish;
use App\Domain\Content\Blocks\Models\CmsLayoutSchedule;
use App\Domain\Content\Blocks\Models\CmsLayoutVersion;
use App\Domain\Content\Blocks\Services\LayoutReview;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use App\Domain\Content\Models\CmsPage;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Content\CompareCmsLayoutRequest;
use App\Http\Requests\Admin\Content\ScheduleCmsLayoutRequest;
use App\Http\Resources\Admin\Content\CmsLayoutCheckResource;
use App\Http\Resources\Admin\Content\CmsLayoutComparisonResource;
use App\Http\Resources\Admin\Content\CmsLayoutScheduleResource;
use App\Http\Resources\Admin\Content\CmsScheduleCancelledResource;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Before and around a publish, for the homepage and every static page
 * (docs/api/cms-blocks-publishing.md): the checks, a comparison of two states, and a publish set
 * for later. Publishing now is on CmsHomeController / CmsPageLayoutController. Reads need
 * content.view, writes content.manage.
 */
final class CmsLayoutPublishingController extends ApiController
{
    /** `GET /content/home/check` — what stops a publish, what to look at, and what would change. */
    public function checkHome(LayoutReview $review): CmsLayoutCheckResource
    {
        return $this->check(LayoutKey::home(), $review);
    }

    /** `GET /content/pages/{page}/layout/check` — what stops a publish, what to look at, and what would change. */
    public function checkPage(CmsPage $page, LayoutReview $review): CmsLayoutCheckResource
    {
        return $this->check(LayoutKey::page($page->id), $review);
    }

    /** `GET /content/home/compare` — `from` and `to` are `live`, `draft` or a version id. */
    public function compareHome(CompareCmsLayoutRequest $request, LayoutReview $review): CmsLayoutComparisonResource
    {
        return $this->compare(LayoutKey::home(), $request, $review);
    }

    /** `GET /content/pages/{page}/layout/compare` — `from` and `to` are `live`, `draft` or a version id. */
    public function comparePage(CmsPage $page, CompareCmsLayoutRequest $request, LayoutReview $review): CmsLayoutComparisonResource
    {
        return $this->compare(LayoutKey::page($page->id), $request, $review);
    }

    /** `POST /content/home/schedule` — freeze the draft now and publish it at `publish_at`; replaces a waiting one. */
    #[OpenApiResponse(409, 'The draft has no unpublished changes (`conflict`), or changed since `lock_version` (`draft-conflict`)')]
    public function scheduleHome(ScheduleCmsLayoutRequest $request, ScheduleLayoutPublish $schedule): JsonResponse
    {
        return $this->schedule(LayoutKey::home(), $request, $schedule);
    }

    /** `POST /content/pages/{page}/layout/schedule` — freeze the draft now and publish it at `publish_at`; replaces a waiting one. */
    #[OpenApiResponse(409, 'The draft has no unpublished changes (`conflict`), or changed since `lock_version` (`draft-conflict`)')]
    public function schedulePage(CmsPage $page, ScheduleCmsLayoutRequest $request, ScheduleLayoutPublish $schedule): JsonResponse
    {
        return $this->schedule(LayoutKey::page($page->id), $request, $schedule);
    }

    /** `DELETE /content/home/schedule` — `cancelled` is false when nothing was waiting. */
    public function cancelHome(CancelLayoutSchedule $cancel): CmsScheduleCancelledResource
    {
        return $this->cancel(LayoutKey::home(), $cancel);
    }

    /** `DELETE /content/pages/{page}/layout/schedule` — `cancelled` is false when nothing was waiting. */
    public function cancelPage(CmsPage $page, CancelLayoutSchedule $cancel): CmsScheduleCancelledResource
    {
        return $this->cancel(LayoutKey::page($page->id), $cancel);
    }

    private function check(LayoutKey $key, LayoutReview $review): CmsLayoutCheckResource
    {
        $this->authorize('viewAny', CmsLayoutVersion::class);

        return new CmsLayoutCheckResource($review->check($key));
    }

    private function compare(LayoutKey $key, CompareCmsLayoutRequest $request, LayoutReview $review): CmsLayoutComparisonResource
    {
        return new CmsLayoutComparisonResource($review->compare($key, $request->from(), $request->to())
            ?? throw new NotFoundHttpException('No such version in this layout.'));
    }

    private function schedule(LayoutKey $key, ScheduleCmsLayoutRequest $request, ScheduleLayoutPublish $schedule): JsonResponse
    {
        $userId = $request->user()?->getAuthIdentifier();
        try {
            $created = $schedule->handle($key, $request->publishAt(), is_int($userId) ? $userId : null, $request->note(), $request->lockVersion());
        } catch (NothingToPublish $e) {
            throw new ConflictHttpException($e->getMessage(), $e);
        }

        return (new CmsLayoutScheduleResource($created->load('creator')))->response()->setStatusCode(201);
    }

    private function cancel(LayoutKey $key, CancelLayoutSchedule $cancel): CmsScheduleCancelledResource
    {
        $this->authorize('cancel', CmsLayoutSchedule::class);

        return new CmsScheduleCancelledResource(['cancelled' => $cancel->handle($key)]);
    }
}
