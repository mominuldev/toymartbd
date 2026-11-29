<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Models\InboxPost;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/**
 * `PUT /inbox/comment-posts/{post}/product` — "Fix product" (F6), inbox.reply: the product this Facebook
 * post shows, used by the comment answers' {post_product} / {post_link} and the private reply's product
 * card. `null` clears it. Staff's choice wins over the caption from then on.
 */
final class SetCommentPostProductRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $post = $this->route('post');

        return $post instanceof InboxPost && ($this->user()?->can('act', $post) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'product_id' => ['present', 'nullable', 'integer', Rule::exists('products', 'id')],
        ];
    }

    public function productId(): ?int
    {
        $id = $this->input('product_id');

        return is_numeric($id) ? (int) $id : null;
    }
}
