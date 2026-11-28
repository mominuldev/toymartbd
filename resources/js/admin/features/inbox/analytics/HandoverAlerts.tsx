import { useCallback, useEffect, useRef, useSyncExternalStore } from 'react';
import { useNavigate } from 'react-router';
import { can, useMe } from '@/features/auth/api';
import { useI18n } from '@/i18n/I18nProvider';
import { useConversations, type InboxFilters } from '../api';

/*
 * Handover alerts (F10): a per-device switch that shows a browser notification when a chat newly
 * needs a person (`needs_human`), while the admin is open in some tab. The preference lives in
 * localStorage on this device only (a convenience, not shared state). Web Push — a service worker
 * and VAPID keys, so alerts arrive with the admin closed — is out of scope.
 */

export const HANDOVER_ALERTS_KEY = 'toymart.admin.handoverAlerts';

const NEEDS_HUMAN: InboxFilters = { view: 'waiting', channel: '', status: '', search: '' };

const listeners = new Set<() => void>();

function readPreference(): boolean {
    try {
        return window.localStorage.getItem(HANDOVER_ALERTS_KEY) === 'on';
    } catch {
        return false;
    }
}

function writePreference(on: boolean): void {
    try {
        if (on) window.localStorage.setItem(HANDOVER_ALERTS_KEY, 'on');
        else window.localStorage.removeItem(HANDOVER_ALERTS_KEY);
    } catch {
        // Storage blocked (private window, site data off): the switch still works for this page view.
    }
    listeners.forEach((listener) => listener());
}

function subscribe(listener: () => void): () => void {
    listeners.add(listener);
    const onStorage = (e: StorageEvent) => {
        if (e.key === HANDOVER_ALERTS_KEY) listener();
    };
    window.addEventListener('storage', onStorage);
    return () => {
        listeners.delete(listener);
        window.removeEventListener('storage', onStorage);
    };
}

export type AlertPermission = NotificationPermission | 'unsupported';

function currentPermission(): AlertPermission {
    return typeof window !== 'undefined' && 'Notification' in window ? window.Notification.permission : 'unsupported';
}

/** The preference and the permission as one snapshot, so every hook instance re-renders together. */
function snapshot(): string {
    return `${readPreference() ? 'on' : 'off'}|${currentPermission()}`;
}

/** The device preference and the browser's notification permission; enabling asks for permission first. */
export function useHandoverAlerts() {
    const [stored, permission] = useSyncExternalStore(subscribe, snapshot, () => 'off|unsupported').split('|') as ['on' | 'off', AlertPermission];

    const setEnabled = useCallback(async (on: boolean) => {
        if (!on) {
            writePreference(false);
            return;
        }
        let next = currentPermission();
        if (next === 'unsupported') return;
        if (next === 'default') {
            try {
                next = await window.Notification.requestPermission();
            } catch {
                next = currentPermission();
            }
        }
        writePreference(next === 'granted');
    }, []);

    return { enabled: stored === 'on' && permission === 'granted', permission, setEnabled };
}

/**
 * Mount once inside the router (the admin shell). Renders nothing; while alerts are on, it watches
 * the Needs-human conversation list (the inbox's own TanStack query, polled or pushed live).
 */
export function HandoverAlerts() {
    const { data: me } = useMe();
    const { enabled } = useHandoverAlerts();
    return enabled && can(me, 'inbox.view') ? <HandoverWatcher /> : null;
}

function HandoverWatcher() {
    const { t } = useI18n();
    const navigate = useNavigate();
    const list = useConversations(NEEDS_HUMAN);
    const known = useRef<Set<number> | null>(null);

    useEffect(() => {
        const pages = list.data?.pages;
        if (!pages) return;
        const waiting = pages.flatMap((p) => p.data).filter((c) => c.needs_human);
        const ids = new Set(waiting.map((c) => c.id));
        // The first answer only learns what already waits: alert on what becomes needs_human from now on.
        if (known.current !== null) {
            for (const c of waiting) {
                if (known.current.has(c.id)) continue;
                try {
                    const n = new window.Notification(t('inboxAnalytics.alerts.notifyTitle'), {
                        body: t('inboxAnalytics.alerts.notifyBody', { name: c.contact.name ?? t('inboxAnalytics.alerts.someone'), preview: c.last_message_preview ?? '' }),
                        tag: `handover-${c.id}`,
                    });
                    n.onclick = () => {
                        window.focus();
                        void navigate(`/inbox/${c.id}`);
                        n.close();
                    };
                } catch {
                    // A browser that refuses page notifications (some mobile ones need a service worker).
                }
            }
        }
        known.current = ids;
    }, [list.data, navigate, t]);

    return null;
}
