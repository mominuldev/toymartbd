<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Unfinished;

use App\Domain\Ordering\Enums\FollowUpOutcome;
use App\Domain\Ordering\Models\CartFollowUp;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** `POST /unfinished-orders/{cart}/follow-ups` — log one staff call. `callback_at` is required for `call_back`. */
final class StoreCartFollowUpRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CartFollowUp::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'outcome' => ['required', 'string', Rule::in(FollowUpOutcome::values())],
            'note' => ['nullable', 'string', 'max:500'],
            'callback_at' => ['nullable', 'required_if:outcome,'.FollowUpOutcome::CallBack->value, 'date', 'after:now'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['callback_at.required_if' => (string) __('orders.unfinished.callback_required')];
    }

    public function outcome(): FollowUpOutcome
    {
        return FollowUpOutcome::from($this->string('outcome')->toString());
    }

    public function note(): ?string
    {
        $note = trim($this->string('note')->toString());

        return $note === '' ? null : $note;
    }

    public function callbackAt(): ?Carbon
    {
        return $this->filled('callback_at') ? Carbon::parse($this->string('callback_at')->toString())->utc() : null;
    }
}
