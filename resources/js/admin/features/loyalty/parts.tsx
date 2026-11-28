import type { ComponentType, ReactNode } from 'react';
import { Link } from 'react-router';
import {
    CheckCircleIcon,
    CircleDashedIcon,
    CoinsIcon,
    InfoIcon,
    PencilSimpleIcon,
    SparkleIcon,
    XCircleIcon,
    type IconProps,
} from '@phosphor-icons/react';
import { TakaAmount } from '@/components/ui/TakaAmount';
import { TabList, TabLink } from '@/components/ui/Tabs';
import { Tag, type TagTone } from '@/components/ui/Tag';
import { StatusChip, type StatusTone } from '@/components/ui/StatusChip';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { MINUS, formatCount } from '@/lib/money';
import type { EntryType, LoyaltyEntry, LoyaltyTier } from './api';

/** Where the loyalty screens live (Sell › Customers › Loyalty). */
export const LOYALTY_PATH = '/customers/loyalty';

/* ------------------------------------------------------------------ formatting (display only, rule 1) */

const latn = { timeZone: 'Asia/Dhaka', numberingSystem: 'latn' } as const;
const tag = (locale: string) => (locale === 'bn' ? 'bn-BD' : 'en-GB');

/** "26 Nov" in Dhaka time, Western digits (rules 11, 36). */
export const dayMonth = (iso: string, locale: string) => new Intl.DateTimeFormat(tag(locale), { ...latn, day: 'numeric', month: 'short' }).format(new Date(iso));
/** "26 Nov 2026". */
export const dayMonthYear = (iso: string, locale: string) => new Intl.DateTimeFormat(tag(locale), { ...latn, day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(iso));
/** "2:31 pm". */
export const clockTime = (iso: string, locale: string) =>
    new Intl.DateTimeFormat(tag(locale), { ...latn, hour: 'numeric', minute: '2-digit', hour12: true }).format(new Date(iso)).replace(/\s?(AM|PM)$/i, (m) => m.toLowerCase());

/** "+120" / "−500" / "0" — the sign the server's signed integer carries. */
export function signedPoints(points: number): string {
    if (points > 0) return `+${formatCount(points)}`;
    if (points < 0) return `${MINUS}${formatCount(-points)}`;
    return '0';
}

/** "2.00" → "2", "1.50" → "1.5" — how a multiplier reads; display only. */
export const trimDecimal = (value: string) => (value.includes('.') ? value.replace(/\.?0+$/, '') : value);

/* ------------------------------------------------------------------ tiers */

/** The tier pastel by position, as Figma colours Member / Silver / Gold (sky, lavender, butter). */
const tierTones: readonly TagTone[] = ['sky', 'lavender', 'butter', 'mint', 'peach', 'pink'];
const tileClass: Record<TagTone, string> = {
    sky: 'bg-tile-sky text-fg-ink-sky',
    lavender: 'bg-tile-lavender text-fg-brand',
    butter: 'bg-tile-butter text-fg-ink-butter',
    mint: 'bg-tile-mint text-fg-ink-mint',
    peach: 'bg-tile-peach text-fg-ink-coral',
    pink: 'bg-tile-pink text-fg-ink-pink',
};
const barClass: Record<TagTone, string> = {
    sky: 'bg-tile-sky',
    lavender: 'bg-tile-lavender',
    butter: 'bg-tile-butter',
    mint: 'bg-tile-mint',
    peach: 'bg-tile-peach',
    pink: 'bg-tile-pink',
};

export function tierTone(tiers: readonly { code: string }[], code: string): TagTone {
    const index = Math.max(0, tiers.findIndex((tier) => tier.code === code));
    return tierTones[index % tierTones.length] ?? 'sky';
}

export const tierBarClass = (tone: TagTone) => barClass[tone];

/** The tier's name in the screen's language. */
export function tierName(tier: Pick<LoyaltyTier, 'name_en' | 'name_bn'>, locale: string): string {
    return locale === 'bn' ? tier.name_bn : tier.name_en;
}

export function tierPerk(tier: Pick<LoyaltyTier, 'perk_en' | 'perk_bn'>, locale: string): string | null {
    return locale === 'bn' ? tier.perk_bn : tier.perk_en;
}

/** Figma Tag in the tier's pastel. */
export function TierTag({ tiers, tier, locale }: { tiers: readonly LoyaltyTier[]; tier: LoyaltyTier | undefined; locale: string }) {
    if (!tier) return <span className="t-admin-body text-fg-tertiary">—</span>;
    return <Tag label={tierName(tier, locale)} tone={tierTone(tiers, tier.code)} />;
}

/* ------------------------------------------------------------------ tiles and cards */

type Tone = TagTone | 'brand' | 'neutral';

const tones: Record<Tone, string> = { ...tileClass, brand: 'bg-brand-subtle text-fg-brand', neutral: 'bg-subtle text-fg-secondary' };

/** Figma IconTile: a tinted square holding a Phosphor glyph (28 / 32 / 56). */
export function IconTile({ icon: Icon, tone, size = 'md' }: { icon: ComponentType<IconProps>; tone: Tone; size?: 'sm' | 'md' | 'lg' }) {
    const box = size === 'sm' ? 'size-7 rounded-xs-plus' : size === 'md' ? 'size-8 rounded-xs-plus' : 'size-14 rounded-md';
    const glyph = size === 'lg' ? 28 : size === 'md' ? 18 : 16;
    return (
        <span aria-hidden className={`grid shrink-0 place-items-center ${box} ${tones[tone]}`}>
            <Icon size={glyph} />
        </span>
    );
}

/** The white card every loyalty section sits in (radius/md, e1, 20/24 padding). */
export function Card({ children, className = '', label }: { children: ReactNode; className?: string; label?: string }) {
    return (
        <section aria-label={label} className={`flex min-w-0 flex-col gap-4 rounded-md border border-line-default bg-surface px-6 pt-5 pb-6 shadow-e1 max-sm:px-4 ${className}`}>
            {children}
        </section>
    );
}

/** Card title (Admin/card-title) with an optional caption and trailing actions. */
export function CardHeader({ title, caption, children, as: Heading = 'h2' }: { title: string; caption?: ReactNode; children?: ReactNode; as?: 'h2' | 'h3' }) {
    return (
        <div className="flex items-start gap-3">
            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                <Heading className="t-admin-card-title text-fg-primary">{title}</Heading>
                {caption && <p className="t-admin-caption text-fg-secondary">{caption}</p>}
            </div>
            {children}
        </div>
    );
}

/** The amber notice strip (Figma `notice · warning`): sample values / earn only. */
export function Notice({ children, chip }: { children: ReactNode; chip?: string }) {
    return (
        <div role="note" className="flex items-center gap-3 rounded-sm border border-feedback-warning bg-warning-subtle px-4 py-3">
            <InfoIcon size={18} aria-hidden className="shrink-0 text-feedback-warning" />
            <p className="min-w-0 flex-1 t-admin-body text-fg-primary">{children}</p>
            {chip && <StatusChip label={chip} showIcon={false} />}
        </div>
    );
}

/** A taka figure in a sentence, the ৳ in the currency face. */
export function Taka({ amount, signClass = 't-admin-currency-caption', plus = false }: { amount: string; signClass?: string; plus?: boolean }) {
    return <TakaAmount amount={amount} signClass={signClass} plus={plus} />;
}

/** A thin progress track (8 high) with a value in the given fill. */
export function Track({ percent, fill = 'bg-brand', height = 'h-2', label }: { percent: number; fill?: string; height?: string; label?: string }) {
    const width = Math.max(0, Math.min(100, percent));
    return (
        <div role={label ? 'img' : undefined} aria-label={label} className={`flex w-full rounded-full bg-subtle ${height}`}>
            <span className={`${height} rounded-full ${fill}`} style={{ width: `${width}%`, minWidth: width > 0 ? '0.5rem' : undefined }} />
        </div>
    );
}

/* ------------------------------------------------------------------ ledger entry chips */

const entryLook: Record<EntryType, { tone: StatusTone; icon: ComponentType<IconProps> }> = {
    earned: { tone: 'success', icon: CheckCircleIcon },
    bonus: { tone: 'brand', icon: SparkleIcon },
    adjusted: { tone: 'brand', icon: PencilSimpleIcon },
    reversed: { tone: 'danger', icon: XCircleIcon },
};

export const entryLabelKey = (type: EntryType): MessageKey => `loyalty.entry.${type}` as MessageKey;

/** Figma StatusChip per entry type (Adjusted, Earned, Reversed …). */
export function EntryChip({ type }: { type: EntryType }) {
    const { t } = useI18n();
    const look = entryLook[type];
    return <StatusChip label={t(entryLabelKey(type))} tone={look.tone} icon={look.icon} />;
}

/** The icon tile on B · 49 "Recent activity". */
export function EntryTile({ type }: { type: EntryType }) {
    const icon = type === 'earned' || type === 'bonus' ? CoinsIcon : type === 'adjusted' ? PencilSimpleIcon : CircleDashedIcon;
    const tone: Tone = type === 'earned' || type === 'bonus' ? 'butter' : type === 'adjusted' ? 'lavender' : 'peach';
    return <IconTile icon={icon} tone={tone} />;
}

/** The one-line "what happened" of a ledger row (B · 51 Detail, B · 49 activity). */
export function entryTitle(entry: LoyaltyEntry, t: (key: MessageKey, vars?: Record<string, string | number>) => string): string {
    const number = entry.order?.number ?? '';
    switch (entry.type) {
        case 'earned':
            return t('loyalty.detail.delivered', { number });
        case 'bonus':
            return t('loyalty.detail.bonus');
        case 'reversed':
            return entry.source_type === 'refund' ? t('loyalty.detail.refunded', { number }) : t('loyalty.detail.returned', { number });
        case 'adjusted':
            return entry.reason ? t(`loyalty.reason.${entry.reason}` as MessageKey) : t('loyalty.entry.adjusted');
    }
}

/* ------------------------------------------------------------------ tabs */

/** B · 49 / B · 50 tab strip: Overview, Members, Points ledger, Store credit, Program settings. */
export function LoyaltyTabs({ members, trailing }: { members?: number; trailing?: ReactNode }) {
    const { t } = useI18n();
    return (
        <div className="flex flex-wrap items-center gap-3 border-b border-line-default">
            <TabList label={t('loyalty.tabs.label')} className="min-w-0 flex-1 border-b-0">
                <TabLink to={LOYALTY_PATH} end label={t('loyalty.tabs.overview')} />
                <TabLink to={`${LOYALTY_PATH}/members`} label={t('loyalty.tabs.members')} count={members} />
                <TabLink to={`${LOYALTY_PATH}/ledger`} label={t('loyalty.tabs.ledger')} />
                <TabLink to={`${LOYALTY_PATH}/store-credit`} label={t('loyalty.tabs.storeCredit')} />
                <TabLink to={`${LOYALTY_PATH}/settings`} label={t('loyalty.tabs.settings')} />
            </TabList>
            {trailing}
        </div>
    );
}

/** Breadcrumb shared by the loyalty pages: Sell / Customers / Loyalty. */
export function useLoyaltyCrumbs() {
    const { t } = useI18n();
    return [{ label: t('nav.group.sell') }, { label: t('nav.customers'), to: '/customers' }, { label: t('loyalty.crumb') }];
}

/** A "coming later" chip for the earn-only parts of the design (owner decision 2026-11-28). */
export function ComingLater() {
    const { t } = useI18n();
    return <StatusChip label={t('loyalty.comingLater')} showIcon={false} />;
}

/** A link styled as a ghost sm AdminButton with a leading icon. */
export function GhostLink({ to, icon: Icon, children }: { to: string; icon: ComponentType<IconProps>; children: ReactNode }) {
    return (
        <Link to={to} className="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-sm px-3 t-admin-button-sm whitespace-nowrap text-fg-primary hover:bg-subtle">
            <Icon size={16} aria-hidden />
            {children}
        </Link>
    );
}

