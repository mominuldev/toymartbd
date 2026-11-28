<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Events\InboxConversationChanged;
use App\Domain\Inbox\Models\LiveChatSession;
use App\Domain\Inbox\Support\VisitorContext;

/**
 * The visitor is on the store (heartbeat), is typing, or has left — what the admin's VISITOR panel
 * shows (Figma B · 57): online, current page, pages this visit, source, returning or new.
 *
 *  - A visit ends after {@see LiveChatSession::VISIT_GAP_MINUTES} idle; the next activity starts a
 *    new one (`visit_count` + 1, pages cleared, the source read again).
 *  - Paths are stored without a query string and the referrer only as a source label
 *    ({@see VisitorContext}); the IP address is never stored.
 *  - Every activity slides the token's expiry {@see LiveChatSession::LIFETIME_DAYS} ahead.
 *
 * The admin is signalled ({@see InboxConversationChanged}, the conversation id only) when something
 * it shows changed — the visitor came back, moved page, started typing or left — never on a plain
 * heartbeat, so a widget pinging every few seconds does not flood the socket.
 */
final readonly class RecordLiveChatPresence
{
    /** How long one "typing" ping keeps the visitor typing for the admin. */
    public const int TYPING_SECONDS = 8;

    /**
     * @param  list<string>  $ownHosts  the store's own hosts (a referrer from them is not a source)
     */
    public function visit(LiveChatSession $session, ?string $path, ?string $referrer = null, ?string $utmSource = null, ?string $locale = null, ?string $userAgent = null, array $ownHosts = [], bool $created = false): LiveChatSession
    {
        $now = now();
        $wasOnline = $session->isOnline($now);
        $newVisit = ! $created && ($session->last_seen_at === null || $session->last_seen_at->isBefore($now->copy()->subMinutes(LiveChatSession::VISIT_GAP_MINUTES)));

        if ($created || $newVisit) {
            $session->visit_count = $created ? 1 : $session->visit_count + 1;
            $session->visit_started_at = $now;
            $session->pages = [];
            $session->source = VisitorContext::source($referrer, $utmSource, $ownHosts) ?? 'direct';
        }

        $path = VisitorContext::path($path);
        $moved = false;
        if ($path !== null) {
            $pages = $session->pages ?? [];
            $last = $pages === [] ? null : $pages[count($pages) - 1]['path'];
            if ($last !== $path) {
                $pages[] = ['path' => $path, 'at' => $now->toIso8601String()];
                $session->pages = array_slice($pages, -LiveChatSession::MAX_PAGES);
                $moved = true;
            }
            $session->current_path = $path;
            $session->started_path ??= $path;
        }
        $session->started_source ??= $session->source;

        if ($locale === 'en' || $locale === 'bn') {
            $session->locale = $locale;
        }
        $device = VisitorContext::device($userAgent);
        if ($device !== null) {
            $session->device = $device;
        }
        $session->left_at = null;
        $session->last_seen_at = $now;
        $session->expires_at = $now->copy()->addDays(LiveChatSession::LIFETIME_DAYS);
        $session->save();

        if (! $wasOnline || $moved) {
            $this->signal($session);
        }

        return $session;
    }

    /** The visitor started or stopped typing. Only a change reaches the admin. */
    public function typing(LiveChatSession $session, bool $typing): void
    {
        $was = $session->isTyping();
        $session->visitor_typing_until = $typing ? now()->addSeconds(self::TYPING_SECONDS) : null;
        $session->last_seen_at = now();
        $session->left_at = null;
        $session->save();

        if ($was !== $typing) {
            $this->signal($session);
        }
    }

    /** The visitor closed the tab or navigated off the store. A reply waits until they come back. */
    public function left(LiveChatSession $session): void
    {
        if ($session->left_at !== null) {
            return;
        }
        $session->left_at = now();
        $session->visitor_typing_until = null;
        $session->save();
        $this->signal($session);
    }

    private function signal(LiveChatSession $session): void
    {
        if ($session->conversation_id !== null) {
            event(new InboxConversationChanged($session->conversation_id));
        }
    }
}
