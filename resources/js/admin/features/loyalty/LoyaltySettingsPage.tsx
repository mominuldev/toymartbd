import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { ArrowRightIcon, CheckIcon, ClockCounterClockwiseIcon, CrownIcon, HourglassIcon, LockSimpleIcon, PlusIcon } from '@phosphor-icons/react';
import { updateLoyaltySettingsRequestSchema } from '@toymart/api-types/zod';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { ActionMenu } from '@/components/ui/ActionMenu';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { QueryError } from '@/components/ui/QueryError';
import { SegmentedControl } from '@/components/ui/SegmentedControl';
import { Select } from '@/components/ui/Select';
import { StatusChip } from '@/components/ui/StatusChip';
import { useToast } from '@/components/ui/Toast';
import { can, useMe } from '@/features/auth/api';
import { translate, useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { ApiError } from '@/lib/api';
import { TAKA, formatCount } from '@/lib/money';
import { useLoyaltyOverview, useLoyaltySettings, useSaveLoyaltySettings, type LoyaltySettings, type LoyaltySettingsInput } from './api';
import { Card, CardHeader, ComingLater, IconTile, LoyaltyTabs, Notice, Taka, dayMonthYear, clockTime, tierName, tierTone, trimDecimal, useLoyaltyCrumbs } from './parts';

const FORM_ID = 'loyalty-settings-form';
/** The multiplication sign after a tier multiplier — a symbol, not copy. */
const TIMES = '×';

type TierDraft = { code: string; name_en: string; name_bn: string; threshold: string; multiplier: string; perk_en: string; perk_bn: string };
type Draft = {
    enabled: boolean;
    pointsPer100: string;
    rounding: 'down' | 'nearest';
    earnPos: boolean;
    bonusOn: boolean;
    bonusPoints: string;
    adjustLimit: string;
    tiers: TierDraft[];
};

/** "20000.00" → "20000" for editing; display only (rule 1). */
const money = (decimal: string) => decimal.replace(/\.00$/, '');

function draftOf(s: LoyaltySettings): Draft {
    return {
        enabled: s.enabled,
        pointsPer100: String(s.points_per_100),
        rounding: s.rounding,
        earnPos: s.earn_pos,
        bonusOn: s.first_order_bonus_enabled,
        bonusPoints: String(s.first_order_bonus_points),
        adjustLimit: String(s.adjust_limit_points),
        tiers: s.tiers.map((tier) => ({
            code: tier.code,
            name_en: tier.name_en,
            name_bn: tier.name_bn,
            threshold: money(tier.threshold),
            multiplier: trimDecimal(tier.multiplier),
            perk_en: tier.perk_en ?? '',
            perk_bn: tier.perk_bn ?? '',
        })),
    };
}

const toInt = (value: string) => (/^\d+$/.test(value.trim()) ? Number(value.trim()) : Number.NaN);

/** A stable code for a new tier from its English name (`Platinum` → `platinum`); the server validates it. */
function codeFor(name: string, taken: string[]): string {
    const base = name.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 24) || 'tier';
    let code = base;
    for (let n = 2; taken.includes(code); n++) code = `${base}_${n}`;
    return code;
}

/** Figma toggle (36 × 20): bg/brand on, border/strong off. */
function Switch({ checked, label, onChange, disabled }: { checked: boolean; label: string; onChange: (value: boolean) => void; disabled?: boolean }) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            aria-label={label}
            disabled={disabled}
            onClick={() => onChange(!checked)}
            className={`relative inline-flex h-5 w-9 shrink-0 items-center rounded-full p-0.5 transition-colors duration-150 ease-standard disabled:cursor-not-allowed disabled:opacity-60 ${checked ? 'bg-brand' : 'bg-line-strong'}`}
        >
            <span aria-hidden className={`size-4 rounded-full bg-surface shadow-e1 transition-transform duration-150 ease-standard ${checked ? 'translate-x-4 rtl:-translate-x-4' : ''}`} />
        </button>
    );
}

/** One switch row (title, caption, optional chip, the switch). */
function SettingRow({ title, caption, chip, children }: { title: React.ReactNode; caption: string; chip?: React.ReactNode; children: React.ReactNode }) {
    return (
        <div className="flex items-center gap-4 border-t border-line-default py-3">
            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                <span className="t-admin-body-strong text-fg-primary">{title}</span>
                <span className="t-admin-caption text-fg-secondary">{caption}</span>
            </div>
            {chip}
            {children}
        </div>
    );
}

/**
 * Loyalty · Program settings (Figma B · 50 694:58110). Read with loyalty.view; save with
 * settings.update (one PUT, audited). Earn only (owner decision 2026-11-28): the Redeeming and
 * Expiry cards say "coming later", and the photo-review bonus has no review event to earn from
 * yet. Every number is a placeholder until the owner saves (UI-UX-DESIGN-SPEC §10).
 */
export function LoyaltySettingsPage() {
    const { t } = useI18n();
    const settings = useLoyaltySettings();
    const overview = useLoyaltyOverview();

    return (
        <div className="flex flex-col gap-6">
            {settings.isError ? (
                <QueryError error={settings.error} onRetry={() => void settings.refetch()} />
            ) : !settings.data ? (
                <p aria-busy="true" className="sr-only">
                    {t('loyalty.loading')}
                </p>
            ) : (
                <SettingsForm settings={settings.data} members={overview.data?.members} />
            )}
        </div>
    );
}

function SettingsForm({ settings, members }: { settings: LoyaltySettings; members?: number }) {
    const { t, locale } = useI18n();
    const { notify } = useToast();
    const crumbs = useLoyaltyCrumbs();
    const { data: me } = useMe();
    const editable = can(me, 'settings.update');
    const save = useSaveLoyaltySettings();
    const saved = useMemo(() => draftOf(settings), [settings]);
    const [draft, setDraft] = useState<Draft>(saved);
    const [editing, setEditing] = useState<string | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    useEffect(() => setDraft(saved), [saved]);

    const set = <K extends keyof Draft>(key: K, value: Draft[K]) => setDraft((d) => ({ ...d, [key]: value }));
    const setTier = (index: number, patch: Partial<TierDraft>) => setDraft((d) => ({ ...d, tiers: d.tiers.map((tier, i) => (i === index ? { ...tier, ...patch } : tier)) }));
    const changes = useChanges(saved, draft);
    const dirty = changes.length > 0;

    const discard = () => {
        setDraft(saved);
        setErrors({});
        setEditing(null);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const input: LoyaltySettingsInput = {
            enabled: draft.enabled,
            points_per_100: toInt(draft.pointsPer100),
            rounding: draft.rounding,
            earn_pos: draft.earnPos,
            first_order_bonus_enabled: draft.bonusOn,
            first_order_bonus_points: toInt(draft.bonusPoints),
            adjust_limit_points: toInt(draft.adjustLimit),
            tiers: draft.tiers.map((tier) => ({
                code: tier.code,
                name_en: tier.name_en.trim(),
                name_bn: tier.name_bn.trim(),
                threshold: tier.threshold.trim(),
                multiplier: tier.multiplier.trim(),
                perk_en: tier.perk_en.trim() === '' ? null : tier.perk_en.trim(),
                perk_bn: tier.perk_bn.trim() === '' ? null : tier.perk_bn.trim(),
            })),
        };
        // The API's own schema (rule 27); the ranges and tier order are the server's, its messages shown.
        const parsed = updateLoyaltySettingsRequestSchema.safeParse(input);
        if (!parsed.success) {
            const local: Record<string, string> = {};
            for (const issue of parsed.error.issues) local[issue.path.join('.')] = t('loyalty.settings.invalid');
            setErrors(local);
            return;
        }
        setErrors({});
        save.mutate(parsed.data, {
            onSuccess: () => {
                setEditing(null);
                notify(t('loyalty.settings.saved'), 'success');
            },
            onError: (error) => {
                if (error instanceof ApiError && error.status === 422) {
                    setErrors(Object.fromEntries((error.problem.errors ?? []).map((e) => [e.field, e.message])));
                } else notify(error instanceof ApiError ? error.problem.title : t('error.title'), 'danger');
            },
        });
    };

    const tierErrors = Object.entries(errors).filter(([field]) => field.startsWith('tiers'));

    return (
        <>
            <ContentHeader
                title={t('loyalty.settings.title')}
                breadcrumb={crumbs}
                subtitle={t('loyalty.settings.subtitle')}
                actions={
                    editable && (
                        <>
                            <Button variant="outline" disabled={!dirty || save.isPending} onClick={discard}>
                                {t('loyalty.settings.discard')}
                            </Button>
                            <Button type="submit" form={FORM_ID} disabled={!dirty || save.isPending}>
                                <CheckIcon size={16} aria-hidden />
                                {t('loyalty.settings.save')}
                            </Button>
                        </>
                    )
                }
            />
            <Notice chip={t('loyalty.chip.sample')}>{settings.saved ? t('loyalty.settings.noticeSaved') : t('loyalty.settings.notice')}</Notice>
            <LoyaltyTabs members={members} />
            <form id={FORM_ID} onSubmit={submit} className="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,1fr)_25rem]">
                <div className="flex min-w-0 flex-col gap-6">
                    <Card label={t('loyalty.settings.program')}>
                        <CardHeader title={t('loyalty.settings.program')} caption={t('loyalty.settings.programCaption')}>
                            <span className="flex items-center gap-2">
                                <span className="t-admin-body-strong text-fg-primary">{draft.enabled ? t('loyalty.settings.on') : t('loyalty.settings.off')}</span>
                                <Switch checked={draft.enabled} label={t('loyalty.settings.programSwitch')} disabled={!editable} onChange={(v) => set('enabled', v)} />
                            </span>
                        </CardHeader>
                        <p className="flex items-center gap-2 rounded-sm bg-subtle px-3 py-2.5 t-admin-caption text-fg-secondary">
                            <LockSimpleIcon size={16} aria-hidden className="shrink-0" />
                            {t('loyalty.settings.who')}
                        </p>
                        <div className="max-w-xs">
                            <Field label={t('loyalty.settings.adjustLimit')} hint={t('loyalty.settings.adjustLimitHint')} error={errors.adjust_limit_points}>
                                {({ id, describedBy, invalid }) => (
                                    <Input id={id} inputMode="numeric" aria-describedby={describedBy} aria-invalid={invalid || undefined} disabled={!editable} value={draft.adjustLimit} onChange={(e) => set('adjustLimit', e.target.value)} suffix={t('loyalty.adjust.pointsUnit')} />
                                )}
                            </Field>
                        </div>
                    </Card>

                    <Card label={t('loyalty.settings.earning')}>
                        <CardHeader title={t('loyalty.settings.earning')} caption={t('loyalty.settings.earningCaption')} />
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                            <Field label={t('loyalty.settings.per100')} hint={t('loyalty.settings.per100Hint')} error={errors.points_per_100}>
                                {({ id, describedBy, invalid }) => (
                                    <Input id={id} inputMode="numeric" aria-describedby={describedBy} aria-invalid={invalid || undefined} disabled={!editable} value={draft.pointsPer100} onChange={(e) => set('pointsPer100', e.target.value)} suffix={t('loyalty.settings.pointUnit')} />
                                )}
                            </Field>
                            <Field label={t('loyalty.settings.credited')} hint={t('loyalty.settings.creditedHint')}>
                                {({ id, describedBy }) => (
                                    <Select id={id} aria-describedby={describedBy} value="delivery" disabled onChange={() => undefined}>
                                        <option value="delivery">{t('loyalty.settings.onDelivery')}</option>
                                    </Select>
                                )}
                            </Field>
                            <Field label={t('loyalty.settings.rounding')} hint={t('loyalty.settings.roundingHint', { basis: money(settings.example.basis), n: settings.example.points })} error={errors.rounding}>
                                {({ id, describedBy }) => (
                                    <Select id={id} aria-describedby={describedBy} disabled={!editable} value={draft.rounding} onChange={(e) => set('rounding', e.target.value as Draft['rounding'])}>
                                        <option value="down">{t('loyalty.settings.roundDown')}</option>
                                        <option value="nearest">{t('loyalty.settings.roundNearest')}</option>
                                    </Select>
                                )}
                            </Field>
                        </div>
                        <div className="flex flex-col">
                            <SettingRow title={t('loyalty.settings.online')} caption={t('loyalty.settings.onlineCaption')} chip={<StatusChip label={t('loyalty.settings.alwaysOn')} showIcon={false} />}>
                                <Switch checked label={t('loyalty.settings.online')} disabled onChange={() => undefined} />
                            </SettingRow>
                            <SettingRow title={t('loyalty.settings.pos')} caption={t('loyalty.settings.posCaption')}>
                                <Switch checked={draft.earnPos} label={t('loyalty.settings.pos')} disabled={!editable} onChange={(v) => set('earnPos', v)} />
                            </SettingRow>
                            <SettingRow
                                title={t('loyalty.settings.bonus', { n: formatCount(Number.isNaN(toInt(draft.bonusPoints)) ? 0 : toInt(draft.bonusPoints)) })}
                                caption={t('loyalty.settings.bonusCaption')}
                                chip={
                                    <Input
                                        aria-label={t('loyalty.settings.bonusPoints')}
                                        aria-invalid={errors.first_order_bonus_points ? true : undefined}
                                        inputMode="numeric"
                                        size="sm"
                                        className="w-28"
                                        disabled={!editable || !draft.bonusOn}
                                        value={draft.bonusPoints}
                                        onChange={(e) => set('bonusPoints', e.target.value)}
                                        suffix={t('loyalty.adjust.pointsUnit')}
                                    />
                                }
                            >
                                <Switch checked={draft.bonusOn} label={t('loyalty.settings.bonusSwitch')} disabled={!editable} onChange={(v) => set('bonusOn', v)} />
                            </SettingRow>
                            <SettingRow title={t('loyalty.settings.review')} caption={t('loyalty.settings.reviewCaption')} chip={<ComingLater />}>
                                <Switch checked={false} label={t('loyalty.settings.review')} disabled onChange={() => undefined} />
                            </SettingRow>
                        </div>
                    </Card>

                    <Card label={t('loyalty.settings.redeeming')}>
                        <CardHeader title={t('loyalty.settings.redeeming')} caption={t('loyalty.settings.redeemingCaption')}>
                            <ComingLater />
                        </CardHeader>
                    </Card>

                    <Card label={t('loyalty.settings.expiry')}>
                        <CardHeader title={t('loyalty.settings.expiry')} caption={t('loyalty.settings.expiryCaption')}>
                            <ComingLater />
                        </CardHeader>
                    </Card>

                    <section aria-label={t('loyalty.tiers.title')} className="min-w-0 overflow-hidden rounded-md border border-line-default bg-surface pt-5 shadow-e1">
                        <div className="px-6 pb-4 max-sm:px-4">
                            <CardHeader title={t('loyalty.tiers.title')} caption={t('loyalty.settings.tiersCaption')}>
                                {editable && draft.tiers.length < 6 && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => {
                                            const name = t('loyalty.settings.newTier');
                                            const code = codeFor(`tier ${draft.tiers.length + 1}`, draft.tiers.map((tier) => tier.code));
                                            set('tiers', [...draft.tiers, { code, name_en: name, name_bn: translate('bn', 'loyalty.settings.newTier'), threshold: '', multiplier: '1', perk_en: '', perk_bn: '' }]);
                                            setEditing(code);
                                        }}
                                    >
                                        <PlusIcon size={16} aria-hidden />
                                        {t('loyalty.settings.addTier')}
                                    </Button>
                                )}
                            </CardHeader>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-160 border-collapse">
                                <thead className="bg-subtle">
                                    <tr className="t-admin-overline text-fg-secondary">
                                        <th scope="col" className="px-3 py-3 ps-6 text-start">
                                            {t('loyalty.col.tier')}
                                        </th>
                                        <th scope="col" lang="bn" className="lang-bn px-3 py-2.5 text-start t-admin-caption-strong">
                                            {translate('bn', 'loyalty.settings.bnName')}
                                        </th>
                                        <th scope="col" className="w-36 px-3 py-3 text-start">
                                            {t('loyalty.settings.qualifies')}
                                        </th>
                                        <th scope="col" className="w-24 px-3 py-3 text-start">
                                            {t('loyalty.col.points')}
                                        </th>
                                        <th scope="col" className="px-3 py-3 text-start">
                                            {t('loyalty.settings.perk')}
                                        </th>
                                        <th scope="col" className="w-12 px-3 py-3 pe-6">
                                            <span className="sr-only">{t('loyalty.settings.actions')}</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {draft.tiers.map((tier, index) => {
                                        const open = editing === tier.code;
                                        const name = tierName(tier, 'en');
                                        return (
                                            <tr key={tier.code} className="border-b border-line-default last:border-b-0">
                                                <td className="px-3 py-2.5 ps-6">
                                                    <span className="flex items-center gap-2.5">
                                                        <IconTile icon={CrownIcon} tone={tierTone(draft.tiers, tier.code)} size="sm" />
                                                        {open ? (
                                                            <Input aria-label={t('loyalty.settings.nameEn')} size="sm" value={tier.name_en} onChange={(e) => setTier(index, { name_en: e.target.value })} />
                                                        ) : (
                                                            <span className="t-admin-body-strong text-fg-primary">{name}</span>
                                                        )}
                                                    </span>
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    {open ? (
                                                        <Input aria-label={t('loyalty.settings.nameBn')} lang="bn" size="sm" value={tier.name_bn} onChange={(e) => setTier(index, { name_bn: e.target.value })} />
                                                    ) : (
                                                        <span lang="bn" className="lang-bn t-admin-body text-fg-primary">
                                                            {tier.name_bn}
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <Input
                                                        aria-label={t('loyalty.settings.thresholdOf', { tier: name })}
                                                        aria-invalid={errors[`tiers.${index}.threshold`] ? true : undefined}
                                                        inputMode="decimal"
                                                        prefix={TAKA}
                                                        disabled={!editable || index === 0}
                                                        value={tier.threshold}
                                                        onChange={(e) => setTier(index, { threshold: e.target.value })}
                                                    />
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <Input
                                                        aria-label={t('loyalty.settings.multiplierOf', { tier: name })}
                                                        aria-invalid={errors[`tiers.${index}.multiplier`] ? true : undefined}
                                                        inputMode="decimal"
                                                        suffix={TIMES}
                                                        disabled={!editable}
                                                        value={tier.multiplier}
                                                        onChange={(e) => setTier(index, { multiplier: e.target.value })}
                                                    />
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    {open ? (
                                                        <span className="flex flex-col gap-1.5">
                                                            <Input aria-label={t('loyalty.settings.perkEn')} size="sm" value={tier.perk_en} onChange={(e) => setTier(index, { perk_en: e.target.value })} />
                                                            <Input aria-label={t('loyalty.settings.perkBn')} lang="bn" size="sm" value={tier.perk_bn} onChange={(e) => setTier(index, { perk_bn: e.target.value })} />
                                                        </span>
                                                    ) : (
                                                        <span className={`t-admin-body ${tier.perk_en === '' ? 'text-fg-tertiary' : 'text-fg-primary'}`}>{(locale === 'bn' ? tier.perk_bn : tier.perk_en) || '—'}</span>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2.5 pe-6 text-end">
                                                    {editable && (
                                                        <ActionMenu
                                                            label={t('loyalty.settings.tierActions', { tier: name })}
                                                            items={[
                                                                open
                                                                    ? { key: 'done', label: t('loyalty.settings.doneEditing'), onSelect: () => setEditing(null) }
                                                                    : { key: 'edit', label: t('loyalty.settings.editTier'), onSelect: () => setEditing(tier.code) },
                                                                index === 0
                                                                    ? { key: 'remove', label: t('loyalty.settings.removeTier'), disabled: true, hint: t('loyalty.settings.firstTierStays') }
                                                                    : { key: 'remove', label: t('loyalty.settings.removeTier'), onSelect: () => set('tiers', draft.tiers.filter((_, i) => i !== index)) },
                                                            ]}
                                                        />
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                        {tierErrors.length > 0 && (
                            <ul role="alert" className="flex flex-col gap-1 border-t border-line-default px-6 py-3 t-admin-caption text-fg-primary">
                                {tierErrors.map(([field, message]) => (
                                    <li key={field}>{message}</li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>

                <aside className="flex flex-col gap-6">
                    <CustomerPreview settings={settings} />
                    <UnsavedChanges settings={settings} changes={changes} />
                </aside>
            </form>
        </>
    );
}

type Change = { key: string; label: string; before: string; after: string };

/** The field-by-field difference between the saved program and the draft (display only). */
function useChanges(saved: Draft, draft: Draft): Change[] {
    const { t } = useI18n();
    const onOff = (v: boolean) => (v ? t('loyalty.settings.on') : t('loyalty.settings.off'));
    const out: Change[] = [];
    const push = (key: string, label: string, before: string, after: string) => {
        if (before !== after) out.push({ key, label, before, after });
    };
    push('enabled', t('loyalty.settings.program'), onOff(saved.enabled), onOff(draft.enabled));
    push('per100', t('loyalty.settings.per100'), saved.pointsPer100, draft.pointsPer100.trim());
    push('rounding', t('loyalty.settings.rounding'), saved.rounding === 'down' ? t('loyalty.settings.roundDown') : t('loyalty.settings.roundNearest'), draft.rounding === 'down' ? t('loyalty.settings.roundDown') : t('loyalty.settings.roundNearest'));
    push('pos', t('loyalty.settings.pos'), onOff(saved.earnPos), onOff(draft.earnPos));
    push('bonus', t('loyalty.settings.bonusSwitch'), saved.bonusOn ? saved.bonusPoints : onOff(false), draft.bonusOn ? draft.bonusPoints.trim() : onOff(false));
    push('limit', t('loyalty.settings.adjustLimit'), saved.adjustLimit, draft.adjustLimit.trim());
    const none = '—';
    for (const tier of draft.tiers) {
        const before = saved.tiers.find((s) => s.code === tier.code);
        const name = tier.name_en.trim() || tier.code;
        if (!before) {
            out.push({ key: `tier-${tier.code}`, label: name, before: none, after: t('loyalty.settings.added') });
            continue;
        }
        push(`${tier.code}-name`, `${name} · ${t('loyalty.settings.name')}`, `${before.name_en} / ${before.name_bn}`, `${tier.name_en.trim()} / ${tier.name_bn.trim()}`);
        push(`${tier.code}-threshold`, `${name} · ${t('loyalty.settings.qualifiesShort')}`, `${TAKA}${before.threshold}`, `${TAKA}${tier.threshold.trim()}`);
        push(`${tier.code}-multiplier`, `${name} · ${t('loyalty.col.points')}`, `${before.multiplier}${TIMES}`, `${tier.multiplier.trim()}${TIMES}`);
        push(`${tier.code}-perk`, `${name} · ${t('loyalty.settings.perkShort')}`, before.perk_en || none, tier.perk_en.trim() || none);
    }
    for (const tier of saved.tiers) {
        if (!draft.tiers.some((d) => d.code === tier.code)) out.push({ key: `gone-${tier.code}`, label: tier.name_en, before: t('loyalty.settings.kept'), after: t('loyalty.settings.removed') });
    }
    return out;
}

/** "Unsaved changes" (697:59565) with the last-saved audit line. */
function UnsavedChanges({ settings, changes }: { settings: LoyaltySettings; changes: Change[] }) {
    const { t, locale } = useI18n();
    const { data: me } = useMe();
    return (
        <Card label={t('loyalty.settings.unsaved')} className="gap-3">
            <CardHeader title={t('loyalty.settings.unsaved')}>
                <StatusChip label={t('loyalty.settings.changes', { n: changes.length })} showIcon={false} />
            </CardHeader>
            {changes.length === 0 ? (
                <p className="t-admin-body text-fg-secondary">{t('loyalty.settings.noChanges')}</p>
            ) : (
                <ul className="flex flex-col gap-3">
                    {changes.map((change) => (
                        <li key={change.key} className="flex items-center gap-2 t-admin-body">
                            <span className="min-w-0 flex-1 truncate text-fg-secondary">{change.label}</span>
                            <span className="text-fg-secondary">{change.before}</span>
                            <ArrowRightIcon size={14} aria-hidden className="shrink-0 text-fg-tertiary" />
                            <span className="t-admin-body-strong text-fg-primary">{change.after}</span>
                        </li>
                    ))}
                </ul>
            )}
            <div className="flex items-center gap-2 border-t border-line-default pt-3">
                <ClockCounterClockwiseIcon size={16} aria-hidden className="shrink-0 text-fg-secondary" />
                <p className="min-w-0 flex-1 t-admin-caption text-fg-secondary">
                    {settings.saved && settings.updated_at
                        ? t('loyalty.settings.lastSaved', { name: settings.updated_by?.name ?? '—', date: `${dayMonthYear(settings.updated_at, locale)}, ${clockTime(settings.updated_at, locale)}` })
                        : t('loyalty.settings.neverSaved')}
                </p>
                {can(me, 'audit.view') && (
                    <Link to="/staff/activity" className="inline-flex h-8 items-center rounded-sm px-3 t-admin-button-sm text-fg-primary hover:bg-subtle">
                        {t('loyalty.settings.activityLog')}
                    </Link>
                )}
            </div>
        </Card>
    );
}

/**
 * "What the customer sees" (697:59521): the storefront account card and the earn line, Bangla or
 * English, Western digits in both (rule 36). The points are the server's own example for ৳1,950
 * with the saved settings — the admin never computes them.
 */
function CustomerPreview({ settings }: { settings: LoyaltySettings }) {
    const { t } = useI18n();
    const [lang, setLang] = useState<'bn' | 'en'>('bn');
    const other = lang === 'bn' ? 'en' : 'bn';
    const top = settings.tiers[settings.tiers.length - 1] ?? settings.tiers[0];
    const tr = (key: MessageKey, vars?: Record<string, string | number>) => translate(lang, key, vars);
    const points = formatCount(settings.example.points);

    return (
        <Card label={t('loyalty.preview.title')}>
            <CardHeader title={t('loyalty.preview.title')} caption={t('loyalty.preview.caption')} />
            <SegmentedControl
                label={t('loyalty.preview.language')}
                value={lang}
                onChange={setLang}
                options={[
                    { value: 'bn', label: translate('bn', 'loyalty.preview.langName'), lang: 'bn' },
                    { value: 'en', label: translate('en', 'loyalty.preview.langName'), lang: 'en' },
                ]}
                className="self-start"
            />
            <div lang={lang} className={`flex flex-col gap-3 rounded-md bg-subtle p-4 ${lang === 'bn' ? 'lang-bn' : ''}`}>
                <div className="flex flex-col gap-2 rounded-sm-plus border border-line-default bg-surface p-4">
                    <div className="flex items-center gap-2">
                        <span className="t-admin-body-strong text-fg-secondary">{tr('loyalty.preview.myPoints')}</span>
                        <span className="flex-1" />
                        {top && <StatusChip label={tr('loyalty.preview.member', { tier: tierName(top, lang) })} showIcon={false} />}
                    </div>
                    <div className="flex items-baseline gap-1.5">
                        <span className="t-admin-num-lg text-fg-primary">{points}</span>
                        <span className="t-admin-body text-fg-secondary">{tr('loyalty.preview.points')}</span>
                    </div>
                    <p className="t-admin-caption text-fg-secondary">
                        {tr('loyalty.preview.earnedOn')} <Taka amount={settings.example.basis} />
                    </p>
                    <p className="flex items-center gap-2 rounded-xs-plus bg-warning-subtle px-2.5 py-2 t-admin-caption text-fg-primary">
                        <HourglassIcon size={14} aria-hidden className="shrink-0 text-feedback-warning" />
                        {tr('loyalty.preview.spendLater')}
                    </p>
                </div>
                <div className="flex items-center gap-3 rounded-sm-plus border border-line-default bg-surface px-4 py-3">
                    <span className="flex min-w-0 flex-1 flex-col">
                        <span className="t-admin-body-strong text-fg-primary">{tr('loyalty.preview.thisOrder')}</span>
                        <span className="t-admin-caption text-fg-secondary">{tr('loyalty.preview.afterDelivery')}</span>
                    </span>
                    <span className="t-admin-num text-feedback-success">+{points}</span>
                </div>
            </div>
            <div lang={other} className={`flex flex-col gap-1 rounded-sm-plus border border-line-default px-4 py-3 ${other === 'bn' ? 'lang-bn' : ''}`}>
                <span className="t-admin-overline text-fg-tertiary">{t(other === 'en' ? 'loyalty.preview.enLabel' : 'loyalty.preview.bnLabel')}</span>
                <span className="t-admin-body text-fg-primary">{translate(other, 'loyalty.preview.line', { n: points, tier: top ? tierName(top, other) : '' })}</span>
                <span className="t-admin-caption text-fg-secondary">{translate(other, 'loyalty.preview.spendLater')}</span>
            </div>
            <p className="t-admin-caption text-fg-secondary">{t('loyalty.preview.footnote')}</p>
        </Card>
    );
}
