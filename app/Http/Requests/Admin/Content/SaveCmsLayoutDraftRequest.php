<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Content;

use App\Domain\Content\Blocks\Actions\SaveLayoutDraft;
use App\Domain\Content\Blocks\DTOs\BlockSettings;
use App\Domain\Content\Blocks\DTOs\DraftBlock;
use App\Domain\Content\Blocks\Enums\BlockType;
use App\Domain\Content\Blocks\Models\CmsBlock;
use App\Domain\Content\Blocks\Schemas\BlockSchema;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use App\Domain\Content\Models\CmsPage;
use App\Http\Requests\ApiFormRequest;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * `PUT {layout}/draft` — the whole ordered draft. Content is checked with the lenient rules of its
 * type (BlockSchema::draftRules()), so an unfinished section saves. Content equal to what is
 * stored is not checked again: an old section must not stop every save of the page.
 */
final class SaveCmsLayoutDraftRequest extends ApiFormRequest
{
    use CmsBlockInput;

    private const int MAX_BLOCKS = 200;

    private const array FLAGS = ['is_enabled', 'show_en', 'show_bn', 'show_mobile', 'show_desktop'];

    /** @var array<string, CmsBlock>|null the stored sections by uuid */
    private ?array $stored = null;

    public function authorize(): bool
    {
        return $this->user()?->can('create', CmsBlock::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'lock_version' => ['required', 'integer', 'min:1'],
            'blocks' => ['present', 'array', 'list', 'max:'.self::MAX_BLOCKS],
            'blocks.*' => ['required', 'array'],
            'blocks.*.uuid' => ['required', 'uuid', 'distinct:ignore_case'],
            'blocks.*.type' => ['required', Rule::enum(BlockType::class)],
            'blocks.*.content' => ['present', 'array'],
        ];
        foreach ($this->settingsRules() as $key => $rule) {
            $rules['blocks.*.'.$key] = $rule;
        }
        foreach ($this->changedContent() as $index => $type) {
            foreach ($type->schema()->draftRules() as $key => $rule) {
                $rules["blocks.{$index}.content.{$key}"] = $rule;
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $names = BlockSchema::attributeNames(['uuid', 'type', 'content', 'label', 'starts_at', 'ends_at', ...self::FLAGS], 'blocks.*.');
        foreach ($this->changedContent() as $index => $type) {
            $names += BlockSchema::attributeNames(array_keys($type->schema()->draftRules()), "blocks.{$index}.content.");
        }

        return $names;
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ($this->items() as $index => $item) {
                if ($validator->errors()->hasAny(["blocks.{$index}.starts_at", "blocks.{$index}.ends_at"])) {
                    continue;
                }
                $start = self::dhakaInstant($item['starts_at'] ?? null);
                $end = self::dhakaInstant($item['ends_at'] ?? null);
                if ($start !== null && $end !== null && ! $end->greaterThan($start)) {
                    $validator->errors()->add("blocks.{$index}.ends_at", __('validation.after', ['attribute' => 'ends at', 'date' => 'starts at']));
                }
            }
        }];
    }

    public function layout(): LayoutKey
    {
        $page = $this->route('page');

        return $page instanceof CmsPage ? LayoutKey::page($page->id) : LayoutKey::home();
    }

    public function lockVersion(): int
    {
        return $this->integer('lock_version');
    }

    /** @return list<DraftBlock> */
    public function blocks(): array
    {
        $changed = $this->changedContent();

        $blocks = [];
        foreach ($this->items() as $index => $item) {
            $type = BlockType::from((string) $item['type']);
            $present = array_values(array_intersect(['label', ...self::FLAGS, 'starts_at', 'ends_at'], array_keys($item)));
            $content = null;
            if (isset($changed[$index])) {
                $present[] = 'content';
                /** @var array<string, mixed> $raw */
                $raw = $item['content'];
                $content = $type->schema()->normalizeDraft($raw);
            }
            $label = is_string($item['label'] ?? null) ? trim($item['label']) : '';
            $flag = static fn (string $key): bool => filter_var($item[$key] ?? true, FILTER_VALIDATE_BOOLEAN);

            $blocks[] = new DraftBlock(strtolower((string) $item['uuid']), $type, new BlockSettings(
                content: $content,
                label: $label === '' ? null : $label,
                isEnabled: $flag('is_enabled'),
                showEn: $flag('show_en'),
                showBn: $flag('show_bn'),
                showMobile: $flag('show_mobile'),
                showDesktop: $flag('show_desktop'),
                startsAt: self::dhakaInstant($item['starts_at'] ?? null),
                endsAt: self::dhakaInstant($item['ends_at'] ?? null),
                present: $present,
            ));
        }

        return $blocks;
    }

    /**
     * The sections whose content differs from the stored one: index → type.
     *
     * @return array<int, BlockType>
     */
    private function changedContent(): array
    {
        $items = $this->items();
        if ($items === []) {
            return []; // also when the OpenAPI export reads rules() without a request
        }
        $this->stored ??= CmsBlock::query()->inPlacement($this->layout())->get()
            ->keyBy(static fn (CmsBlock $block): string => strtolower($block->uuid))->all();

        $out = [];
        foreach ($items as $index => $item) {
            $type = is_string($item['type'] ?? null) ? BlockType::tryFrom($item['type']) : null;
            if ($type === null) {
                continue; // refused by the rules
            }
            $stored = is_string($item['uuid'] ?? null) ? ($this->stored[strtolower($item['uuid'])] ?? null) : null;
            if ($stored === null || ! SaveLayoutDraft::sameJson($item['content'] ?? null, $stored->content)) {
                $out[$index] = $type;
            }
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function items(): array
    {
        $blocks = $this->input('blocks');
        if (! is_array($blocks) || ! array_is_list($blocks) || count($blocks) > self::MAX_BLOCKS) {
            return [];
        }

        return array_filter($blocks, is_array(...));
    }
}
