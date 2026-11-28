import type { ReactNode } from 'react';
import { CheckCircleIcon, FlaskIcon, PlugsConnectedIcon, WarningCircleIcon, type IconProps } from '@phosphor-icons/react';
import type { ComponentType } from 'react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { StatusChip, type StatusTone } from '@/components/ui/StatusChip';
import { formatMoney as formatLakh, takaText } from '@/lib/money';
import type { DispatchStatus } from './api';
import { IntegrationLogo } from '@/features/integrations/logos/IntegrationLogo';

export const TRACKING_PATH = '/integrations/tracking';
export const DIAGNOSTICS_PATH = '/integrations/tracking/diagnostics';

/** Figma toggle (B · 25 cards 241:31103): 36×20 track, bg/brand on, border/strong off. */
export function Switch({ checked, label, onChange, disabled }: { checked: boolean; label: string; onChange: (value: boolean) => void; disabled?: boolean }) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            aria-label={label}
            disabled={disabled}
            onClick={() => onChange(!checked)}
            className={`relative inline-flex h-5 w-9 shrink-0 items-center rounded-full p-0.5 transition-colors duration-150 ease-standard disabled:cursor-not-allowed disabled:opacity-60 ${
                checked ? 'bg-brand' : 'bg-line-strong'
            }`}
        >
            <span aria-hidden className={`size-4 rounded-full bg-surface shadow-e1 transition-transform duration-150 ease-standard ${checked ? 'translate-x-4' : 'translate-x-0'}`} />
        </button>
    );
}

export type CardState = 'connected' | 'attention' | 'testMode' | 'notConnected' | 'off';

const cardChip: Record<CardState, { tone: StatusTone; icon: ComponentType<IconProps>; label: MessageKey }> = {
    connected: { tone: 'success', icon: CheckCircleIcon, label: 'tracking.state.connected' },
    attention: { tone: 'danger', icon: WarningCircleIcon, label: 'tracking.state.attention' },
    testMode: { tone: 'warning', icon: FlaskIcon, label: 'tracking.state.testMode' },
    notConnected: { tone: 'neutral', icon: PlugsConnectedIcon, label: 'tracking.state.notConnected' },
    off: { tone: 'neutral', icon: PlugsConnectedIcon, label: 'tracking.state.off' },
};

type DestinationCardProps = {
    title: string;
    /** The public id (measurement id, pixel id, container id) in mono, or a "not set" caption. */
    id: string | null;
    state: CardState;
    caption: string;
    toggle?: ReactNode;
    action?: ReactNode;
    /** The service's own mark (Integrations hub logo key: `ga4`, `gtm`, `meta_capi`). */
    logo?: string;
};

/**
 * One destination tile (Figma B · 25 grid 241:31099, IntegrationCard 203:2257 family): title
 * + switch, the mono id, a StatusChip, a caption; "Needs attention" is carried by the chip's label and danger
 * icon (241:31120) — the hairline stays all round (owner, 2026-11-16: no coloured left edges). The footer action ("Settings") is IntegrationCard's.
 */
export function DestinationCard({ title, id, state, caption, toggle, action, logo }: DestinationCardProps) {
    const { t } = useI18n();
    const chip = cardChip[state];
    return (
        <section aria-label={title} className="flex min-w-0 flex-col gap-2 overflow-hidden rounded-md border border-line-default bg-surface p-4">
            <div className="flex items-center gap-2">
                {logo && (
                    <span aria-hidden className="grid size-8 shrink-0 place-items-center rounded-sm border border-line-default bg-surface">
                        <IntegrationLogo code={logo} className="size-4.5" />
                    </span>
                )}
                <h2 className="min-w-0 flex-1 truncate t-admin-body-strong text-fg-primary">{title}</h2>
                {toggle}
            </div>
            <p className={`truncate ${id ? 't-admin-mono-sm text-fg-secondary' : 't-admin-caption text-fg-tertiary'}`}>{id ?? t('tracking.card.noId')}</p>
            <div className="flex items-center justify-between gap-2">
                <StatusChip tone={chip.tone} icon={chip.icon} label={t(chip.label)} />
                {action}
            </div>
            <p className="t-admin-caption text-fg-tertiary">{caption}</p>
        </section>
    );
}

const statusTone: Record<DispatchStatus, StatusTone> = {
    pending: 'info',
    sent: 'success',
    failed: 'danger',
    skipped_consent: 'warning',
    skipped_disabled: 'neutral',
    skipped_stale: 'warning',
    not_applicable: 'neutral',
};

/** A dispatch status as StatusChip 185:79: icon + label, never colour alone. */
export function DispatchChip({ status }: { status: DispatchStatus }) {
    const { t } = useI18n();
    return <StatusChip tone={statusTone[status]} label={t(`tracking.status.${status}` as MessageKey)} showIcon={status !== 'not_applicable'} />;
}

/**
 * StatCard 189:360: overline label, value, caption; `alert` = an open problem, shown as a danger-tinted
 * icon tile beside the label (no coloured left edge, owner 2026-11-16); the label and caption state it.
 */
export function Stat({ label, hint, alert, children }: { label: string; hint: ReactNode; alert?: boolean; children: ReactNode }) {
    return (
        <div className="flex min-w-0 flex-col gap-1.5 overflow-hidden rounded-md border border-line-default bg-surface p-4 shadow-e1">
            <div className="flex items-center justify-between gap-2">
                <p className="min-w-0 t-admin-overline text-fg-secondary">{label}</p>
                {alert && (
                    <span aria-hidden className="grid size-6 shrink-0 place-items-center rounded-sm bg-danger-subtle text-feedback-danger">
                        <WarningCircleIcon size={14} weight="fill" />
                    </span>
                )}
            </div>
            <p className="t-admin-num-lg tabular text-fg-primary">{children}</p>
            <p className="t-admin-caption text-fg-tertiary">{hint}</p>
        </div>
    );
}

function tag(locale: string): string {
    return locale === 'bn' ? 'bn-BD' : 'en-GB';
}

/** Dhaka day + time, Western digits in both locales (rules 11, 36). */
export function dhakaWhen(iso: string, locale: string): { day: string; time: string } {
    const date = new Date(iso);
    return {
        day: new Intl.DateTimeFormat(tag(locale), { timeZone: 'Asia/Dhaka', day: '2-digit', month: 'short', numberingSystem: 'latn' }).format(date),
        time: new Intl.DateTimeFormat(tag(locale), { timeZone: 'Asia/Dhaka', hour: 'numeric', minute: '2-digit', second: '2-digit', hour12: true, numberingSystem: 'latn' })
            .format(date)
            .toLowerCase(),
    };
}

/** "12 sec ago" — moved to the shared format helpers; re-exported for this feature's callers. */
export { timeAgo } from '@/lib/format';

/** Today's Dhaka calendar date, Y-m-d (rule 11). */
export function dhakaToday(): string {
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dhaka', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
}

/** Display only — "1250.00" → "৳1,250.00", lakh-grouped by the admin's one formatter (lib/money); rule 1: no arithmetic. */
export function formatMoney(decimal: string, currency: string | null): string {
    return currency === null || currency === 'BDT' ? takaText(decimal, 'fixed') : `${currency} ${formatLakh(decimal, 'fixed')}`;
}
