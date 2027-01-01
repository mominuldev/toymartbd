<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Content;

use App\Domain\Content\Blocks\Actions\AcquireLayoutLock;
use App\Domain\Content\Blocks\Actions\ReleaseLayoutLock;
use App\Domain\Content\Blocks\Actions\SaveLayoutDraft;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use App\Domain\Content\Models\CmsPage;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Content\CmsLayoutLockRequest;
use App\Http\Requests\Admin\Content\ReleaseCmsLayoutLockRequest;
use App\Http\Requests\Admin\Content\SaveCmsLayoutDraftRequest;
use App\Http\Resources\Admin\Content\CmsHomeDraftResource;
use App\Http\Resources\Admin\Content\CmsLayoutLockResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Response;

/**
 * The section builder's whole-draft save and its editing lock, for the homepage and every static
 * page — docs/api/cms-blocks-draft.md. All of it needs content.manage.
 */
final class CmsLayoutDraftController extends ApiController
{
    /** `PUT /content/home/draft` — save the whole ordered draft; unfinished sections are accepted. */
    #[OpenApiResponse(409, 'The draft was changed since `lock_version` (`draft-conflict`); `draft` is the current one')]
    public function saveHome(SaveCmsLayoutDraftRequest $request, SaveLayoutDraft $save): CmsHomeDraftResource
    {
        return $this->save($request, $save);
    }

    /** `PUT /content/pages/{page}/layout/draft` — save the whole ordered draft; unfinished sections are accepted. */
    #[OpenApiResponse(409, 'The draft was changed since `lock_version` (`draft-conflict`); `draft` is the current one')]
    public function savePage(CmsPage $page, SaveCmsLayoutDraftRequest $request, SaveLayoutDraft $save): CmsHomeDraftResource
    {
        return $this->save($request, $save);
    }

    /** `POST /content/home/lock` — take, renew (every 30 s; it lapses after 90 s) or take over the editing lock. */
    public function lockHome(CmsLayoutLockRequest $request, AcquireLayoutLock $acquire): CmsLayoutLockResource
    {
        return $this->lock(LayoutKey::home(), $request, $acquire);
    }

    /** `POST /content/pages/{page}/layout/lock` — take, renew (every 30 s; it lapses after 90 s) or take over the editing lock. */
    public function lockPage(CmsPage $page, CmsLayoutLockRequest $request, AcquireLayoutLock $acquire): CmsLayoutLockResource
    {
        return $this->lock(LayoutKey::page($page->id), $request, $acquire);
    }

    /** `DELETE /content/home/lock` — release this tab's lock; another tab's is left alone. */
    public function unlockHome(ReleaseCmsLayoutLockRequest $request, ReleaseLayoutLock $release): Response
    {
        return $this->unlock(LayoutKey::home(), $request, $release);
    }

    /** `DELETE /content/pages/{page}/layout/lock` — release this tab's lock; another tab's is left alone. */
    public function unlockPage(CmsPage $page, ReleaseCmsLayoutLockRequest $request, ReleaseLayoutLock $release): Response
    {
        return $this->unlock(LayoutKey::page($page->id), $request, $release);
    }

    private function save(SaveCmsLayoutDraftRequest $request, SaveLayoutDraft $save): CmsHomeDraftResource
    {
        $save->handle($request->layout(), $request->lockVersion(), $request->blocks(), self::user($request)->id);

        return CmsHomeDraftResource::forPlacement($request->layout());
    }

    private function lock(LayoutKey $layout, CmsLayoutLockRequest $request, AcquireLayoutLock $acquire): CmsLayoutLockResource
    {
        return new CmsLayoutLockResource($acquire->handle($layout, self::user($request), $request->token(), $request->force()));
    }

    private function unlock(LayoutKey $layout, ReleaseCmsLayoutLockRequest $request, ReleaseLayoutLock $release): Response
    {
        $release->handle($layout, self::user($request), $request->token());

        return response()->noContent();
    }

    private static function user(\Illuminate\Http\Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
