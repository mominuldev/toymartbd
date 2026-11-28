import type { ComponentType, ReactNode } from 'react';
import {
    ChatTextIcon,
    CircleDashedIcon,
    CrownIcon,
    EnvelopeSimpleIcon,
    EyeIcon,
    FacebookLogoIcon,
    GiftIcon,
    InfoIcon,
    PackageIcon,
    RepeatIcon,
    ShoppingCartSimpleIcon,
    WarningIcon,
    WhatsappLogoIcon,
    XCircleIcon,
    type IconProps,
} from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { StatusChip } from '@/components/ui/StatusChip';
import type { Audience, AudienceCard, CampaignStatus } from './api';

type T = (key: MessageKey, vars?: Record<string, string | number>) => string;

/** Figma card (radius/md, border/default, bg/surface, e1): 20 top, 24 sides and bottom. */
export const rtCard = 'flex min-w-0 flex-col rounded-md border border-line-default bg-surface px-6 pt-5 pb-6 shadow-e1';

/** The audience glyph and its pastel tile (Figma IconTile tile-*). */
export const audienceLook: Record<Audience, { icon: ComponentType<IconProps>; tile: string }> = {
    abandoned_cart: { icon: ShoppingCartSimpleIcon, tile: 'bg-tile-peach' },
    lapsed: { icon: RepeatIcon, tile: 'bg-tile-sky' },
    birthday: { icon: GiftIcon, tile: 'bg-tile-butter' },
    vip_at_risk: { icon: CrownIcon, tile: 'bg-tile-lavender' },
    back_in_stock: { icon: PackageIcon, tile: 'bg-tile-mint' },
    viewed_not_bought: { icon: EyeIcon, tile: 'bg-tile-pink' },
};

export const channelIcon: Record<string, ComponentType<IconProps>> = {
    sms: ChatTextIcon,
    whatsapp: WhatsappLogoIcon,
    email: EnvelopeSimpleIcon,
    meta: FacebookLogoIcon,
};

/** A campaign or audience status as Figma's StatusChip: label + icon + tint, never colour alone. */
export function CampaignStatusChip({ status }: { status: CampaignStatus | AudienceCard['status'] | 'automation' }) {
    const { t } = useI18n();
    switch (status) {
        case 'live':
            return <StatusChip label={t('rt.status.live')} tone="success" />;
        case 'scheduled':
            return <StatusChip label={t('rt.status.scheduled')} tone="info" />;
        case 'paused':
            return <StatusChip label={t('rt.status.paused')} tone="neutral" icon={CircleDashedIcon} />;
        case 'completed':
            return <StatusChip label={t('rt.status.completed')} tone="neutral" />;
        case 'automation':
            return <StatusChip label={t('rt.status.live')} tone="success" />;
        case 'unavailable':
            return <span className="inline-flex h-5.5 items-center rounded-xs bg-warning-subtle px-2 t-admin-caption-strong whitespace-nowrap text-fg-primary">{t('rt.status.new')}</span>;
        case 'none':
            return <StatusChip label={t('rt.status.none')} tone="neutral" showIcon={false} />;
        default:
            return <StatusChip label={t('rt.status.draft')} tone="neutral" icon={CircleDashedIcon} />;
    }
}

/** The small channel pill on an audience card (bg/subtle, radius/full). */
export function ChannelPill({ channel, label }: { channel: string; label: string }) {
    const Icon = channelIcon[channel] ?? ChatTextIcon;
    return (
        <span className="inline-flex items-center gap-1 rounded-full bg-subtle px-2 py-0.5 t-admin-caption-strong text-fg-secondary">
            <Icon size={12} aria-hidden />
            {label}
        </span>
    );
}

export type NoticeTone = 'info' | 'warning' | 'danger';

const noticeLook: Record<NoticeTone, { frame: string; icon: ComponentType<IconProps>; tint: string }> = {
    info: { frame: 'border-feedback-info bg-info-subtle', icon: InfoIcon, tint: 'text-feedback-info' },
    warning: { frame: 'border-feedback-warning bg-warning-subtle', icon: WarningIcon, tint: 'text-feedback-warning' },
    danger: { frame: 'border-feedback-danger bg-danger-subtle', icon: XCircleIcon, tint: 'text-feedback-danger' },
};

/** Figma "notice · info / warning / danger": 1px feedback border on its subtle fill, 18px icon. */
export function Notice({ tone, children, action, role }: { tone: NoticeTone; children: ReactNode; action?: ReactNode; role?: 'status' | 'alert' }) {
    const { frame, icon: Icon, tint } = noticeLook[tone];
    return (
        <div role={role} className={`flex items-center gap-3 rounded-sm border px-4 py-3 ${frame}`}>
            <Icon size={18} aria-hidden className={`shrink-0 ${tint}`} />
            <div className="min-w-0 flex-1 t-admin-body text-fg-primary">{children}</div>
            {action}
        </div>
    );
}

/** "2:28 pm" in Dhaka, Western digits (rules 11, 36). */
export function dhakaTime(iso: string | null | undefined, locale: string): string {
    if (!iso) return '—';
    return new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD' : 'en-GB', { timeZone: 'Asia/Dhaka', hour: 'numeric', minute: '2-digit', hour12: true, numberingSystem: 'latn' }).format(new Date(iso));
}

/** "Tue 9 Dec, 10:00 am" in Dhaka. */
export function dhakaWhen(iso: string | null | undefined, locale: string): string {
    if (!iso) return '—';
    return new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD' : 'en-GB', {
        timeZone: 'Asia/Dhaka',
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
        numberingSystem: 'latn',
    }).format(new Date(iso));
}

/** A count with Western digits and Western grouping in both locales (rule 36). */
export function count(n: number | null | undefined): string {
    return n === null || n === undefined ? '—' : new Intl.NumberFormat('en-US').format(n);
}

/** The audience-name key. */
export function audienceName(t: T, audience: Audience): string {
    return t(`rt.aud.${audience}` as MessageKey);
}
