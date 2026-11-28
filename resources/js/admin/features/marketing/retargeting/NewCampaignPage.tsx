import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Link, Navigate, useNavigate, useParams } from 'react-router';
import {
    ArrowRightIcon,
    CalendarCheckIcon,
    CheckIcon,
    CheckSquareIcon,
    CircleDashedIcon,
    InfoIcon,
    LinkIcon,
    LockSimpleIcon,
    MoonIcon,
    PaperPlaneTiltIcon,
    PlugsConnectedIcon,
    ProhibitIcon,
    SquareIcon,
    StorefrontIcon,
} from '@phosphor-icons/react';
import { storeRetargetingCampaignRequestSchema } from '@toymart/api-types/zod';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { can, useMe } from '@/features/auth/api';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { Button, buttonClass } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { SegmentedControl } from '@/components/ui/SegmentedControl';
import { Select } from '@/components/ui/Select';
import { StatusChip } from '@/components/ui/StatusChip';
import { TakaAmount } from '@/components/ui/TakaAmount';
import { useToast } from '@/components/ui/Toast';
import { ApiError } from '@/lib/api';
import { TAKA } from '@/lib/money';
import { useCampaign, useOptions, useOverview, useReach, useSaveCampaign, useScheduleCampaign, useTestSend, type Audience, type Campaign, type CampaignInput, type LastOrder, type Options, type Reach } from './api';
import { audienceLook, audienceName, channelIcon, count, dhakaTime, dhakaWhen, rtCard } from './parts';
import { dhakaDate } from '../parts';

type Channel = 'whatsapp' | 'sms' | 'email' | 'meta';

type Draft = {
    name: string;
    audience: Audience;
    last_order: LastOrder;
    district_id: string;
    min_ltv: string;
    channel: Channel;
    template_key: string;
    coupon_id: string;
    timing: 'trigger' | 'once';
    delay: string;
    send_on: string;
    window: string;
    cap: string;
    stop_on_order: boolean;
    stop_on_reply: boolean;
};

const WINDOWS = ['10:00-20:00', '12:00-18:00', '09:00-21:00'] as const;
const CAPS = ['7', '14', '30'] as const;
const DEFAULT_DELAY: Record<Audience, string> = { lapsed: '180', vip_at_risk: '90', abandoned_cart: '2', birthday: '14', back_in_stock: '1', viewed_not_bought: '1' };

const blank = (): Draft => ({
    name: '',
    audience: 'lapsed',
    last_order: 'any',
    district_id: '',
    min_ltv: '',
    channel: 'sms',
    template_key: '',
    coupon_id: '',
    timing: 'trigger',
    delay: DEFAULT_DELAY.lapsed,
    send_on: dhakaDate(1),
    window: WINDOWS[0],
    cap: '7',
    stop_on_order: true,
    stop_on_reply: true,
});

function fromCampaign(c: Campaign): Draft {
    return {
        name: c.name,
        audience: c.audience,
        last_order: c.filters.last_order ?? 'any',
        district_id: c.filters.district_id === null ? '' : String(c.filters.district_id),
        min_ltv: c.filters.min_lifetime_value ?? '',
        channel: c.channel,
        template_key: c.template_key ?? '',
        coupon_id: c.coupon_id === null ? '' : String(c.coupon_id),
        timing: c.timing,
        delay: c.delay === null ? DEFAULT_DELAY[c.audience] : String(c.delay),
        send_on: c.send_on ?? dhakaDate(1),
        window: `${c.window_from}-${c.window_to}`,
        cap: String(c.frequency_cap_days),
        stop_on_order: c.stop_on_order,
        stop_on_reply: c.stop_on_reply,
    };
}

/** The builder's fields as the API's request body (rule 27 type). Email and Meta never reach it. */
export function toInput(d: Draft, fallbackName: string): CampaignInput {
    const [from = '10:00', to = '20:00'] = d.window.split('-');
    const segment = d.audience === 'lapsed' || d.audience === 'vip_at_risk';
    return {
        name: d.name.trim() === '' ? fallbackName : d.name.trim(),
        audience: d.audience as CampaignInput['audience'],
        filters: {
            last_order: segment ? d.last_order : 'any',
            district_id: segment && d.district_id !== '' ? Number(d.district_id) : null,
            min_lifetime_value: segment && d.min_ltv.trim() !== '' ? d.min_ltv.trim().replace(/,/g, '') : null,
        },
        channel: d.channel === 'whatsapp' ? 'whatsapp' : 'sms',
        template_key: d.template_key === '' ? null : d.template_key,
        coupon_id: d.coupon_id === '' ? null : Number(d.coupon_id),
        utm_campaign: null,
        timing: d.timing,
        delay: d.timing === 'trigger' ? Number(d.delay) : null,
        send_on: d.timing === 'once' ? d.send_on : null,
        window_from: from,
        window_to: to,
        frequency_cap_days: Number(d.cap),
        stop_on_order: d.stop_on_order,
        stop_on_reply: d.stop_on_reply,
    };
}

/** Re-count reach only once the builder has been still for a moment. */
function useDebounced<T>(value: T, ms: number): T {
    const [settled, setSettled] = useState(value);
    useEffect(() => {
        const timer = setTimeout(() => setSettled(value), ms);
        return () => clearTimeout(timer);
    }, [value, ms]);
    return settled;
}

/**
 * New / edit campaign (Figma B · 53 694:59234, nobody-to-reach state B · 54): audience with a
 * server-counted, consent-filtered reach bar; channel and an approved marketing template; the
 * coupon is only named; timing, the store-wide frequency cap, locked quiet hours and stop rules;
 * the Bangla and English preview and "Before you schedule". Save keeps a draft — nothing sends
 * until Schedule (marketing.send_campaigns).
 */
export function NewCampaignPage() {
    const { campaignId } = useParams();
    const id = campaignId !== undefined && /^\d+$/.test(campaignId) ? Number(campaignId) : null;
    const existing = useCampaign(id);
    const { data: me } = useMe();
    const [draft, setDraft] = useState<Draft>(blank);
    const loaded = useRef(false);

    useEffect(() => {
        if (!loaded.current && existing.data) {
            loaded.current = true;
            setDraft(fromCampaign(existing.data));
        }
    }, [existing.data]);

    if (me && !can(me, 'marketing.manage')) return <Navigate to="/marketing/retargeting" replace />;

    return <Builder id={id} draft={draft} setDraft={setDraft} canSend={can(me, 'marketing.send_campaigns')} />;
}

function Builder({ id, draft, setDraft, canSend }: { id: number | null; draft: Draft; setDraft: (fn: (d: Draft) => Draft) => void; canSend: boolean }) {
    const { t } = useI18n();
    const navigate = useNavigate();
    const { notify } = useToast();
    const options = useOptions();
    const overview = useOverview(dhakaDate(-29), dhakaDate(0));
    const save = useSaveCampaign(id);
    const schedule = useScheduleCampaign();
    const [errors, setErrors] = useState<Record<string, string>>({});
    // The preview language is also the test send's language.
    const [lang, setLang] = useState<'bn' | 'en'>('bn');

    const set = <K extends keyof Draft>(key: K, value: Draft[K]) => setDraft((d) => ({ ...d, [key]: value }));
    const fallbackName = audienceName(t, draft.audience);
    const sendable = draft.channel === 'sms' || draft.channel === 'whatsapp';
    const input = useMemo(() => toInput(draft, fallbackName), [draft, fallbackName]);
    const settled = useDebounced(input, 400);
    const reach = useReach(sendable ? settled : null);
    const r = reach.data;
    const quiet = overview.data?.guardrails ?? { quiet_from: '21:00', quiet_to: '09:00', frequency_cap_days: 7, attribution_days: 7 };

    const fieldErrors = (error: unknown): boolean => {
        if (error instanceof ApiError && error.problem.errors) {
            setErrors(Object.fromEntries(error.problem.errors.map((e) => [e.field, e.message])));
            notify(error.problem.errors[0]?.message ?? t('mkt.error'), 'danger');
            return true;
        }
        notify(t('mkt.error'), 'danger');
        return false;
    };

    const validate = (): CampaignInput | null => {
        const parsed = storeRetargetingCampaignRequestSchema.safeParse(input);
        if (!parsed.success) {
            setErrors(Object.fromEntries(parsed.error.issues.map((i) => [i.path.join('.'), i.message])));
            return null;
        }
        setErrors({});
        return input;
    };

    const onSave = () => {
        const body = validate();
        if (!body) return;
        save.mutate(body, {
            onSuccess: () => {
                notify(t('rt.new.saved'));
                void navigate('/marketing/retargeting');
            },
            onError: fieldErrors,
        });
    };

    const onSchedule = () => {
        const body = validate();
        if (!body) return;
        save.mutate(body, {
            onSuccess: (saved) =>
                schedule.mutate(saved.id, {
                    onSuccess: () => {
                        notify(t('rt.new.scheduled'));
                        void navigate('/marketing/retargeting');
                    },
                    onError: (e) => {
                        fieldErrors(e);
                        void navigate(`/marketing/retargeting/${saved.id}`, { replace: true });
                    },
                }),
            onError: fieldErrors,
        });
    };

    const reachable = r?.reachable ?? 0;
    const scheduleOff = !canSend || !sendable || !r || reachable === 0 || r.blocker !== null || save.isPending || schedule.isPending;
    const steps = {
        audience: true,
        channel: sendable && draft.template_key !== '' && r?.blocker === null,
        timing: draft.timing === 'once' ? draft.send_on !== '' : draft.delay !== '',
    };

    return (
        <div className="flex flex-col gap-6">
            <ContentHeader
                title={id === null ? t('rt.new.title') : draft.name || t('rt.new.title')}
                breadcrumb={[{ label: t('mkt.crumb.grow') }, { label: t('mkt.crumb.section'), to: '/marketing/coupons' }, { label: t('rt.crumb'), to: '/marketing/retargeting' }, { label: t('rt.new.crumb') }]}
                subtitle={t('rt.new.subtitle')}
                actions={
                    <>
                        <Link to="/marketing/retargeting" className={buttonClass('ghost')}>
                            {t('rt.new.cancel')}
                        </Link>
                        <Button variant="outline" onClick={onSave} disabled={save.isPending}>
                            {t('rt.new.saveDraft')}
                        </Button>
                        <Button onClick={onSchedule} disabled={scheduleOff} title={canSend ? undefined : t('rt.new.noSendPermission')}>
                            <CalendarCheckIcon size={16} aria-hidden />
                            {t('rt.new.schedule')}
                        </Button>
                    </>
                }
            />

            <Stepper done={steps} />

            <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_400px]">
                <div className="flex min-w-0 flex-col gap-6">
                    <AudienceStep draft={draft} set={set} options={options.data} sizes={overview.data?.audiences} reach={sendable ? r : undefined} counting={reach.isFetching} errors={errors} />
                    <ChannelStep draft={draft} set={set} options={options.data} reach={r} emailTotal={r?.in_audience ?? 0} errors={errors} />
                    <TimingStep draft={draft} set={set} options={options.data} quiet={quiet} errors={errors} />
                    <div className="flex items-start gap-3 rounded-sm-plus border border-feedback-info bg-info-subtle px-4 py-3.5">
                        <InfoIcon size={18} aria-hidden className="mt-0.5 shrink-0 text-feedback-info" />
                        <div className="flex min-w-0 flex-col gap-1">
                            <p className="t-admin-body-strong text-fg-primary">{t('rt.consent.title')}</p>
                            <p className="t-admin-body text-fg-secondary">{t('rt.consent.body')}</p>
                        </div>
                    </div>
                </div>
                <div className="flex min-w-0 flex-col gap-6">
                    <Preview draft={draft} reach={r} lang={lang} onLang={setLang} />
                    <BeforeSchedule draft={draft} set={set} reach={r} input={input} lang={lang} error={errors.name} />
                </div>
            </div>
        </div>
    );
}

function Stepper({ done }: { done: { audience: boolean; channel: boolean; timing: boolean } }) {
    const { t } = useI18n();
    const steps: { key: MessageKey; done: boolean }[] = [
        { key: 'rt.step.audience', done: done.audience },
        { key: 'rt.step.channel', done: done.channel },
        { key: 'rt.step.timing', done: done.timing },
        { key: 'rt.step.review', done: false },
    ];
    const current = steps.findIndex((s) => !s.done);
    return (
        <ol aria-label={t('rt.step.list')} className="flex flex-wrap items-center gap-2 rounded-md border border-line-default bg-surface px-4 py-3 shadow-e1">
            {steps.map((s, i) => {
                const state = s.done ? 'done' : i === current ? 'current' : 'todo';
                return (
                    <li key={s.key} className="flex flex-1 items-center gap-2 last:flex-none" aria-current={state === 'current' ? 'step' : undefined}>
                        <span
                            aria-hidden
                            className={`grid size-5.5 shrink-0 place-items-center rounded-full t-admin-caption-strong ${
                                state === 'todo' ? 'bg-subtle text-fg-secondary' : 'bg-brand text-fg-on-brand'
                            }`}
                        >
                            {state === 'done' ? <CheckIcon size={12} weight="bold" /> : i + 1}
                        </span>
                        <span className={state === 'todo' ? 't-admin-body text-fg-secondary' : 't-admin-body-strong text-fg-primary'}>
                            {state === 'done' ? <span className="sr-only">{t('rt.step.done', { step: t(s.key) })}</span> : null}
                            <span aria-hidden={state === 'done'}>{t(s.key)}</span>
                        </span>
                        {i < steps.length - 1 && <span aria-hidden className={`h-px min-w-6 flex-1 ${state === 'done' ? 'bg-brand' : 'bg-line-default'}`} />}
                    </li>
                );
            })}
        </ol>
    );
}

function StepHeader({ n, title, sub, action }: { n: number; title: string; sub: string; action?: ReactNode }) {
    return (
        <div className="flex items-start gap-3">
            <span aria-hidden className="grid size-7 shrink-0 place-items-center rounded-full bg-brand-subtle t-admin-caption-strong text-fg-brand">
                {n}
            </span>
            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                <h2 className="t-admin-card-title text-fg-primary">{title}</h2>
                <p className="t-admin-caption text-fg-secondary">{sub}</p>
            </div>
            {action}
        </div>
    );
}

/** A Figma radio card: selected = border/brand on bg/brand-subtle; unavailable = dashed on bg/subtle. */
function RadioCard({ name, checked, disabled, onChange, children, trailing }: { name: string; checked: boolean; disabled?: boolean; onChange: () => void; children: ReactNode; trailing?: ReactNode }) {
    return (
        <label
            className={`flex min-w-0 items-center gap-3 rounded-sm-plus border px-3.5 py-3 ${
                disabled ? 'cursor-not-allowed border-dashed border-line-default bg-subtle' : checked ? 'cursor-pointer border-line-brand bg-brand-subtle' : 'cursor-pointer border-line-default bg-surface hover:bg-subtle'
            }`}
        >
            <input type="radio" name={name} checked={checked} disabled={disabled} onChange={onChange} className="size-4.5 shrink-0 accent-brand" />
            {children}
            {trailing}
        </label>
    );
}

type StepProps = { draft: Draft; set: <K extends keyof Draft>(key: K, value: Draft[K]) => void; options: Options | undefined; errors: Record<string, string> };

function AudienceStep({ draft, set, options, sizes, reach, counting, errors }: StepProps & { sizes: { audience: Audience; size: number | null }[] | undefined; reach: Reach | undefined; counting: boolean }) {
    const toSms = () => {
        set('channel', 'sms');
        set('template_key', '');
    };
    const { t, locale } = useI18n();
    const first = useRef<HTMLDivElement>(null);
    const order: Audience[] = ['lapsed', 'abandoned_cart', 'birthday', 'vip_at_risk', 'back_in_stock', 'viewed_not_bought'];
    const available = (a: Audience) => options?.audiences.find((o) => o.audience === a)?.available ?? (a !== 'back_in_stock' && a !== 'viewed_not_bought');
    const size = (a: Audience) => sizes?.find((s) => s.audience === a)?.size ?? null;
    const segment = draft.audience === 'lapsed' || draft.audience === 'vip_at_risk';

    const pick = (a: Audience) => {
        set('audience', a);
        set('delay', DEFAULT_DELAY[a]);
        if (a !== 'lapsed' && a !== 'vip_at_risk') set('timing', 'trigger');
    };

    return (
        <section className={`${rtCard} gap-4`} aria-label={t('rt.step.audience')}>
            <StepHeader
                n={1}
                title={t('rt.step.audience')}
                sub={t('rt.a.sub')}
                action={
                    <Button variant="ghost" size="sm" onClick={() => first.current?.querySelector('input')?.focus()}>
                        {t('rt.a.change')}
                    </Button>
                }
            />
            <div ref={first} role="radiogroup" aria-label={t('rt.step.audience')} className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {order.map((a) => {
                    const { icon: Icon, tile } = audienceLook[a];
                    const on = available(a);
                    const sub = !on
                        ? t('rt.aud.notAvailable')
                        : a === 'abandoned_cart'
                          ? t('rt.a.opt.abandoned_cart')
                          : t(`rt.a.opt.${a}` as MessageKey, { count: count(size(a)) });
                    return (
                        <RadioCard key={a} name="audience" checked={draft.audience === a} disabled={!on} onChange={() => pick(a)}>
                            <span aria-hidden className={`grid size-8 shrink-0 place-items-center rounded-xs-plus ${tile}`}>
                                <Icon size={16} />
                            </span>
                            <span className="flex min-w-0 flex-col">
                                <span className={`t-admin-body-strong ${on ? 'text-fg-primary' : 'text-fg-secondary'}`}>{audienceName(t, a)}</span>
                                <span className="t-admin-caption text-fg-secondary">{sub}</span>
                            </span>
                        </RadioCard>
                    );
                })}
            </div>
            {errors.audience && <p className="t-admin-caption text-feedback-danger">{errors.audience}</p>}

            {segment && (
                <div className="grid gap-4 sm:grid-cols-3">
                    <label className="flex flex-col gap-1.5">
                        <span className="t-admin-body-strong text-fg-primary">{t('rt.f.lastOrder')}</span>
                        <Select value={draft.last_order} onChange={(e) => set('last_order', e.target.value as LastOrder)}>
                            {(['any', '90_180', '180_365', '365_plus'] as const).map((v) => (
                                <option key={v} value={v}>
                                    {t(`rt.f.lastOrder.${v}` as MessageKey)}
                                </option>
                            ))}
                        </Select>
                    </label>
                    <label className="flex flex-col gap-1.5">
                        <span className="t-admin-body-strong text-fg-primary">{t('rt.f.district')}</span>
                        <Select value={draft.district_id} onChange={(e) => set('district_id', e.target.value)}>
                            <option value="">{t('rt.f.districtAll')}</option>
                            {(options?.districts ?? []).map((d) => (
                                <option key={d.id} value={String(d.id)}>
                                    {locale === 'bn' && d.name_bn ? d.name_bn : d.name}
                                </option>
                            ))}
                        </Select>
                    </label>
                    <label className="flex flex-col gap-1.5">
                        <span className="t-admin-body-strong text-fg-primary">{t('rt.f.ltv')}</span>
                        <Input value={draft.min_ltv} inputMode="decimal" prefix={TAKA} onChange={(e) => set('min_ltv', e.target.value)} className="tabular" aria-invalid={errors['filters.min_lifetime_value'] ? true : undefined} />
                    </label>
                </div>
            )}

            {reach && <ReachBox reach={reach} counting={counting} audience={draft.audience} channel={draft.channel} onSms={toSms} />}
        </section>
    );
}

/** The server's reach count: how many receive it, and why the rest do not (consent, opt-out, cap). */
function ReachBox({ reach, counting, audience, channel, onSms }: { reach: Reach; counting: boolean; audience: Audience; channel: Channel; onSms: () => void }) {
    const { t, locale } = useI18n();
    const parts = [
        { key: 'in', n: reach.reachable, bar: 'bg-brand', label: t('rt.reach.optedIn', { count: count(reach.reachable) }) },
        { key: 'nc', n: reach.no_consent, bar: 'bg-line-strong', label: t('rt.reach.noConsent', { count: count(reach.no_consent) }) },
        { key: 'oo', n: reach.opted_out, bar: 'bg-feedback-warning', label: t('rt.reach.optedOut', { count: count(reach.opted_out) }) },
        { key: 'rm', n: reach.recently_messaged, bar: 'bg-fg-secondary', label: t('rt.reach.recent', { count: count(reach.recently_messaged), days: reach.frequency_cap_days }) },
    ];
    const total = Math.max(1, parts.reduce((s, p) => s + p.n, 0));
    const zero = reach.reachable === 0;

    return (
        <>
            <div className="flex flex-col gap-2.5 rounded-sm-plus bg-subtle px-4 py-3.5" aria-live="polite" aria-busy={counting}>
                <div className="flex flex-wrap items-baseline gap-2">
                    <span className="t-admin-num-md tabular text-fg-primary">{count(reach.reachable)}</span>
                    <span className="t-admin-body text-fg-secondary">{t('rt.reach.receive')}</span>
                    <span className="flex-1" />
                    <span className="t-admin-caption text-fg-secondary">{counting ? t('rt.reach.counting') : t('rt.reach.counted', { time: dhakaTime(reach.counted_at, locale) })}</span>
                </div>
                {zero ? (
                    <p className="t-admin-caption text-fg-secondary">
                        {t('rt.reach.zeroDetail', {
                            size: count(reach.in_audience),
                            audience: audienceName(t, audience),
                            noConsent: count(reach.no_consent),
                            channel: t(channel === 'whatsapp' ? 'rt.ch.whatsapp' : 'rt.ch.sms'),
                            optedOut: count(reach.opted_out),
                        })}
                    </p>
                ) : (
                    <>
                        <div className="flex h-2 w-full gap-0.5 overflow-hidden rounded-full" aria-hidden>
                            {parts
                                .filter((p) => p.n > 0)
                                .map((p) => (
                                    <span key={p.key} className={`h-2 rounded-full ${p.bar}`} style={{ flexGrow: p.n / total }} />
                                ))}
                        </div>
                        <ul className="flex flex-wrap gap-x-4 gap-y-1">
                            {parts.map((p) => (
                                <li key={p.key} className="flex items-center gap-1.5 t-admin-caption tabular text-fg-secondary">
                                    <span aria-hidden className={`size-2 rounded-full ${p.bar}`} />
                                    {p.label}
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
            {zero && <NobodyToReach channel={channel} onSms={onSms} />}
        </>
    );
}

/** Figma B · 54 "Nobody can be messaged": schedule stays off until someone can receive it. */
function NobodyToReach({ channel, onSms }: { channel: Channel; onSms: () => void }) {
    const { t } = useI18n();
    return (
        <div className="flex flex-col items-center gap-3 px-2 pt-2 pb-2 text-center">
            <span aria-hidden className="grid size-14 place-items-center rounded-md bg-subtle">
                <ProhibitIcon size={28} />
            </span>
            <p className="t-admin-card-title text-fg-primary">{t('rt.nobody.title')}</p>
            <p className="max-w-md t-admin-body text-fg-secondary">{t('rt.nobody.body')}</p>
            {channel === 'whatsapp' && (
                <Button variant="outline" onClick={onSms}>
                    {t('rt.nobody.sms')}
                </Button>
            )}
        </div>
    );
}


function ChannelStep({ draft, set, options, reach, emailTotal, errors }: StepProps & { reach: Reach | undefined; emailTotal: number }) {
    const { t, locale } = useI18n();
    const templates = (options?.templates ?? []).filter((tp) => tp.channel === draft.channel && tp.is_active);
    const chosen = templates.find((tp) => tp.key === draft.template_key);
    const pickChannel = (c: Channel) => {
        set('channel', c);
        set('template_key', '');
    };
    const WaIcon = channelIcon.whatsapp ?? PaperPlaneTiltIcon;
    const SmsIcon = channelIcon.sms ?? PaperPlaneTiltIcon;
    const MailIcon = channelIcon.email ?? PaperPlaneTiltIcon;
    const MetaIcon = channelIcon.meta ?? PaperPlaneTiltIcon;
    const blocker = reach?.blocker ?? null;

    return (
        <section className={`${rtCard} gap-4`} aria-label={t('rt.step.channel')}>
            <StepHeader n={2} title={t('rt.step.channel')} sub={t('rt.c.sub')} />
            <div role="radiogroup" aria-label={t('rt.step.channel')} className="flex flex-col gap-2">
                <RadioCard name="channel" checked={draft.channel === 'whatsapp'} onChange={() => pickChannel('whatsapp')}>
                    <span aria-hidden className="grid size-8 shrink-0 place-items-center rounded-xs-plus bg-tile-mint">
                        <WaIcon size={16} />
                    </span>
                    <span className="flex min-w-0 flex-col">
                        <span className="t-admin-body-strong text-fg-primary">{t('rt.c.whatsapp')}</span>
                        <span className="t-admin-caption text-fg-secondary">{t('rt.c.whatsappSub')}</span>
                    </span>
                </RadioCard>
                <RadioCard name="channel" checked={draft.channel === 'sms'} onChange={() => pickChannel('sms')}>
                    <span aria-hidden className="grid size-8 shrink-0 place-items-center rounded-xs-plus bg-tile-sky">
                        <SmsIcon size={16} />
                    </span>
                    <span className="flex min-w-0 flex-col">
                        <span className="t-admin-body-strong text-fg-primary">{t('rt.c.sms')}</span>
                        <span className="t-admin-caption text-fg-secondary">{t('rt.c.smsSub')}</span>
                    </span>
                </RadioCard>
                <RadioCard name="channel" checked={false} disabled onChange={() => undefined}>
                    <span aria-hidden className="grid size-8 shrink-0 place-items-center rounded-xs-plus bg-tile-lavender">
                        <MailIcon size={16} />
                    </span>
                    <span className="flex min-w-0 flex-col">
                        <span className="t-admin-body-strong text-fg-secondary">{t('rt.c.email')}</span>
                        <span className="t-admin-caption text-fg-secondary">{t('rt.c.emailSub', { count: count(reach?.with_email ?? 0), total: count(emailTotal) })}</span>
                    </span>
                </RadioCard>
                <RadioCard
                    name="channel"
                    checked={false}
                    disabled
                    onChange={() => undefined}
                    trailing={<span className="ms-auto inline-flex h-5.5 items-center rounded-xs bg-warning-subtle px-2 t-admin-caption-strong text-fg-primary">{t('rt.status.new')}</span>}
                >
                    <span aria-hidden className="grid size-8 shrink-0 place-items-center rounded-xs-plus bg-surface">
                        <MetaIcon size={16} />
                    </span>
                    <span className="flex min-w-0 flex-col">
                        <span className="t-admin-body-strong text-fg-secondary">{t('rt.c.meta')}</span>
                        <span className="t-admin-caption text-fg-secondary">{t('rt.c.metaSub')}</span>
                    </span>
                </RadioCard>
            </div>

            {draft.channel === 'whatsapp' && blocker === 'whatsapp_off' && (
                <div className="flex flex-col items-center gap-3 rounded-sm-plus border border-line-default px-4 py-5 text-center">
                    <span aria-hidden className="grid size-14 place-items-center rounded-md bg-tile-mint">
                        <PlugsConnectedIcon size={28} />
                    </span>
                    <p className="t-admin-card-title text-fg-primary">{t('rt.wa.connectTitle')}</p>
                    <p className="max-w-md t-admin-body text-fg-secondary">{t('rt.wa.connectBody')}</p>
                    <Link to="/integrations/whatsapp" className={buttonClass('outline')}>
                        <ArrowRightIcon size={16} aria-hidden />
                        {t('rt.wa.open')}
                    </Link>
                </div>
            )}

            <div className="grid gap-4 sm:grid-cols-2">
                <div className="flex flex-col gap-1.5">
                    <label htmlFor="rt-template" className="t-admin-body-strong text-fg-primary">
                        {t('rt.c.template')}
                    </label>
                    <Select id="rt-template" value={draft.template_key} onChange={(e) => set('template_key', e.target.value)} aria-invalid={errors.template_key ? true : undefined}>
                        <option value="">{templates.length === 0 ? t('rt.c.templateNone') : t('rt.c.templatePick')}</option>
                        {templates.map((tp) => (
                            <option key={tp.key} value={tp.key}>
                                {t('rt.c.templateOption', { name: (locale === 'bn' ? tp.name_bn : tp.name_en) ?? tp.key })}
                            </option>
                        ))}
                    </Select>
                    {chosen && (
                        <div className="flex flex-wrap gap-1.5">
                            {draft.channel === 'whatsapp' &&
                                (chosen.whatsapp_status === 'approved' ? <StatusChip label={t('rt.c.approved')} tone="success" /> : <StatusChip label={t('rt.c.notApproved')} tone="warning" />)}
                            <StatusChip label={t('rt.c.marketingCategory')} tone="info" />
                        </div>
                    )}
                    {(errors.template_key ?? (blocker && blocker !== 'whatsapp_off' && draft.template_key !== '' ? t(`rt.c.blocker.${blocker}` as MessageKey) : null)) && (
                        <p className="t-admin-caption text-feedback-danger">{errors.template_key ?? t(`rt.c.blocker.${blocker ?? 'template_missing'}` as MessageKey)}</p>
                    )}
                </div>
                <div className="flex flex-col gap-1.5">
                    <label htmlFor="rt-offer" className="t-admin-body-strong text-fg-primary">
                        {t('rt.c.offer')}
                    </label>
                    <Select id="rt-offer" value={draft.coupon_id} onChange={(e) => set('coupon_id', e.target.value)}>
                        <option value="">{t('rt.c.offerNone')}</option>
                        {(options?.coupons ?? []).map((c) => (
                            <option key={c.id} value={String(c.id)}>
                                {t('rt.c.offerOption', { code: c.code })}
                            </option>
                        ))}
                    </Select>
                    <p className="t-admin-caption text-fg-secondary">{errors.coupon_id ?? t('rt.c.offerHint')}</p>
                </div>
            </div>

            {reach && (
                <div className="flex flex-wrap items-center gap-x-5 gap-y-1 rounded-sm bg-subtle px-3 py-2.5">
                    <LinkIcon size={16} aria-hidden className="shrink-0 text-fg-secondary" />
                    <span className="min-w-0 flex-1 truncate t-admin-mono-sm text-fg-primary">{reach.link.replace(/^https?:\/\//, '')}</span>
                    <span className="t-admin-caption text-fg-secondary">{t('rt.c.linkHint')}</span>
                </div>
            )}
        </section>
    );
}

function TimingStep({ draft, set, options, quiet, errors }: StepProps & { quiet: { quiet_from: string; quiet_to: string } }) {
    const { t } = useI18n();
    const allowsOnce = options?.audiences.find((a) => a.audience === draft.audience)?.allows_once ?? (draft.audience === 'lapsed' || draft.audience === 'vip_at_risk');
    const floor = options?.frequency_cap_floor ?? 7;
    const caps = CAPS.filter((c) => Number(c) >= floor);

    return (
        <section className={`${rtCard} gap-4`} aria-label={t('rt.step.timing')}>
            <StepHeader n={3} title={t('rt.step.timing')} sub={t('rt.t.sub')} />
            <SegmentedControl
                label={t('rt.t.timing')}
                value={draft.timing}
                onChange={(v) => set('timing', allowsOnce ? v : 'trigger')}
                options={allowsOnce ? [{ value: 'trigger', label: t('rt.t.trigger') }, { value: 'once', label: t('rt.t.once') }] : [{ value: 'trigger', label: t('rt.t.trigger') }]}
                className="self-start"
            />
            <div className="grid gap-4 sm:grid-cols-3">
                {draft.timing === 'trigger' ? (
                    <label className="flex flex-col gap-1.5">
                        <span className="t-admin-body-strong text-fg-primary">{t('rt.t.delay')}</span>
                        <Input value={draft.delay} inputMode="numeric" suffix={t(`rt.t.unit.${draft.audience}` as MessageKey)} onChange={(e) => set('delay', e.target.value.replace(/\D/g, ''))} className="tabular" />
                        {errors.delay && <span className="t-admin-caption text-feedback-danger">{errors.delay}</span>}
                    </label>
                ) : (
                    <label className="flex flex-col gap-1.5">
                        <span className="t-admin-body-strong text-fg-primary">{t('rt.t.sendOn')}</span>
                        <Input type="date" value={draft.send_on} min={dhakaDate(0)} onChange={(e) => set('send_on', e.target.value)} className="tabular" />
                        {errors.send_on && <span className="t-admin-caption text-feedback-danger">{errors.send_on}</span>}
                    </label>
                )}
                <label className="flex flex-col gap-1.5">
                    <span className="t-admin-body-strong text-fg-primary">{t('rt.t.window')}</span>
                    <Select value={draft.window} onChange={(e) => set('window', e.target.value)}>
                        {WINDOWS.map((w) => {
                            const [from = '', to = ''] = w.split('-');
                            return (
                                <option key={w} value={w}>
                                    {t('rt.t.windowOption', { from, to })}
                                </option>
                            );
                        })}
                    </Select>
                </label>
                <label className="flex flex-col gap-1.5">
                    <span className="t-admin-body-strong text-fg-primary">{t('rt.t.cap')}</span>
                    <Select value={draft.cap} onChange={(e) => set('cap', e.target.value)}>
                        {caps.map((c) => (
                            <option key={c} value={c}>
                                {t('rt.t.capOption', { days: c })}
                            </option>
                        ))}
                    </Select>
                    <span className="t-admin-caption text-fg-secondary">{t('rt.t.capHint')}</span>
                </label>
            </div>
            <div className="flex items-center gap-2.5 rounded-sm bg-subtle px-3 py-2.5">
                <MoonIcon size={16} aria-hidden className="shrink-0 text-fg-secondary" />
                <p className="min-w-0 flex-1 t-admin-caption text-fg-secondary">{t('rt.t.quiet', { from: quiet.quiet_from, to: quiet.quiet_to })}</p>
                <StatusChip label={t('rt.t.locked')} tone="neutral" icon={CircleDashedIcon} />
            </div>
            <fieldset className="flex flex-col gap-2">
                <legend className="t-admin-body-strong text-fg-primary">{t('rt.t.stopTitle')}</legend>
                <div className="flex flex-wrap gap-5 pt-2">
                    <Check checked={draft.stop_on_order} onChange={(v) => set('stop_on_order', v)} label={t('rt.t.stopOrder')} />
                    <Check checked={draft.stop_on_reply} onChange={(v) => set('stop_on_reply', v)} label={t('rt.t.stopReply')} />
                    <Check checked disabled onChange={() => undefined} label={t('rt.t.stopOptOut')} locked={t('rt.t.stopOptOutLocked')} />
                </div>
            </fieldset>
        </section>
    );
}

function Check({ checked, onChange, label, disabled, locked }: { checked: boolean; onChange: (v: boolean) => void; label: string; disabled?: boolean; locked?: string }) {
    const Box = checked ? CheckSquareIcon : SquareIcon;
    return (
        <label className={`flex items-center gap-2 ${disabled ? 'cursor-not-allowed' : 'cursor-pointer'}`}>
            <input type="checkbox" className="sr-only" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} />
            <Box size={18} aria-hidden weight={checked ? 'fill' : 'regular'} className={checked ? 'text-fg-brand' : 'text-fg-secondary'} />
            <span className="t-admin-body text-fg-primary">{label}</span>
            {locked && (
                <span title={locked}>
                    <LockSimpleIcon size={14} aria-hidden className="text-fg-tertiary" />
                    <span className="sr-only">{locked}</span>
                </span>
            )}
        </label>
    );
}

function Preview({ draft, reach, lang, onLang }: { draft: Draft; reach: Reach | undefined; lang: 'bn' | 'en'; onLang: (v: 'bn' | 'en') => void }) {
    const { t, locale } = useI18n();
    const whatsapp = draft.channel === 'whatsapp';
    const time = draft.window.split('-')[0] ?? '10:00';
    const sample = reach?.preview.sample_name ?? { bn: 'রুমানা', en: 'Rumana' };
    const bubble = (lang: 'bn' | 'en') => {
        const body = reach?.preview[lang] ?? null;
        return (
            <div lang={lang} className={`flex flex-col gap-1.5 rounded-md-minus bg-success-subtle px-3.5 pt-3 pb-2.5 ${lang === 'bn' ? 'lang-bn' : ''}`}>
                <p className="t-admin-overline text-fg-tertiary">{t(lang === 'bn' ? 'rt.p.overlineBn' : 'rt.p.overlineEn')}</p>
                <p className={`whitespace-pre-line text-fg-primary ${lang === 'bn' ? 't-admin-bn-chat' : 't-admin-body'}`}>{body ?? t('rt.p.empty')}</p>
                <p className="t-admin-caption tabular text-fg-secondary">{time}</p>
                {whatsapp && body && (
                    <span className="flex items-center justify-center gap-1.5 rounded-sm bg-surface px-3 py-2 t-admin-body-strong text-fg-link">
                        <ArrowRightIcon size={14} aria-hidden />
                        {t(lang === 'bn' ? 'rt.p.ctaBn' : 'rt.p.cta')}
                    </span>
                )}
            </div>
        );
    };
    return (
        <section className={`${rtCard} gap-3.5`} aria-labelledby="rt-preview">
            <div className="flex items-center gap-3">
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <h2 id="rt-preview" className="t-admin-card-title text-fg-primary">
                        {t('rt.p.title')}
                    </h2>
                    <p className="t-admin-caption text-fg-secondary">{t('rt.p.as', { name: locale === 'bn' ? sample.bn : sample.en })}</p>
                </div>
                <SegmentedControl
                    label={t('rt.p.lang')}
                    value={lang}
                    onChange={onLang}
                    options={[
                        { value: 'bn', label: t('rt.p.bn'), lang: 'bn' },
                        { value: 'en', label: t('rt.p.en'), lang: 'en' },
                    ]}
                />
            </div>
            <div className="flex flex-col gap-3 rounded-md bg-subtle px-3.5 py-4">
                <div className="flex items-center gap-2">
                    <span aria-hidden className="grid size-7 place-items-center rounded-full bg-brand text-fg-on-brand">
                        <StorefrontIcon size={14} />
                    </span>
                    <div className="flex min-w-0 flex-col">
                        <span className="t-admin-body-strong text-fg-primary">{t('rt.p.business')}</span>
                        <span className="t-admin-caption text-fg-secondary">{t(whatsapp ? 'rt.p.businessSub' : 'rt.p.smsBusinessSub')}</span>
                    </div>
                </div>
                {lang === 'bn' ? (
                    <>
                        {bubble('bn')}
                        {bubble('en')}
                    </>
                ) : (
                    <>
                        {bubble('en')}
                        {bubble('bn')}
                    </>
                )}
            </div>
            <p className="t-admin-caption text-fg-tertiary">{t('rt.p.note')}</p>
        </section>
    );
}

function BeforeSchedule({ draft, set, reach, input, lang, error }: { draft: Draft; set: StepProps['set']; reach: Reach | undefined; input: CampaignInput; lang: 'bn' | 'en'; error?: string }) {
    const { t, locale } = useI18n();
    const { notify } = useToast();
    const test = useTestSend();
    const [phone, setPhone] = useState('');
    const [open, setOpen] = useState(false);
    const whatsapp = draft.channel === 'whatsapp';

    const send = () =>
        test.mutate(
            { ...input, phone, locale: lang, template_key: input.template_key ?? '' },
            {
                onSuccess: (res) => (res.accepted ? notify(t('rt.test.sent', { phone: res.recipient })) : notify(t('rt.test.failed', { error: res.error ?? '' }), 'danger')),
                onError: (e) => notify(e instanceof ApiError ? (e.problem.errors?.[0]?.message ?? e.problem.title) : t('mkt.error'), 'danger'),
            },
        );

    const row = (label: string, value: ReactNode) => (
        <div className="flex items-start gap-2">
            <span className="t-admin-body text-fg-secondary">{label}</span>
            <span className="flex-1" />
            <span className="t-admin-num tabular text-end text-fg-primary">{value}</span>
        </div>
    );

    return (
        <section className={`${rtCard} gap-3`} aria-labelledby="rt-review">
            <div className="flex items-center gap-2">
                <h2 id="rt-review" className="t-admin-card-title text-fg-primary">
                    {t('rt.r.title')}
                </h2>
                <span className="flex-1" />
                <StatusChip label={t('rt.r.chip')} showIcon={false} />
            </div>
            <label className="flex flex-col gap-1.5">
                <span className="t-admin-body-strong text-fg-primary">{t('rt.r.name')}</span>
                <Input value={draft.name} maxLength={120} placeholder={audienceName(t, draft.audience)} onChange={(e) => set('name', e.target.value)} aria-invalid={error ? true : undefined} />
                {error && <span className="t-admin-caption text-feedback-danger">{error}</span>}
            </label>
            {row(t('rt.r.recipients'), count(reach?.reachable))}
            {row(t('rt.r.firstSend'), reach ? (reach.first_send_at ? dhakaWhen(reach.first_send_at, locale) : t('rt.r.firstSendNone')) : '—')}
            {row(t('rt.r.cost'), reach?.estimated_cost ? <TakaAmount amount={reach.estimated_cost} places="fixed" /> : reach && !reach.rate_confirmed ? t('rt.r.costUnconfirmed') : '—')}
            <p className="t-admin-caption text-fg-tertiary">{t('rt.r.note')}</p>
            {open ? (
                <div className="flex items-end gap-2">
                    <label className="flex min-w-0 flex-1 flex-col gap-1.5">
                        <span className="t-admin-caption-strong text-fg-primary">{t('rt.test.phone')}</span>
                        <Input value={phone} inputMode="tel" autoComplete="tel" onChange={(e) => setPhone(e.target.value)} className="tabular" />
                    </label>
                    <Button variant="outline" onClick={send} disabled={phone.trim() === '' || draft.template_key === '' || test.isPending}>
                        {t('rt.test.send')}
                    </Button>
                </div>
            ) : (
                <Button variant="outline" className="w-full" onClick={() => setOpen(true)} disabled={draft.template_key === ''}>
                    <PaperPlaneTiltIcon size={16} aria-hidden />
                    {t(whatsapp ? 'rt.test.whatsapp' : 'rt.test.sms')}
                </Button>
            )}
        </section>
    );
}

