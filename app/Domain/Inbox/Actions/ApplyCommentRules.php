<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Customer\Models\Customer;
use App\Domain\Inbox\Enums\CommentAction;
use App\Domain\Inbox\Enums\CommentKind;
use App\Domain\Inbox\Enums\CommentOperation;
use App\Domain\Inbox\Enums\CommentPlatform;
use App\Domain\Inbox\Enums\CommentStatus;
use App\Domain\Inbox\Jobs\RunCommentOperation;
use App\Domain\Inbox\Models\InboxComment;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Services\CommentReplyMatcher;
use App\Domain\Inbox\Services\CommentReplyRenderer;
use App\Domain\Inbox\Services\CommentRulesSettings;
use App\Domain\Inbox\Support\CommentLexicon;
use Illuminate\Support\Facades\DB;

/**
 * The free comment rules (F6, docs/_design/10-inbox-free-replies.md §13) — no AI, ever. Runs once per
 * comment, under its row lock; a comment already decided, looked at or removed is left alone
 * (idempotent). First rule that applies wins:
 *
 *  1. a blocked word → hide or delete (setting);
 *  2. a phone number (rule 30) with "hide phone" on → hide, keep the number E.164 (linked to an existing
 *     customer with that phone; no customer is created from a comment), and answer PRIVATELY if a saved
 *     reply matched — never in public under a hidden comment;
 *  3. a complaint or attack → hide for the team (default) or leave up and flag; never answered;
 *  4. a saved reply with "Answer comments with this" whose triggers match → the public line (rotated
 *     through its wordings) under the comment, plus one private reply. A blank that cannot be filled
 *     sends nothing (Needs you);
 *  5. only praise or a blessing, with the thank-you switch on → a short public thank-you, rotated;
 *  6. anything else → Needs you.
 *
 * "Like every normal comment" adds a like to anything not blocked, complaining or holding a phone — on
 * Facebook only (Instagram has no endpoint to like a comment).
 * Graph calls are queued after commit ({@see RunCommentOperation}, rule 4); the status stays `to_check`
 * until Facebook confirms, so with no Page connected nothing is sent and nothing claims it was.
 */
final readonly class ApplyCommentRules
{
    public function __construct(
        private CommentRulesSettings $settings,
        private CommentReplyMatcher $matcher,
        private CommentReplyRenderer $renderer,
    ) {}

    public function handle(int $commentId): void
    {
        DB::transaction(function () use ($commentId): void {
            /** @var InboxComment|null $c */
            $c = InboxComment::query()->with('post.product')->lockForUpdate()->find($commentId);
            if ($c === null || $c->status !== CommentStatus::ToCheck || $c->action !== null || $c->checked_at !== null || $c->removed_at !== null) {
                return;
            }

            $rules = $this->settings->all();
            $text = CommentLexicon::clean((string) $c->message);
            $ops = [];
            $normal = true;

            if ($rules['blocked_words'] !== [] && CommentLexicon::blockedWord($text, $rules['blocked_words'])) {
                $delete = $rules['blocked_action'] === 'delete';
                $c->kind = CommentKind::Junk;
                $c->action = $delete ? CommentAction::DeleteBlocked : CommentAction::HideBlocked;
                $ops[] = $delete ? CommentOperation::Delete : CommentOperation::Hide;
                $normal = false;
            } elseif ($rules['hide_phone'] && ($phone = CommentLexicon::phone($text)) !== null) {
                $c->phone = $phone->e164();
                $c->phone_hidden = true;
                $customer = Customer::query()->where('phone', $phone->e164())->value('id');
                $c->customer_id = is_int($customer) ? $customer : null;
                $c->action = CommentAction::HidePhone;
                $match = $this->matcher->match($text);
                $c->kind = $match === null ? CommentKind::Other : CommentKind::Question;
                if ($match !== null && ($private = $this->renderer->privateText($match->reply, $c)) !== null) {
                    $c->saved_reply_id = $match->reply->id;
                    $c->private_reply_text = mb_substr($private, 0, 2000);
                    $ops[] = CommentOperation::ReplyPrivate;
                }
                $ops[] = CommentOperation::Hide;
                $normal = false;
            } elseif (CommentLexicon::isComplaint($text)) {
                $c->kind = CommentKind::Complaint;
                if ($rules['complaints'] === 'hide') {
                    $c->action = CommentAction::HideComplaint;
                    $ops[] = CommentOperation::Hide;
                }
                $normal = false;
            } elseif (($match = $this->matcher->match($text)) !== null) {
                $c->kind = CommentKind::Question;
                $c->saved_reply_id = $match->reply->id;
                /** @var SavedReply $reply */
                $reply = SavedReply::query()->lockForUpdate()->findOrFail($match->reply->id);
                $texts = $reply->commentTexts();
                $public = $texts === [] ? null : $this->renderer->publicText($texts[$reply->comment_use_count % count($texts)], $c);
                if ($public !== null) {
                    $c->action = CommentAction::Answer;
                    $c->public_reply_text = mb_substr($public, 0, 1000);
                    $ops[] = CommentOperation::ReplyPublic;
                    $private = $this->renderer->privateText($reply, $c);
                    if ($private !== null) {
                        $c->private_reply_text = mb_substr($private, 0, 2000);
                        $ops[] = CommentOperation::ReplyPrivate;
                    }
                    $reply->comment_use_count++;
                    $reply->use_count++;
                    $reply->last_used_at = now();
                    $reply->save();
                }
            } elseif (CommentLexicon::isPraise($text)) {
                $c->kind = CommentKind::Praise;
                if ($rules['thank_praise']) {
                    $c->action = CommentAction::Thanks;
                    $c->public_reply_text = $this->thanks($text);
                    $ops[] = CommentOperation::ReplyPublic;
                }
            } elseif (CommentLexicon::isJunk($text)) {
                $c->kind = CommentKind::Junk;
            } else {
                $c->kind = str_contains($text, '?') || str_contains($text, '؟') ? CommentKind::Question : CommentKind::Other;
            }

            if ($c->action === null) {
                $c->status = CommentStatus::NeedsYou;
            }
            // Instagram has no like endpoint for comments: never queued there, whatever the switch says.
            if ($normal && $rules['like_comments'] && $c->kind !== CommentKind::Junk && $c->post->platform !== CommentPlatform::Instagram) {
                $ops[] = CommentOperation::Like;
            }
            $c->save();

            foreach ($ops as $op) {
                RunCommentOperation::dispatch($c->id, $op);
            }
        });
    }

    /** A thank-you from the fixed list, rotated so Facebook does not see the same line again and again. */
    private function thanks(string $text): string
    {
        $lines = CommentLexicon::isBlessing($text) ? CommentLexicon::BLESSING_THANKS : CommentLexicon::THANKS;
        $n = InboxComment::query()->where('action', CommentAction::Thanks->value)->count();

        return $lines[$n % count($lines)];
    }
}
