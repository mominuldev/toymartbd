<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Catalog\Media\Models\Media;
use App\Domain\Inbox\Enums\ReplyBlank;
use App\Domain\Inbox\Enums\SavedReplyMessageKind;
use App\Domain\Inbox\Enums\SavedReplyTriggerKind;
use App\Domain\Inbox\Models\InboxMediaFile;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Models\SavedReplyTrigger;
use App\Domain\Inbox\Services\CommentReplyRenderer;
use App\Domain\Inbox\Support\ReplyText;
use App\Http\Requests\ApiFormRequest;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * `POST /inbox/saved-replies` and `PUT /inbox/saved-replies/{savedReply}`. A shared reply needs
 * inbox.manage_saved_replies; a private one (`shared: false`) is the requester's own and needs
 * inbox.reply. Turning a private reply into a shared one needs both rights (SavedReplyPolicy).
 *
 * A text body may name only the allowlisted blanks ({@see ReplyBlank}), written `{key}`; anything
 * else in braces is refused. At least one text, photo, video or voice-note message; at most
 * {@see SavedReply::MAX_MESSAGES} messages, of which at most {@see SavedReply::MAX_PRODUCTS} product cards
 * and {@see SavedReply::MAX_MEDIA} files.
 *
 * F1b — files: an `image` message names a media-library image (`media_id`; a raster image — an SVG or a
 * PDF is refused, chats need pixels); a `video` or `audio` message names a file uploaded with
 * `POST /inbox/saved-replies/media-files` (`inbox_media_file_id`, of that kind).
 *
 * F2 — answering by itself: `auto_send` (shared replies only) and `triggers` — `exact` lines and
 * `words` rules ("delivery + charge"). A line that is only greetings or punctuation, a rule with no
 * usable word, or one another reply already answers is refused, so one customer message can never
 * point at two replies. Triggers are kept when `auto_send` is off.
 *
 * F6 — answering Facebook comments, free: `comment_enabled` (shared replies only, needs triggers),
 * `comment_public_text` (the line under the comment; blanks {customer_name}, {post_product}, {post_link}
 * only — no price, rule 1) and `comment_variants` (other wordings, rotated). Omitted fields keep the
 * reply's current values.
 */
final class SaveSavedReplyRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User) {
            return false;
        }
        $shared = $this->boolean('shared');
        $reply = $this->route('savedReply');

        if ($reply instanceof SavedReply) {
            return $user->can('update', $reply) && ($reply->isShared() === $shared || $user->can('create', [SavedReply::class, $shared]));
        }

        return $user->can('create', [SavedReply::class, $shared]);
    }

    protected function prepareForValidation(): void
    {
        $shortcut = $this->input('shortcut');
        if (is_string($shortcut)) {
            $this->merge(['shortcut' => mb_strtolower(ltrim(trim($shortcut), '/'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $reply = $this->route('savedReply');

        return [
            /** What the team calls it, e.g. "Delivery charge". */
            'name' => ['required', 'string', 'max:80'],
            /** Typed after `/` in the composer: lower-case letters, digits and dashes (a leading `/` is dropped). */
            'shortcut' => ['required', 'string', 'regex:'.SavedReply::SHORTCUT_PATTERN, Rule::unique('saved_replies', 'shortcut')->ignore($reply instanceof SavedReply ? $reply->id : null)],
            'folder' => ['present', 'nullable', 'string', 'max:40'],
            /** True: every staff member may send it (inbox.manage_saved_replies). False: only you. */
            'shared' => ['required', 'boolean'],
            'messages' => ['required', 'array', 'min:1', 'max:'.SavedReply::MAX_MESSAGES],
            /** @var 'text'|'product'|'image'|'video'|'audio' */
            'messages.*.kind' => ['required', 'string', Rule::in(SavedReplyMessageKind::values())],
            /** A text message; may name blanks such as {delivery_inside_dhaka}, filled in when it is used. */
            'messages.*.body' => ['nullable', 'required_if:messages.*.kind,text', 'string', 'max:'.SavedReply::MAX_BODY],
            /** A product message: the product whose card (name and link, no price) is sent. */
            'messages.*.product_id' => ['nullable', 'required_if:messages.*.kind,product', 'integer', Rule::exists('products', 'id')],
            /** An image message (F1b): a media-library image (not an SVG). */
            'messages.*.media_id' => ['nullable', 'required_if:messages.*.kind,image', 'integer', Rule::exists('media', 'id')],
            /** A video or voice-note message (F1b): a file from `POST /inbox/saved-replies/media-files`. */
            'messages.*.inbox_media_file_id' => ['nullable', 'required_if:messages.*.kind,video,audio', 'integer', Rule::exists('inbox_media_files', 'id')],
            /** Answer matching customer messages by itself, free (shared replies only). */
            'auto_send' => ['sometimes', 'boolean'],
            'triggers' => ['sometimes', 'array:exact,words'],
            /** Lines customers write, as they write them. Spacing, punctuation, case and Bangla/English digits do not matter. */
            'triggers.exact' => ['sometimes', 'array', 'max:'.SavedReplyTrigger::MAX_EXACT],
            'triggers.exact.*' => ['nullable', 'string', 'max:'.SavedReplyTrigger::MAX_LENGTH],
            /** Word rules, words joined with `+` ("delivery + charge"): a short message holding all of them. */
            'triggers.words' => ['sometimes', 'array', 'max:'.SavedReplyTrigger::MAX_WORD_RULES],
            'triggers.words.*' => ['nullable', 'string', 'max:'.SavedReplyTrigger::MAX_LENGTH],
            /** F6: answer matching Facebook comments by itself, free (shared replies only). */
            'comment_enabled' => ['sometimes', 'boolean'],
            /** F6: the line that goes up under the comment. Blanks: {customer_name}, {post_product}, {post_link}. */
            'comment_public_text' => ['sometimes', 'nullable', 'string', 'max:'.SavedReply::MAX_COMMENT_TEXT],
            /** F6: other wordings of that line, rotated so Facebook never sees the same sentence again and again. */
            'comment_variants' => ['sometimes', 'array', 'max:'.SavedReply::MAX_COMMENT_VARIANTS],
            'comment_variants.*' => ['nullable', 'string', 'max:'.SavedReply::MAX_COMMENT_TEXT],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $texts = 0;
            $products = 0;
            $files = 0;
            foreach ((array) $this->input('messages', []) as $i => $message) {
                $kind = is_array($message) ? ($message['kind'] ?? null) : null;
                if ($kind === SavedReplyMessageKind::Product->value) {
                    $products++;

                    continue;
                }
                if (is_array($message) && is_string($kind) && SavedReplyMessageKind::from($kind)->isMedia()) {
                    $files++;
                    $this->checkFile($validator, (int) $i, SavedReplyMessageKind::from($kind), $message);

                    continue;
                }
                $body = is_array($message) && is_string($message['body'] ?? null) ? $message['body'] : '';
                if (trim($body) === '') {
                    $validator->errors()->add("messages.{$i}.body", __('inbox.saved_replies.empty'));

                    continue;
                }
                $texts++;
                $unknown = ReplyBlank::unknownIn($body);
                if ($unknown !== []) {
                    $validator->errors()->add("messages.{$i}.body", __('inbox.saved_replies.unknown_blank', ['blanks' => '{'.implode('}, {', $unknown).'}']));
                }
            }
            if ($texts === 0 && $files === 0) {
                $validator->errors()->add('messages', __('inbox.saved_replies.need_text'));
            }
            if ($files > SavedReply::MAX_MEDIA) {
                $validator->errors()->add('messages', __('inbox.media.too_many', ['max' => SavedReply::MAX_MEDIA]));
            }
            if ($products > SavedReply::MAX_PRODUCTS) {
                $validator->errors()->add('messages', __('inbox.saved_replies.too_many_products', ['max' => SavedReply::MAX_PRODUCTS]));
            }
            $this->checkTriggers($validator);
            $this->checkComments($validator);
        }];
    }

    /** @param  array<mixed>  $message */
    private function checkFile(Validator $validator, int $i, SavedReplyMessageKind $kind, array $message): void
    {
        if ($kind === SavedReplyMessageKind::Image) {
            $media = Media::query()->find((int) ($message['media_id'] ?? 0));
            if (! $media instanceof Media || ! $media->isRaster()) {
                $validator->errors()->add("messages.{$i}.media_id", __('inbox.media.image_only'));
            }

            return;
        }
        $file = InboxMediaFile::query()->find((int) ($message['inbox_media_file_id'] ?? 0));
        if (! $file instanceof InboxMediaFile || $file->kind->value !== $kind->value) {
            $validator->errors()->add("messages.{$i}.inbox_media_file_id", __('inbox.media.wrong_kind'));
        }
    }

    private function checkComments(Validator $validator): void
    {
        $texts = ['comment_public_text' => $this->commentText()];
        foreach ($this->commentVariants() as $i => $variant) {
            $texts["comment_variants.{$i}"] = $variant;
        }
        foreach ($texts as $field => $text) {
            $unknown = $text === null ? [] : CommentReplyRenderer::unknownPublicBlanks($text);
            if ($unknown !== []) {
                $validator->errors()->add($field, __('inbox_comments.unknown_blank', ['blanks' => '{'.implode('}, {', $unknown).'}']));
            }
        }
        if (! $this->boolean('comment_enabled')) {
            return;
        }
        if (! $this->boolean('shared')) {
            $validator->errors()->add('comment_enabled', __('inbox_comments.shared_only'));
        }
        if ($this->commentText() === null) {
            $validator->errors()->add('comment_public_text', __('inbox_comments.needs_text'));
        }
        $triggers = $this->triggers();
        if ($triggers['exact'] === [] && $triggers['words'] === []) {
            $validator->errors()->add('triggers', __('inbox_comments.needs_trigger'));
        }
    }

    private function checkTriggers(Validator $validator): void
    {
        $triggers = $this->triggers();
        foreach (['exact', 'words'] as $kind) {
            foreach ($triggers[$kind] as $i => $t) {
                if ($t['normalized'] === '') {
                    $validator->errors()->add("triggers.{$kind}.{$i}", __($kind === 'exact' ? 'inbox.saved_replies.trigger_empty' : 'inbox.saved_replies.rule_empty'));
                }
            }
        }
        if ($this->boolean('auto_send')) {
            if (! $this->boolean('shared')) {
                $validator->errors()->add('auto_send', __('inbox.saved_replies.auto_shared_only'));
            }
            if ($triggers['exact'] === [] && $triggers['words'] === []) {
                $validator->errors()->add('triggers', __('inbox.saved_replies.auto_needs_trigger'));
            }
        }

        $reply = $this->route('savedReply');
        foreach (['exact', 'words'] as $kind) {
            $keys = array_values(array_filter(array_column($triggers[$kind], 'normalized'), static fn (string $k): bool => $k !== ''));
            if ($keys === []) {
                continue;
            }
            $taken = SavedReplyTrigger::query()
                ->where('kind', $kind)
                ->whereIn('normalized', $keys)
                ->when($reply instanceof SavedReply, static fn ($q) => $q->where('saved_reply_id', '!=', $reply instanceof SavedReply ? $reply->id : 0))
                ->with('savedReply:id,shortcut')
                ->get()
                ->keyBy('normalized');
            foreach ($triggers[$kind] as $i => $t) {
                $other = $taken->get($t['normalized']);
                if ($other instanceof SavedReplyTrigger) {
                    $validator->errors()->add("triggers.{$kind}.{$i}", __('inbox.saved_replies.trigger_taken', ['shortcut' => '/'.$other->savedReply->shortcut]));
                }
            }
        }
    }

    /**
     * The trigger lines with their keys, in order; blank lines dropped (index = position in the input).
     *
     * @return array{exact: array<int, array{raw: string, normalized: string}>, words: array<int, array{raw: string, normalized: string}>}
     */
    public function triggers(): array
    {
        $out = ['exact' => [], 'words' => []];
        $input = (array) $this->input('triggers', []);
        foreach ((array) ($input['exact'] ?? []) as $i => $raw) {
            $raw = trim(is_string($raw) ? $raw : '');
            if ($raw !== '') {
                $out['exact'][$i] = ['raw' => $raw, 'normalized' => mb_substr(ReplyText::key($raw), 0, SavedReplyTrigger::MAX_LENGTH)];
            }
        }
        foreach ((array) ($input['words'] ?? []) as $i => $raw) {
            $raw = trim(is_string($raw) ? $raw : '');
            if ($raw !== '') {
                $words = ReplyText::ruleWords($raw);
                $out['words'][$i] = ['raw' => $raw, 'normalized' => $words === null ? '' : mb_substr(implode('+', $words), 0, SavedReplyTrigger::MAX_LENGTH)];
            }
        }

        return $out;
    }

    private function commentText(): ?string
    {
        $text = trim((string) $this->input('comment_public_text', ''));

        return $text === '' ? null : $text;
    }

    /** @return array<int, string> the non-blank wordings, keyed by their input position */
    private function commentVariants(): array
    {
        $out = [];
        foreach ((array) $this->input('comment_variants', []) as $i => $v) {
            $v = trim(is_string($v) ? $v : '');
            if ($v !== '') {
                $out[(int) $i] = $v;
            }
        }

        return $out;
    }

    /**
     * F6 fields; null when the request did not send them (the reply keeps its values).
     *
     * @return array{comment_enabled: bool, comment_public_text: string|null, comment_variants: list<string>}|null
     */
    public function commentValues(): ?array
    {
        if (! $this->has('comment_enabled') && ! $this->has('comment_public_text') && ! $this->has('comment_variants')) {
            return null;
        }
        $reply = $this->route('savedReply');
        $current = $reply instanceof SavedReply ? $reply : null;

        return [
            'comment_enabled' => ($this->has('comment_enabled') ? $this->boolean('comment_enabled') : (bool) $current?->comment_enabled) && $this->boolean('shared'),
            'comment_public_text' => $this->has('comment_public_text') ? $this->commentText() : $current?->comment_public_text,
            'comment_variants' => $this->has('comment_variants') ? array_values(array_unique($this->commentVariants())) : ($current === null ? [] : ($current->comment_variants ?? [])),
        ];
    }

    /**
     * @return array{name: string, shortcut: string, folder: string|null, owner_user_id: int|null, auto_send: bool, messages: list<array{kind: SavedReplyMessageKind, body: string|null, product_id: int|null, media_id: int|null, inbox_media_file_id: int|null}>, triggers: list<array{kind: SavedReplyTriggerKind, raw: string, normalized: string}>, comment: array{comment_enabled: bool, comment_public_text: string|null, comment_variants: list<string>}|null}
     */
    public function values(): array
    {
        $folder = trim((string) $this->input('folder', ''));
        $reply = $this->route('savedReply');
        $userId = $this->user()?->getAuthIdentifier();
        $owner = $reply instanceof SavedReply && ! $reply->isShared() ? $reply->owner_user_id : (is_int($userId) ? $userId : null);

        $triggers = [];
        $seen = [];
        foreach ($this->triggers() as $kind => $rows) {
            foreach ($rows as $row) {
                if ($row['normalized'] === '' || isset($seen[$kind.':'.$row['normalized']])) {
                    continue; // A line repeated in other words is kept once.
                }
                $seen[$kind.':'.$row['normalized']] = true;
                $triggers[] = ['kind' => SavedReplyTriggerKind::from($kind), 'raw' => $row['raw'], 'normalized' => $row['normalized']];
            }
        }

        $messages = [];
        foreach ((array) $this->input('messages', []) as $message) {
            $kind = SavedReplyMessageKind::from((string) ($message['kind'] ?? ''));
            $messages[] = [
                'kind' => $kind,
                'body' => $kind === SavedReplyMessageKind::Text ? trim((string) ($message['body'] ?? '')) : null,
                'product_id' => $kind === SavedReplyMessageKind::Product ? (int) ($message['product_id'] ?? 0) : null,
                'media_id' => $kind === SavedReplyMessageKind::Image ? (int) ($message['media_id'] ?? 0) : null,
                'inbox_media_file_id' => $kind->usesMediaFile() ? (int) ($message['inbox_media_file_id'] ?? 0) : null,
            ];
        }

        return [
            'name' => trim($this->string('name')->toString()),
            'shortcut' => $this->string('shortcut')->toString(),
            'folder' => $folder === '' ? null : $folder,
            'owner_user_id' => $this->boolean('shared') ? null : $owner,
            'auto_send' => $this->boolean('auto_send') && $this->boolean('shared'),
            'messages' => $messages,
            'triggers' => $triggers,
            'comment' => $this->commentValues(),
        ];
    }
}
