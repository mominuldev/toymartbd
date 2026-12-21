<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Reporting\Exports\Sheet;
use App\Domain\Reporting\Exports\Spreadsheet;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Audit\AuditFilters;
use App\Http\Resources\Admin\AuditEntry;
use App\Http\Resources\Admin\AuditEntryResource;
use App\Http\Resources\Admin\AuditSubjects;
use App\Models\AuditSensitive;
use App\Models\User;
use App\Support\DhakaDate;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Admin → Settings → Staff & roles → Activity log (Figma B · 39 `241:51276`): the immutable
 * `audit_sensitive` trail — price and cost changes, refunds, roles, credentials, riders and
 * report resends — newest first. Reading needs audit.view; the CSV / XLSX export also needs
 * reports.export, like every other export. Read-only: there is no way to edit or delete a row.
 */
final class AuditLogController extends ApiController
{
    public const int PER_PAGE = 50;

    /** Rows per label-resolving batch in the export. */
    private const int EXPORT_CHUNK = 500;

    /** `GET /audit` — cursor-paginated `{ data, links, meta }`, newest first; needs audit.view. */
    #[QueryParameter('filter[user_id]', 'Changes made by one staff member.', type: 'integer')]
    #[QueryParameter('filter[area]', 'One area of the admin.', type: "'catalog'|'refunds'|'staff'|'integrations'|'fulfilment'|'reports'")]
    #[QueryParameter('filter[action]', 'One audited action (App\Models\Enums\AuditAction).', type: 'string')]
    #[QueryParameter('filter[from]', 'First Dhaka calendar date, inclusive (YYYY-MM-DD).', type: 'string', format: 'date')]
    #[QueryParameter('filter[to]', 'Last Dhaka calendar date, inclusive (YYYY-MM-DD).', type: 'string', format: 'date')]
    #[QueryParameter('cursor', 'Opaque cursor from `meta.next_cursor`.', type: 'string')]
    #[OpenApiResponse(400, 'Unlisted filter, a sort, or an invalid filter value (`bad-request`)')]
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', AuditSensitive::class);

        $page = $this->query(AuditFilters::from($request))
            ->cursorPaginate(self::PER_PAGE)
            ->withQueryString();

        $subjects = AuditSubjects::resolve($page->items());

        return AuditEntryResource::collection($page->through($subjects->entry(...)));
    }

    /** `GET /audit/export` — the same rows and filters as CSV or XLSX (masked IP, short device), streamed. */
    #[QueryParameter('filter[user_id]', 'As on GET /audit.', type: 'integer')]
    #[QueryParameter('filter[area]', 'As on GET /audit.', type: 'string')]
    #[QueryParameter('filter[action]', 'As on GET /audit.', type: 'string')]
    #[QueryParameter('filter[from]', 'As on GET /audit.', type: 'string', format: 'date')]
    #[QueryParameter('filter[to]', 'As on GET /audit.', type: 'string', format: 'date')]
    #[QueryParameter('format', 'csv (default, unchanged) or xlsx (one worksheet, ids as numeric cells).', type: "'csv'|'xlsx'", default: 'csv')]
    #[QueryParameter('locale', 'Language of the worksheet name. Default: the request locale.', type: "'en'|'bn'")]
    #[OpenApiResponse(400, 'Unlisted filter, a sort, an invalid filter value, or an unknown format or locale (`bad-request`)')]
    #[OpenApiResponse(403, 'Missing audit.view or reports.export (`forbidden`)')]
    public function export(Request $request): BinaryFileResponse|StreamedResponse
    {
        $this->authorize('export', AuditSensitive::class);

        $format = $request->query('format', Spreadsheet::CSV);
        if (! is_string($format) || ! in_array($format, Spreadsheet::formats(), true)) {
            throw new BadRequestHttpException('format must be one of: '.implode(', ', Spreadsheet::formats()).'.');
        }
        $locale = $request->query('locale', App::getLocale() === 'bn' ? 'bn' : 'en');
        if (! is_string($locale) || ! in_array($locale, ['en', 'bn'], true)) {
            throw new BadRequestHttpException('locale must be one of: en, bn.');
        }

        $filters = AuditFilters::from($request);
        $query = $this->query($filters);

        $viewer = $request->user() instanceof User ? $request->user() : null;
        $rows = (static function () use ($query, $viewer): iterable {
            foreach ($query->lazyByIdDesc(self::EXPORT_CHUNK)->chunk(self::EXPORT_CHUNK) as $chunk) {
                $subjects = AuditSubjects::resolve($chunk);
                foreach ($chunk as $audit) {
                    yield self::exportRow($subjects->entry($audit), $viewer);
                }
            }
        })();

        $header = ['id', 'time_dhaka', 'person', 'action', 'kind', 'area', 'subject_type', 'subject', 'changes', 'ip', 'device'];

        // CSV stays byte-for-byte what it was (CsvReport); XLSX is one worksheet, streamed,
        // through the same formula guard. Everything but the id stays a text cell.
        return Spreadsheet::downloadSheet(
            'activity-log-'.($filters->from ?? 'start').'-to-'.($filters->to ?? DhakaDate::today()),
            $format,
            new Sheet((string) __('analytics.sheet.activity_log', [], $locale), $header, $rows, array_values(array_diff($header, ['id']))),
        );
    }

    /** @return Builder<AuditSensitive> */
    private function query(AuditFilters $filters): Builder
    {
        $query = AuditSensitive::query()->with('user:id,name');
        $filters->apply($query);

        return $query->orderByDesc('id');
    }

    /** @return list<string|int|null> */
    private static function exportRow(AuditEntry $entry, ?User $viewer): array
    {
        $audit = $entry->audit;
        $changes = array_map(
            static fn (array $c): string => $c['field'].': '.($c['hidden'] ? 'hidden' : ($c['before'] === null ? '' : $c['before'].' → ').($c['after'] ?? '—')),
            $entry->changes($viewer),
        );

        return [
            $audit->id,
            DhakaDate::local($audit->created_at)->format('Y-m-d H:i'),
            $audit->user->name ?? 'System',
            $audit->action->value,
            $entry->kind(),
            $entry->area(),
            $entry->subject['type'] ?? null,
            $entry->subject === null ? null : ($entry->subject['label'] ?? '#'.$entry->subject['id']),
            implode('; ', $changes),
            $entry->maskedIp(),
            $entry->device(),
        ];
    }
}
