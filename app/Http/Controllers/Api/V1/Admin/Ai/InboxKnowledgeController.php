<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Ai;

use App\Domain\Inbox\Actions\DeleteKnowledgeEntry;
use App\Domain\Inbox\Actions\SaveKnowledgeEntry;
use App\Domain\Inbox\Models\KnowledgeEntry;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Ai\SaveKnowledgeEntryRequest;
use App\Http\Resources\Admin\Ai\KnowledgeEntryResource;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Integrations › AI › Auto-reply › Knowledge base: the owner's own articles the AI answers from.
 * Read with settings.view; written with settings.manage_integrations (KnowledgeEntryPolicy).
 */
final class InboxKnowledgeController extends ApiController
{
    /** `GET /settings/inbox-auto-reply/knowledge` — every article, newest change first (at most 200). */
    #[OpenApiResponse(403, 'Missing settings.view (`forbidden`)')]
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', KnowledgeEntry::class);

        return KnowledgeEntryResource::collection(KnowledgeEntry::query()->orderByDesc('updated_at')->orderByDesc('id')->get());
    }

    /** `POST /settings/inbox-auto-reply/knowledge` */
    #[OpenApiResponse(403, 'Missing settings.manage_integrations (`forbidden`)')]
    public function store(SaveKnowledgeEntryRequest $request, SaveKnowledgeEntry $save): KnowledgeEntryResource
    {
        return new KnowledgeEntryResource($save->handle(null, $request->values(), self::uid($request)));
    }

    /** `PUT /settings/inbox-auto-reply/knowledge/{entry}` */
    #[OpenApiResponse(403, 'Missing settings.manage_integrations (`forbidden`)')]
    public function update(SaveKnowledgeEntryRequest $request, KnowledgeEntry $entry, SaveKnowledgeEntry $save): KnowledgeEntryResource
    {
        return new KnowledgeEntryResource($save->handle($entry, $request->values(), self::uid($request)));
    }

    /** `DELETE /settings/inbox-auto-reply/knowledge/{entry}` */
    #[OpenApiResponse(403, 'Missing settings.manage_integrations (`forbidden`)')]
    public function destroy(Request $request, KnowledgeEntry $entry, DeleteKnowledgeEntry $delete): Response
    {
        $this->authorize('delete', $entry);
        $delete->handle($entry);

        return response()->noContent();
    }

    private static function uid(Request $request): ?int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_int($id) ? $id : null;
    }
}
