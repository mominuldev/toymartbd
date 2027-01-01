<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Services;

use App\Domain\Content\Blocks\Models\CmsLayoutDraft;
use App\Domain\Content\Blocks\Models\CmsLayoutVersion;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use App\Support\DhakaDate;

/**
 * What the editor sees before publishing: the checks, what would change on the live page and a
 * waiting schedule; and a comparison of any two states of one layout.
 *
 * @phpstan-import-type Problem from LayoutChecker
 * @phpstan-import-type Comparison from LayoutComparer
 */
final class LayoutReview
{
    public const string LIVE = 'live';

    public const string DRAFT = 'draft';

    public function __construct(
        private readonly LayoutDraft $draft,
        private readonly LayoutChecker $checker,
        private readonly LayoutComparer $comparer,
    ) {}

    /** @return array{lock_version: int, next_version: int, errors: list<Problem>, warnings: list<Problem>, changes: Comparison|null, schedule: array{id: int, publish_at: string, note: string|null, created_by: array{id: int, name: string}|null}|null} */
    public function check(LayoutKey $placement): array
    {
        // The version first: a save landing in between costs a conflict, never an unseen publish.
        $lockVersion = CmsLayoutDraft::current($placement)->lock_version;
        $blocks = $this->draft->snapshot($placement);
        $live = CmsLayoutVersion::latestFor($placement);
        $result = $this->checker->check($blocks, $live?->blocks);

        $failure = LayoutSchedules::lastFailure($placement);
        if ($failure !== null) {
            array_unshift($result['warnings'], ['uuid' => null, 'type' => null, 'label' => null, 'path' => null, 'message' => (string) __('cms_layout.check.schedule_failed', [
                'time' => DhakaDate::local($failure->publish_at)->format('Y-m-d H:i'),
                'reason' => $failure->failure_reason,
            ])]);
        }

        return [
            'lock_version' => $lockVersion,
            'next_version' => ($live->version ?? 0) + 1,
            'errors' => $result['errors'],
            'warnings' => $result['warnings'],
            'changes' => $live === null ? null : $this->comparer->compare($live->blocks, $blocks),
            'schedule' => LayoutSchedules::pending($placement),
        ];
    }

    /**
     * @param  string  $from  `live`, `draft` or a version id
     * @param  string  $to  likewise
     * @return Comparison|null null when a version is not one of this layout's
     */
    public function compare(LayoutKey $placement, string $from, string $to): ?array
    {
        $before = $this->blocks($placement, $from);
        $after = $this->blocks($placement, $to);

        return $before === null || $after === null ? null : $this->comparer->compare($before, $after);
    }

    /** @return list<array<string, mixed>>|null */
    private function blocks(LayoutKey $placement, string $side): ?array
    {
        return match ($side) {
            self::DRAFT => $this->draft->snapshot($placement),
            self::LIVE => CmsLayoutVersion::latestFor($placement)->blocks ?? [],
            default => CmsLayoutVersion::query()->ofPlacement($placement)->whereKey((int) $side)->first()?->blocks,
        };
    }
}
