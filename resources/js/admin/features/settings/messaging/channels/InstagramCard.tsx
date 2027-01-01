import { useId } from 'react';
import { CheckCircleIcon, InstagramLogoIcon, XCircleIcon } from '@phosphor-icons/react';
import { ApiError } from '@/lib/api';
import { timeAgo } from '@/lib/format';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { Button } from '@/components/ui/Button';
import { StatusChip } from '@/components/ui/StatusChip';
import { useToast } from '@/components/ui/Toast';
import { SwitchInput } from '@/components/ui/Switch';
import { useTestInboxChannel, type InboxChannelSettings } from '../api';
import { Switch } from '../Switch';
import { useSetInstagramReplies } from './api';
import { CopyBox, cardClass, reasonText } from './parts';

type Instagram = InboxChannelSettings['instagram'];

/**
 * Integrations › Facebook Page › Instagram (F7). Instagram Direct comes through the connected Page
 * (the same sign-in and Page token), so this card has no keys of its own: the account the Page
 * links to, the "Also answer Instagram messages" switch, Test connection, and the webhook URL.
 * Always UNVERIFIED until a real Instagram message has been seen end to end.
 */
export function InstagramCard({ settings }: { settings: InboxChannelSettings }) {
    const { t } = useI18n();
    const { notify } = useToast();
    const data = settings.instagram;
    const save = useSetInstagramReplies();
    const test = useTestInboxChannel();
    const titleId = useId();

    const status =
        data.state === 'connected'
            ? data.username
                ? t('inboxInstagram.card.connected', { username: data.username })
                : t('inboxInstagram.card.connectedId', { id: data.account_id ?? '—' })
            : data.state === 'not_connected'
              ? t('inboxInstagram.card.notConnected')
              : t('inboxInstagram.card.needsFacebook');

    return (
        <section aria-labelledby={titleId} data-channel="instagram" className={`${cardClass} flex flex-col gap-4 p-5`}>
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start">
                <span aria-hidden className="grid size-10 shrink-0 place-items-center rounded-md bg-tile-pink text-fg-ink-pink">
                    <InstagramLogoIcon size={22} weight="fill" />
                </span>
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <h2 id={titleId} className="t-admin-body-strong text-fg-primary">
                        {t('inboxInstagram.card.title')}
                    </h2>
                    <p className="t-admin-caption text-fg-secondary">{t('inboxInstagram.card.body')}</p>
                </div>
                <StatusChip tone={data.state === 'connected' ? 'success' : data.state === 'not_connected' ? 'warning' : 'neutral'} label={status} />
            </div>

            {data.state === 'connected' ? (
                <>
                    <div className="flex items-start gap-4 border-t border-line-default pt-4">
                        <div className="flex min-w-0 flex-1 flex-col">
                            <span className="t-admin-body text-fg-primary">{t('inboxInstagram.switch')}</span>
                            <span className="t-admin-caption text-fg-secondary">{t('inboxInstagram.switchHint')}</span>
                        </div>
                        <Switch
                            checked={data.enabled}
                            label={t('inboxInstagram.switch')}
                            onChange={(value) =>
                                save.mutate(value, {
                                    onSuccess: () => notify(t(value ? 'inboxInstagram.saved.on' : 'inboxInstagram.saved.off')),
                                    onError: (error) => notify(error instanceof ApiError ? (error.problem.detail ?? error.problem.title) : t('error.title'), 'danger'),
                                })
                            }
                        />
                    </div>
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <Button variant="outline" size="sm" disabled={test.isPending} aria-busy={test.isPending || undefined} onClick={() => test.mutate('instagram')}>
                            {test.isPending ? t('channels.action.testing') : t('channels.action.test')}
                        </Button>
                        <InstagramCheckLine check={data.last_check} />
                    </div>
                    <CopyBox label={t('inboxInstagram.webhook')} value={data.webhook_url} copy />
                    <p className="t-admin-caption text-fg-tertiary">{t('inboxInstagram.card.unverified')}</p>
                </>
            ) : (
                <p className="t-admin-caption text-fg-secondary">{t(data.state === 'not_connected' ? 'inboxInstagram.card.notConnectedHint' : 'inboxInstagram.card.needsFacebookHint')}</p>
            )}
        </section>
    );
}

function InstagramCheckLine({ check }: { check: Instagram['last_check'] }) {
    const { t, locale } = useI18n();
    if (!check) return <p className="t-admin-caption text-fg-secondary">{t('channels.check.never')}</p>;
    const when = timeAgo(check.checked_at, locale);
    const known = check.error_code === 'no_instagram_account' || check.error_code === 'account_changed' ? t(`inboxInstagram.reason.${check.error_code}` as MessageKey) : null;
    const text = check.ok
        ? t('inboxInstagram.check.ok', { when, name: check.display_name ?? '—' })
        : t('channels.check.failed', { when, reason: known ?? reasonText(t, check.error_code, check.error_message) });
    return (
        <p role="status" data-last-check="instagram" className="flex min-w-0 items-start gap-2 t-admin-caption text-fg-secondary">
            {check.ok ? <CheckCircleIcon size={16} aria-hidden className="shrink-0 text-feedback-success" /> : <XCircleIcon size={16} aria-hidden className="shrink-0 text-feedback-danger" />}
            <span className="min-w-0 break-words">{text}</span>
        </p>
    );
}

/** "Also ask for Instagram permissions" beside Continue with Facebook / Reconnect. */
export function InstagramPermissionCheckbox({ checked, onChange }: { checked: boolean; onChange: (value: boolean) => void }) {
    const { t } = useI18n();
    const id = useId();
    return (
        <label htmlFor={id} className="flex items-start gap-2 t-admin-caption text-fg-secondary">
            <SwitchInput id={id} checked={checked} onChange={(e) => onChange(e.target.checked)} className="mt-0.5" />
            <span>
                <span className="t-admin-caption-strong text-fg-primary">{t('inboxInstagram.ask')}</span> {t('inboxInstagram.askHint')}
            </span>
        </label>
    );
}
