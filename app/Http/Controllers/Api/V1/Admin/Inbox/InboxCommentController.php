<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Inbox;

use App\Domain\Inbox\Actions\LinkPostProduct;
use App\Domain\Inbox\Actions\MarkCommentDone;
use App\Domain\Inbox\Actions\ModerateComment;
use App\Domain\Inbox\Actions\ReplyToComment;
use App\Domain\Inbox\Actions\UpdateCommentRules;
use App\Domain\Inbox\Enums\CommentOperation;
use App\Domain\Inbox\Enums\CommentPlatform;
use App\Domain\Inbox\Models\InboxComment;
use App\Domain\Inbox\Models\InboxPost;
use App\Domain\Inbox\Queries\CommentList;
use App\Domain\Inbox\Services\CommentRulesSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Inbox\ReplyToCommentRequest;
use App\Http\Requests\Admin\Inbox\SetCommentPostProductRequest;
use App\Http\Requests\Admin\Inbox\UpdateCommentRulesRequest;
use App\Http\Resources\Admin\Inbox\InboxCommentPostResource;
use App\Http\Resources\Admin\Inbox\InboxCommentResource;
use App\Http\Resources\Admin\Inbox\InboxCommentRulesResource;
use App\Models\Enums\Permission;
use App\Models\User;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Inbox › Comments (docs/_design/10-inbox-free-replies.md, F6): every comment under the Facebook Page's
 * posts, what the free rules answered or hid, and what needs a person. Read with inbox.view; acting on a
 * comment and "Fix product" need inbox.reply; the comment rules are written with
 * inbox.manage_saved_replies. Every Graph call is queued after commit (rule 4).
 */
final class InboxCommentController extends ApiController
{
    public const int PER_PAGE = 25;

    /**
     * `GET /inbox/comments` — cursor-paginated, newest first. `filter[tab]`: `to_check` (default),
     * `needs_you`, `complaints`, `removed`, `all`. `filter[platform]`: `facebook` or `instagram` (absent =
     * both); `meta.counts` has every tab's count for that platform. Any other parameter is a 400 (rule 16).
     */
    #[QueryParameter('filter[tab]', 'to_check, needs_you, complaints, removed or all.', type: "'to_check'|'needs_you'|'complaints'|'removed'|'all'")]
    #[QueryParameter('filter[platform]', 'facebook or instagram; absent = both.', type: "'facebook'|'instagram'")]
    #[QueryParameter('cursor', 'Opaque cursor from `meta.next_cursor`.', type: 'string')]
    #[OpenApiResponse(400, 'Unlisted parameter or tab (`bad-request`)')]
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function index(Request $request, CommentList $list): AnonymousResourceCollection
    {
        $this->authorize('viewAny', InboxComment::class);
        foreach (array_keys($request->query()) as $key) {
            if (! in_array($key, ['filter', 'cursor'], true)) {
                throw new BadRequestHttpException("Unknown parameter `{$key}`.");
            }
        }
        $filter = $request->query('filter');
        if ($filter !== null && (! is_array($filter) || array_diff(array_keys($filter), ['tab', 'platform']) !== [])) {
            throw new BadRequestHttpException('Only filter[tab] and filter[platform] are allowed.');
        }
        $tab = is_array($filter) ? ($filter['tab'] ?? 'to_check') : 'to_check';
        if (! is_string($tab) || ! in_array($tab, CommentList::TABS, true)) {
            throw new BadRequestHttpException('filter[tab] must be one of: '.implode(', ', CommentList::TABS).'.');
        }
        $platform = is_array($filter) ? ($filter['platform'] ?? null) : null;
        if ($platform !== null && (! is_string($platform) || ! in_array($platform, CommentPlatform::values(), true))) {
            throw new BadRequestHttpException('filter[platform] must be one of: '.implode(', ', CommentPlatform::values()).'.');
        }
        /** @var User $user */
        $user = $request->user();

        return InboxCommentResource::collection($list->query($tab, $platform)->cursorPaginate(self::PER_PAGE)->withQueryString())
            ->additional(['meta' => [
                'counts' => $list->counts($platform),
                'can_act' => $user->can(Permission::InboxReply->value),
                'can_manage_rules' => $user->can('manageRules', InboxComment::class),
            ]]);
    }

    /** `POST /inbox/comments/{comment}/done` — a teammate looked at it. */
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function done(Request $request, InboxComment $comment, MarkCommentDone $done): InboxCommentResource
    {
        $this->authorize('act', $comment);

        return self::show($done->handle($comment, self::uid($request)));
    }

    /** `POST /inbox/comments/{comment}/reply` — "Reply publicly"; queued, answered once Facebook confirms. 422 on a removed comment. */
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function reply(ReplyToCommentRequest $request, InboxComment $comment, ReplyToComment $reply): InboxCommentResource
    {
        return self::show($reply->handle($comment, $request->text(), self::uid($request)));
    }

    /** `POST /inbox/comments/{comment}/hide` — queued; hidden once Facebook confirms. */
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function hide(Request $request, InboxComment $comment, ModerateComment $moderate): InboxCommentResource
    {
        $this->authorize('act', $comment);

        return self::show($moderate->handle($comment, CommentOperation::Hide, self::uid($request)));
    }

    /** `POST /inbox/comments/{comment}/unhide` */
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function unhide(Request $request, InboxComment $comment, ModerateComment $moderate): InboxCommentResource
    {
        $this->authorize('act', $comment);

        return self::show($moderate->handle($comment, CommentOperation::Unhide, self::uid($request)));
    }

    /** `DELETE /inbox/comments/{comment}` — removes it from Facebook (queued). Our row stays, as `deleted`. */
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function destroy(Request $request, InboxComment $comment, ModerateComment $moderate): InboxCommentResource
    {
        $this->authorize('act', $comment);

        return self::show($moderate->handle($comment, CommentOperation::Delete, self::uid($request)));
    }

    /** `PUT /inbox/comment-posts/{post}/product` — "Fix product". */
    #[OpenApiResponse(403, 'Missing inbox.reply (`forbidden`)')]
    public function product(SetCommentPostProductRequest $request, InboxPost $post, LinkPostProduct $link): InboxCommentPostResource
    {
        return new InboxCommentPostResource($link->byStaff($post, $request->productId(), self::uid($request)));
    }

    /** `GET /inbox/comments/settings` — the comment rules. */
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    public function settings(Request $request, CommentRulesSettings $settings): InboxCommentRulesResource
    {
        $this->authorize('viewAny', InboxComment::class);

        return self::rules($request, $settings);
    }

    /** `PUT /inbox/comments/settings` — the whole card. */
    #[OpenApiResponse(403, 'Missing inbox.manage_saved_replies (`forbidden`)')]
    public function updateSettings(UpdateCommentRulesRequest $request, UpdateCommentRules $update, CommentRulesSettings $settings): InboxCommentRulesResource
    {
        $update->handle($request->values(), self::uid($request));

        return self::rules($request, $settings);
    }

    private static function show(InboxComment $comment): InboxCommentResource
    {
        return new InboxCommentResource($comment->fresh(['post.product', 'savedReply:id,shortcut', 'replier:id,name', 'checker:id,name']) ?? $comment);
    }

    private static function rules(Request $request, CommentRulesSettings $settings): InboxCommentRulesResource
    {
        return new InboxCommentRulesResource($settings->all() + [
            'can_update' => (bool) $request->user()?->can('manageRules', InboxComment::class),
        ]);
    }

    private static function uid(Request $request): ?int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_int($id) ? $id : null;
    }
}
