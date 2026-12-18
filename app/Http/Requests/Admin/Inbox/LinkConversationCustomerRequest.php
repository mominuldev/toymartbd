<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Customer\Models\Customer;
use App\Domain\Inbox\Models\Conversation;
use App\Http\Requests\ApiFormRequest;
use App\Models\Enums\Permission;
use App\Support\PhoneNumber;
use Closure;
use Illuminate\Validation\Validator;

/**
 * `POST /inbox/conversations/{conversation}/customer` — link a Messenger / Instagram chat to a
 * customer. Exactly one of `customer_id` (after "Create order from chat") or `phone` (staff type
 * the customer's number; rule 30 — 013–019 only). Needs inbox.reply and customers.view: the
 * answer tells whether a customer with that phone exists. 422 when none does.
 */
final class LinkConversationCustomerRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $conversation = $this->route('conversation');
        $user = $this->user();

        return $conversation instanceof Conversation && $user !== null
            && $user->can('reply', $conversation)
            && $user->can(Permission::CustomersView->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['required_without:phone', 'prohibits:phone', 'nullable', 'integer', 'exists:customers,id'],
            /** The customer's mobile number, e.g. `01712345678` (rule 30). */
            'phone' => ['required_without:customer_id', 'nullable', 'string', 'max:32', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value !== null && (! is_string($value) || ! PhoneNumber::isValid($value))) {
                    $fail((string) __('validation.regex', ['attribute' => $attribute]));
                }
            }],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && $this->customer() === null) {
                $validator->errors()->add('phone', (string) __('inbox.link_customer_not_found'));
            }
        }];
    }

    public function customer(): ?Customer
    {
        if ($this->filled('customer_id')) {
            return Customer::query()->find($this->integer('customer_id'));
        }

        return Customer::findByPhone($this->string('phone')->toString());
    }
}
