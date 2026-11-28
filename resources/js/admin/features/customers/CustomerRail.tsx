import { useState, type ReactNode } from 'react';
import { Link } from 'react-router';
import { GearSixIcon, InfoIcon, LockSimpleIcon, PencilSimpleIcon, ProhibitIcon, WifiSlashIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { can, type Me } from '@/features/auth/api';
import { Button, buttonClass } from '@/components/ui/Button';
import { StatusChip, type StatusTone } from '@/components/ui/StatusChip';
import { useCustomerCourierRecord, useMessageConsents, useNotificationPreferences, type CourierProviderRecord, type CustomerProfile } from './api';
import { BirthdayPanel } from './BirthdayPanel';
import { count, dayMonth, dhakaDayTime } from './format';
import { riskTint } from './parts';

type Risk = NonNullable<CustomerProfile['risk']>;

const levelTone: Record<Risk['ours']['level'], StatusTone> = { low: 'success', medium: 'warning', high: 'danger' };

/** A rail card (Figma 704:60526 / 704:60629): surface, radius/md, 24 sides, 20 top, 24 bottom, e1. */
export function RailCard({ title, subtitle, aside, children, className = '', labelId }: { title: ReactNode; subtitle?: ReactNode; aside?: ReactNode; children: ReactNode; className?: string; labelId: string }) {
    return (
        <section aria-labelledby={labelId} className={`flex flex-col gap-3.5 rounded-md border border-line-default bg-surface px-6 pt-5 pb-6 shadow-e1 max-sm:gap-2.5 max-sm:p-4 ${className}`}>
            <div className="flex items-start gap-3">
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <h2 id={labelId} className="t-admin-card-title text-fg-primary">
                        {title}
                    </h2>
                    {subtitle && <p className="t-admin-caption text-fg-secondary max-sm:hidden">{subtitle}</p>}
                </div>
                {aside}
            </div>
            {children}
        </section>
    );
}

/**
 * Risk (Figma 704:60526; 390: 706:60564): OUR score from our order history only, timestamped,
 * and the courier record — two boxes, never added together (rule 24). A courier that cannot
 * answer says "Provider not connected", never a zero (rule 33b). On the blacklist, orders are
 * held for verification, never cancelled (rules 23, 24b).
 */
export function RiskCard({ customer: c, risk, me }: { customer: CustomerProfile; risk: Risk; me: Me | null | undefined }) {
    const { t, locale } = useI18n();
    const [why, setWhy] = useState(false);
    const ours = risk.ours;
    const status = risk.status;
    const scored = ours.stored || ours.counts.total_orders > 0;

    return (
        <RailCard
            labelId="customer-risk"
            title={t('customerDetail.risk.title')}
            subtitle={t('customerDetail.risk.subtitle')}
            aside={<span className="max-sm:hidden"><StatusChip label={t('customerDetail.risk.list', { status: t(`customers.riskStatus.${status.value}` as MessageKey) })} showIcon={false} /></span>}
        >
            {status.value === 'blacklist' && (
                <div className="flex items-start gap-3 rounded-sm border border-line-danger bg-danger-subtle px-3.5 py-3">
                    <ProhibitIcon size={18} aria-hidden className="mt-0.5 shrink-0 text-feedback-danger" />
                    <div className="flex min-w-0 flex-col gap-0.5">
                        <p className="t-admin-body-strong text-fg-primary">{status.reason ? t('customerDetail.risk.blacklistedReason', { reason: status.reason }) : t('customerDetail.risk.blacklisted')}</p>
                        <p className="t-admin-caption text-fg-secondary">
                            {status.set_by && status.set_at ? t('customerDetail.risk.setBy', { name: status.set_by, time: dhakaDayTime(status.set_at, locale) }) + ' ' : ''}
                            {t('customerDetail.risk.held')}
                        </p>
                        {can(me, 'risk.manage_lists') && !c.pii_masked && (
                            <Link to={`/risk/lookup?phone=${encodeURIComponent(c.phone)}`} className={`${buttonClass('outline', 'sm')} mt-2 self-start`}>
                                {t('customerDetail.risk.manageList')}
                            </Link>
                        )}
                    </div>
                </div>
            )}

            {/* OUR score — Figma 704:60536 (390: one row, 706:60566). */}
            <div className="flex flex-col gap-2.5 rounded-sm-plus border border-line-default p-3.5 max-sm:flex-row max-sm:items-center max-sm:gap-2 max-sm:rounded-sm max-sm:px-3 max-sm:py-2.5">
                <div className="flex items-center gap-2">
                    <p className="t-admin-overline text-fg-tertiary">{t('customerDetail.risk.ours')}</p>
                    {scored && <p className={`t-admin-num tabular sm:hidden ${riskTint(ours.level)}`}>{t('customerDetail.risk.of100', { score: ours.internal_score })}</p>}
                    <span className="flex-1 max-sm:hidden" />
                    <p className="t-admin-caption tabular text-fg-secondary max-sm:hidden">
                        {ours.stored && ours.score_computed_at ? t('customerDetail.risk.computed', { time: dhakaDayTime(ours.score_computed_at, locale) }) : t('customers.riskCard.notStored')}
                    </p>
                </div>
                {scored ? (
                    <>
                        <div className="flex items-center gap-2.5 max-sm:ms-auto">
                            <p className={`t-admin-num-lg tabular max-sm:hidden ${riskTint(ours.level)}`}>{ours.internal_score}</p>
                            <p className="t-admin-body text-fg-secondary max-sm:hidden">{t('customerDetail.risk.outOf')}</p>
                            <span className="flex-1 max-sm:hidden" />
                            <StatusChip tone={levelTone[ours.level]} label={t(`customerDetail.risk.level.${ours.level}` as MessageKey)} />
                        </div>
                        <p className="t-admin-caption tabular text-fg-secondary max-sm:hidden">
                            {t('customerDetail.risk.counts', {
                                orders: count(ours.counts.total_orders),
                                delivered: count(ours.counts.delivered),
                                returned: count(ours.counts.returned),
                                refused: count(ours.counts.refused),
                            })}
                        </p>
                        {ours.breakdown.length > 0 && (
                            <div className="flex flex-col gap-2 max-sm:hidden">
                                <Button variant="ghost" size="sm" aria-expanded={why} onClick={() => setWhy((v) => !v)} className="self-start">
                                    <InfoIcon size={16} aria-hidden />
                                    {t('customerDetail.risk.why')}
                                </Button>
                                {why && (
                                    <ul className="flex flex-col gap-1">
                                        {ours.breakdown.map((f) => (
                                            <li key={f.code} className="flex items-baseline justify-between gap-3 t-admin-caption text-fg-secondary">
                                                <span>{t(`risk.factor.${f.code}` as MessageKey)}</span>
                                                <span className="t-admin-caption-strong tabular text-fg-primary">{f.contribution > 0 ? `+${f.contribution}` : f.contribution}</span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        )}
                    </>
                ) : (
                    <p className="t-admin-caption text-fg-secondary max-sm:ms-auto">{t('customerDetail.risk.notEnough')}</p>
                )}
            </div>

            <CourierRecord customerId={c.id} me={me} />
        </RailCard>
    );
}

/** The courier record — Figma 704:60561 (not connected), 706:60459 (record found), 706:60575 (390). */
function CourierRecord({ customerId, me }: { customerId: number; me: Me | null | undefined }) {
    const { t, locale } = useI18n();
    const record = useCustomerCourierRecord(customerId, true);
    const box = 'flex flex-col gap-2 rounded-sm-plus border border-dashed border-line-strong bg-subtle p-3.5 max-sm:rounded-sm max-sm:px-3 max-sm:py-2.5';

    if (record.isError)
        return (
            <div className={box}>
                <p className="t-admin-caption text-fg-secondary">{t('customerDetail.courier.error')}</p>
                <Button variant="outline" size="sm" onClick={() => void record.refetch()} className="self-start">
                    {t('error.retry')}
                </Button>
            </div>
        );
    if (!record.data)
        return (
            <p aria-busy="true" className={`${box} t-admin-caption text-fg-tertiary`}>
                {t('customerDetail.courier.checking')}
            </p>
        );

    // Pathao publishes no history endpoint (rule 24a); only couriers that could ever answer get a box.
    const providers = record.data.providers.filter((p) => p.reason !== 'no_official_api');
    const rows: (CourierProviderRecord | null)[] = providers.length > 0 ? providers : [null];
    const name = (p: CourierProviderRecord | null) => (p === null ? null : locale === 'bn' && p.name_bn ? p.name_bn : p.name);

    return (
        <>
            {rows.map((p) => (
                <div key={p?.provider ?? 'none'} className={box}>
                    {/* 390: one line. */}
                    <p className="flex items-center gap-2 t-admin-caption text-fg-secondary sm:hidden">
                        <WifiSlashIcon size={14} aria-hidden className="shrink-0" />
                        {p?.connected && p.delivery_ratio !== null
                            ? t('customerDetail.courier.lineConnected', { percent: percentOf(p.delivery_ratio) })
                            : t('customerDetail.courier.lineNotConnected')}
                    </p>
                    <p className="t-admin-overline text-fg-tertiary max-sm:hidden">{name(p) ? t('customerDetail.courier.titleFor', { name: name(p) ?? '' }) : t('customerDetail.courier.title')}</p>
                    {p?.connected ? (
                        <>
                            <p className="flex items-center gap-2 max-sm:hidden">
                                <span className="t-admin-num-md tabular text-fg-primary">{p.delivery_ratio === null ? '—' : `${percentOf(p.delivery_ratio)}%`}</span>
                                <span className="t-admin-body text-fg-secondary">{t('customerDetail.courier.delivered')}</span>
                            </p>
                            <p className="t-admin-caption tabular text-fg-secondary max-sm:hidden">
                                {[
                                    p.total_parcels !== null ? t('customerDetail.courier.parcels', { count: count(p.total_parcels) }) : p.volume ? t('customerDetail.courier.volume', { volume: p.volume }) : null,
                                    p.total_delivered !== null ? t('customerDetail.courier.deliveredCount', { count: count(p.total_delivered) }) : null,
                                    p.total_cancelled !== null ? t('customerDetail.courier.cancelledCount', { count: count(p.total_cancelled) }) : null,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                                {'. '}
                                {t('customerDetail.courier.checked', { time: dhakaDayTime(p.fetched_at ?? record.data.checked_at, locale) })}
                            </p>
                        </>
                    ) : (
                        <>
                            <span className="self-start max-sm:hidden">
                                <StatusChip label={t('risk.courier.notConnected')} showIcon={false} />
                            </span>
                            <p className="flex items-center gap-2 t-admin-body text-fg-primary max-sm:hidden">
                                <WifiSlashIcon size={16} aria-hidden className="shrink-0 text-fg-secondary" />
                                {t('customerDetail.courier.absence')}
                            </p>
                            {can(me, 'settings.manage_integrations') && (
                                <Link to="/integrations/couriers" className={`${buttonClass('outline', 'sm')} self-start max-sm:hidden`}>
                                    <GearSixIcon size={16} aria-hidden />
                                    {t('customerDetail.courier.settings')}
                                </Link>
                            )}
                        </>
                    )}
                </div>
            ))}
        </>
    );
}

/** "0.9200" → 92 — the courier's own ratio, shown as reported (not money, not merged with ours). */
function percentOf(ratio: string): number {
    return Math.round(Number(ratio) * 1000) / 10;
}

/** Figma 706:60393 — without risk.view: said plainly, never shown as empty or zero. */
export function RiskHiddenCard() {
    const { t } = useI18n();
    return (
        <RailCard labelId="customer-risk" title={t('customerDetail.risk.title')}>
            <div className="flex flex-col items-center gap-2.5 rounded-sm-plus border border-dashed border-line-strong p-4 text-center">
                <span aria-hidden className="grid size-10 place-items-center rounded-sm-plus bg-subtle text-fg-secondary">
                    <LockSimpleIcon size={20} />
                </span>
                <p className="t-admin-body-strong text-fg-primary">{t('customerDetail.risk.hiddenTitle')}</p>
                <p className="t-admin-caption text-fg-secondary">{t('customerDetail.risk.hiddenBody')}</p>
            </div>
        </RailCard>
    );
}

/**
 * Profile (Figma 704:60629): children, birthday reminders, language and the messages the customer
 * agreed to. "Edit" opens the kids & birthday-reminder editor (the profile's only write path).
 */
export function ProfileCard({ customer: c, me }: { customer: CustomerProfile; me: Me | null | undefined }) {
    const { t, locale } = useI18n();
    const [editing, setEditing] = useState(false);
    const prefs = useNotificationPreferences(c.id, can(me, 'customers.view'));
    const consents = useMessageConsents(c.id, can(me, 'customers.view'));
    const birthday = consents.data?.birthday.consented ?? false;
    const canEdit = can(me, 'customers.update');

    return (
        <>
            <RailCard
                labelId="customer-profile"
                title={t('customers.card.profile')}
                className="gap-2.5"
                aside={
                    canEdit && (
                        <Button variant="ghost" size="sm" aria-expanded={editing} onClick={() => setEditing((v) => !v)}>
                            <PencilSimpleIcon size={16} aria-hidden />
                            {t(editing ? 'customerDetail.profile.done' : 'customerDetail.profile.edit')}
                        </Button>
                    )
                }
            >
                <dl className="flex flex-col gap-2.5">
                    <Row label={t('customers.card.children')} value={childrenSummary(c, t)} muted={c.children === null && c.children_count > 0} />
                    <Row label={t('customers.card.reminders')} value={remindersSummary(c, birthday, t, locale)} />
                    <Row
                        label={t('customers.card.language')}
                        value={
                            <span lang={c.preferred_language} className={c.preferred_language === 'bn' ? 'lang-bn' : undefined}>
                                {t(`customerDetail.languageName.${c.preferred_language}` as MessageKey)}
                            </span>
                        }
                    />
                </dl>
                {(prefs.data || consents.data) && (
                    <div className="flex flex-col gap-2 border-t border-line-default pt-2.5">
                        <p className="t-admin-overline text-fg-tertiary">{t('customerDetail.profile.agreed')}</p>
                        <ul className="flex flex-wrap gap-1.5">
                            {(prefs.data ?? [])
                                .filter((p) => p.category === 'order_updates' || p.category === 'marketing')
                                .map((p) => {
                                    const label = `${t(`customerDetail.profile.category.${p.category}` as MessageKey)} · ${t(`customers.prefs.channel.${p.channel}` as MessageKey)}`;
                                    return (
                                        <li key={`${p.category}-${p.channel}`}>
                                            <StatusChip label={p.enabled ? label : t('customerDetail.profile.off', { label })} tone="success" showIcon={p.enabled} />
                                        </li>
                                    );
                                })}
                            {consents.data && (
                                <li>
                                    <StatusChip label={t(birthday ? 'customerDetail.profile.birthdayOn' : 'customerDetail.profile.birthdayOff')} tone="success" showIcon={birthday} />
                                </li>
                            )}
                        </ul>
                    </div>
                )}
            </RailCard>
            {editing && <BirthdayPanel customer={c} canUpdate={canEdit} />}
        </>
    );
}

type T = ReturnType<typeof useI18n>['t'];

/** "Arian (6) · Mehrin (3)" (Figma 704:60646); "2 · hidden" without customers.view_pii. */
function childrenSummary(c: CustomerProfile, t: T): string {
    if (c.children_count === 0) return t('customers.kids.noneShort');
    if (c.children === null) return t('customers.kids.hiddenShort', { count: c.children_count });
    return c.children.map((k) => (k.age === null ? (k.name ?? t('customers.kids.unnamed')) : `${k.name ?? t('customers.kids.unnamed')} (${k.age})`)).join(' · ');
}

/** "12 Mar · 04 Aug" while the consent is on; "Off" otherwise. */
function remindersSummary(c: CustomerProfile, consented: boolean, t: T, locale: string): string {
    if (!consented || c.children_count === 0) return t('customers.prefs.off');
    if (c.children === null) return t('customers.prefs.on');
    return c.children.map((k) => dayMonth(k.birth_month, k.birth_day, locale)).join(' · ');
}

function Row({ label, value, muted = false }: { label: string; value: ReactNode; muted?: boolean }) {
    return (
        <div className="flex items-start justify-between gap-3">
            <dt className="t-admin-body text-fg-secondary">{label}</dt>
            <dd className={`t-admin-body-strong text-end tabular ${muted ? 'text-fg-secondary' : 'text-fg-primary'}`}>{value}</dd>
        </div>
    );
}
