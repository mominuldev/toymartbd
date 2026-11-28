<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Enums\ReplyBlank;
use App\Domain\Inbox\Enums\SavedReplyMessageKind;
use App\Domain\Inbox\Enums\SavedReplyTriggerKind;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Models\SavedReplyTrigger;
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
 * else in braces is refused. At least one text message; at most {@see SavedReply::MAX_MESSAGES}
 * messages, of which at most {@see SavedReply::MAX_PRODUCTS} product cards.
 *
 * F2 — answering by itself: `auto_send` (shared replies only) and `triggers` — `exact` lines and
 * `words` rules ("delivery + charge"). A line that is only greetings or punctuation, a rule with no
 * usable word, or one another reply already answers is refused, so one customer message can never
 * point at two replies. Triggers are kept when `auto_send` is off.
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
            /** @var 'text'|'product' */
            'messages.*.kind' => ['required', 'string', Rule::in(SavedReplyMessageKind::values())],
            /** A text message; may name blanks such as {delivery_inside_dhaka}, filled in when it is used. */
            'messages.*.body' => ['nullable', 'required_if:messages.*.kind,text', 'string', 'max:'.SavedReply::MAX_BODY],
            /** A product message: the product whose card (name and link, no price) is sent. */
            'messages.*.product_id' => ['nullable', 'required_if:messages.*.kind,product', 'integer', Rule::exists('products', 'id')],
            /** Answer matching customer messages by itself, free (shared replies only). */
            'auto_send' => ['sometimes', 'boolean'],
            'triggers' => ['sometimes', 'array:exact,words'],
            /** Lines customers write, as they write them. Spacing, punctuation, case and Bangla/English digits do not matter. */
            'triggers.exact' => ['sometimes', 'array', 'max:'.SavedReplyTrigger::MAX_EXACT],
            'triggers.exact.*' => ['nullable', 'string', 'max:'.SavedReplyTrigger::MAX_LENGTH],
            /** Word rules, words joined with `+` ("delivery + charge"): a short message holding all of them. */
            'triggers.words' => ['sometimes', 'array', 'max:'.SavedReplyTrigger::MAX_WORD_RULES],
            'triggers.words.*' => ['nullable', 'string', 'max:'.SavedReplyTrigger::MAX_LENGTH],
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
            foreach ((array) $this->input('messages', []) as $i => $message) {
                $kind = is_array($message) ? ($message['kind'] ?? null) : null;
                if ($kind === SavedReplyMessageKind::Product->value) {
                    $products++;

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
            if ($texts === 0) {
                $validator->errors()->add('messages', __('inbox.saved_replies.need_text'));
            }
            if ($products > SavedReply::MAX_PRODUCTS) {
                $validator->errors()->add('messages', __('inbox.saved_replies.too_many_products', ['max' => SavedReply::MAX_PRODUCTS]));
            }
            $this->checkTriggers($validator);
        }];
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

    /**
     * @return array{name: string, shortcut: string, folder: string|null, owner_user_id: int|null, auto_send: bool, messages: list<array{kind: SavedReplyMessageKind, body: string|null, product_id: int|null}>, triggers: list<array{kind: SavedReplyTriggerKind, raw: string, normalized: string}>}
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
        ];
    }
}
