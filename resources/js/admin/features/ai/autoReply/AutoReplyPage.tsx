import { useEffect, useId, useState, type ComponentType, type FormEvent, type ReactNode } from 'react';
import { Link } from 'react-router';
import {
    BooksIcon,
    CheckCircleIcon,
    ClockCounterClockwiseIcon,
    HeadsetIcon,
    MinusCircleIcon,
    NotePencilIcon,
    PackageIcon,
    RobotIcon,
    TruckIcon,
    WarningIcon,
    type IconProps,
} from '@phosphor-icons/react';
import { updateInboxAutoReplyRequestSchema } from '@toymart/api-types/zod';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { can, useMe } from '@/lib/auth';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { QueryError } from '@/components/ui/QueryError';
import { Select } from '@/components/ui/Select';
import { useToast } from '@/components/ui/Toast';
import { Note, UnsavedChangesGuard, useSavedFlash } from '@/features/storeSettings/parts';
import { Switch } from '@/components/ui/Switch';
import { AiErrorNotice } from '@/features/ai/AiNotice';
import { AiTabs } from '@/features/ai/AiTabs';
import { dhakaTime, langProps } from '@/features/inbox/parts';
import { KnowledgeCard } from './KnowledgeCard';
import { useAutoReplySettings, useAutoReplyTest, useSaveAutoReply, type AutoReplyInput, type AutoReplySettings, type AutoReplyTest } from './api';
import { problemFieldErrors } from '@/lib/forms';

const FORM_ID = 'auto-reply-form';
const card = 'flex min-w-0 flex-col gap-4 rounded-lg border border-line-default bg-surface p-5 shadow-e1';
const SKILLS = ['orders', 'delivery', 'products', 'returns'] as const;
const RESUME_HOURS = [1, 2, 4, 6, 8, 12, 24, 48, 72];
const CONFIDENCE = [50, 55, 60, 65, 70, 75, 80, 85, 90, 95];

type Skill = (typeof SKILLS)[number];
type Draft = {
    enabled: boolean;
    channels: { whatsapp: boolean; messenger: boolean; live_chat: boolean; instagram: boolean };
    skills: Record<Skill, boolean>;
    tone: string;
    language: string;
    resume_hours: string;
    confidence: string;
    order_facts: boolean;
    hours: boolean;
    open: string;
    close: string;
    custom_instructions: string;
};

const toDraft = (s: AutoReplySettings): Draft => ({
    enabled: s.enabled,
    channels: { ...s.channels },
    skills: { ...s.skills },
    tone: s.tone,
    language: s.language,
    resume_hours: String(s.resume_hours),
    confidence: String(s.confidence),
    order_facts: s.order_facts,
    hours: s.office_hours !== null,
    open: s.office_hours?.open ?? '10:00',
    close: s.office_hours?.close ?? '20:00',
    custom_instructions: s.custom_instructions,
});

const toInput = (d: Draft): AutoReplyInput => ({
    enabled: d.enabled,
    channels: d.channels,
    skills: d.skills,
    tone: d.tone as AutoReplyInput['tone'],
    language: d.language as AutoReplyInput['language'],
    resume_hours: Number(d.resume_hours),
    confidence: Number(d.confidence),
    order_facts: d.order_facts,
    office_hours: d.hours ? { open: d.open, close: d.close } : null,
    custom_instructions: d.custom_instructions.trim() === '' ? null : d.custom_instructions,
});

/** "8 sec", "14 min", "2 h" — display of a server figure (Western digits, rule 36). */
function useDuration() {
    const { t } = useI18n();
    return (seconds: number | null): string => {
        if (seconds === null) return '—';
        if (seconds < 60) return t('autoReply.dur.sec', { n: seconds });
        if (seconds < 3600) return t('autoReply.dur.min', { n: Math.round(seconds / 60) });
        return t('autoReply.dur.h', { n: Math.round(seconds / 3600) });
    };
}

/**
 * Integrations › AI › Auto-reply (Figma B · 45 678:53072, docs/_design/09-inbox-ai-auto-reply.md).
 * Four 7-day figures, then Channels, What it may answer, Knowledge sources, Hand over to a human,
 * Custom instructions — and the Test console on the right (a dry run, never sends). Read with
 * settings.view, changed with settings.manage_integrations (the server says which through `can`).
 */
export function AutoReplyPage() {
    const { t } = useI18n();
    const { data: me } = useMe();
    const allowed = can(me, 'settings.view');
    const settings = useAutoReplySettings(allowed);

    if (me && !allowed) return <p className="t-admin-body text-fg-secondary">{t('error.forbidden')}</p>;

    const header = (actions?: ReactNode) => (
        <ContentHeader
            breadcrumb={[
                { label: t('aiSettings.crumb.integrations'), to: '/integrations' },
                { label: t('aiSettings.crumb.ai'), to: '/integrations/ai' },
                { label: t('autoReply.crumb') },
            ]}
            title={t('autoReply.title')}
            subtitle={t('autoReply.subtitle')}
            actions={actions}
        />
    );

    if (settings.isError) {
        return (
            <section className="flex flex-col gap-6">
                {header()}
                <QueryError error={settings.error} onRetry={() => void settings.refetch()} />
            </section>
        );
    }
    if (!settings.data) {
        return (
            <section className="flex flex-col gap-6">
                {header()}
                <p aria-busy="true" className="t-admin-body text-fg-tertiary">
                    {t('common.loading')}
                </p>
            </section>
        );
    }

    return <AutoReplyForm data={settings.data} header={header} />;
}

function AutoReplyForm({ data, header }: { data: AutoReplySettings; header: (actions?: ReactNode) => ReactNode }) {
    const { t } = useI18n();
    const { notify } = useToast();
    const save = useSaveAutoReply();
    const editable = data.can.update;
    const savedBody = JSON.stringify(toInput(toDraft(data)));
    const [draft, setDraft] = useState<Draft>(() => toDraft(data));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [justSaved, flashSaved] = useSavedFlash();

    // eslint-disable-next-line react-hooks/exhaustive-deps -- reset the draft only when the saved data changes
    useEffect(() => setDraft(toDraft(data)), [savedBody]);

    const dirty = editable && JSON.stringify(toInput(draft)) !== savedBody;
    const set = (patch: Partial<Draft>) => setDraft((d) => ({ ...d, ...patch }));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!editable || !dirty) return;
        const input = toInput(draft);
        const parsed = updateInboxAutoReplyRequestSchema.safeParse(input);
        if (!parsed.success) {
            const next: Record<string, string> = {};
            for (const issue of parsed.error.issues) next[issue.path.map(String).join('.')] ??= issue.message;
            setErrors(next);
            return;
        }
        setErrors({});
        save.mutate(input, {
            onSuccess: () => flashSaved(),
            onError: (error) => {
                const fields = problemFieldErrors(error);
                if (fields) setErrors(fields);
                else notify(t('autoReply.saveFailed'), 'danger');
            },
        });
    };

    const actions = (
        <>
            {justSaved && !dirty && (
                <p role="status" className="flex items-center gap-1.5 t-admin-body text-fg-primary">
                    <CheckCircleIcon size={16} aria-hidden className="text-feedback-success" />
                    {t('autoReply.saved')}
                </p>
            )}
            {dirty && (
                <Button variant="ghost" disabled={save.isPending} onClick={() => setDraft(toDraft(data))}>
                    {t('autoReply.discard')}
                </Button>
            )}
            <Link to="/inbox" className="inline-flex h-9 items-center gap-2 rounded-sm border border-line-default bg-surface px-3.5 t-admin-button text-fg-primary hover:bg-subtle">
                <ClockCounterClockwiseIcon size={16} aria-hidden />
                {t('autoReply.log')}
            </Link>
            {editable && (
                <Button type="submit" form={FORM_ID} disabled={!dirty || save.isPending}>
                    {save.isPending ? t('autoReply.saving') : t('autoReply.save')}
                </Button>
            )}
        </>
    );

    return (
        <section className="flex flex-col gap-6">
            {header(actions)}
            <AiTabs />
            {editable && <UnsavedChangesGuard when={dirty} />}
            {!editable && <Note>{t('autoReply.readOnly')}</Note>}
            {!data.provider_connected && (
                <p role="status" className="flex items-start gap-2 rounded-sm bg-warning-subtle px-3.5 py-3 t-admin-caption text-fg-primary">
                    <WarningIcon size={16} aria-hidden className="mt-px shrink-0 text-feedback-warning" />
                    {t('autoReply.noProvider')}
                </p>
            )}

            <Stats data={data} />

            <form id={FORM_ID} onSubmit={submit} noValidate className="grid min-w-0 items-start gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
                <fieldset disabled={!editable} className="flex min-w-0 flex-col gap-6">
                    <ChannelsCard draft={draft} set={set} editable={editable} />
                    <SkillsCard draft={draft} set={set} editable={editable} />
                    <SourcesCard data={data} instructions={draft.custom_instructions} />
                    <KnowledgeCard editable={editable} />
                    <HandoverCard draft={draft} set={set} errors={errors} />
                    <InstructionsCard draft={draft} set={set} error={errors.custom_instructions} />
                </fieldset>
                <div className="flex min-w-0 flex-col gap-6 xl:sticky xl:top-4">{editable ? <TestConsole /> : null}</div>
            </form>
        </section>
    );
}

/** Figma: four stat cards — overline label, big figure, caption. All figures come from the server. */
function Stats({ data }: { data: AutoReplySettings }) {
    const { t } = useI18n();
    const duration = useDuration();
    const { stats } = data;
    // Display only: a share of two server counts.
    const share = stats.conversations > 0 ? Math.round((stats.replied / stats.conversations) * 100) : null;
    const reasons = Object.entries(stats.reasons)
        .sort((a, b) => b[1] - a[1])
        .slice(0, 3)
        .map(([code]) => t(`inbox.handover.${code}` as MessageKey));

    return (
        <dl className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label={t('autoReply.stats.replied')}
                value={String(stats.replied)}
                caption={share === null ? t('autoReply.stats.noChats') : t('autoReply.stats.ofChats', { n: stats.conversations, pct: share })}
            />
            <StatCard label={t('autoReply.stats.handedOver')} value={String(stats.handed_over)} caption={reasons.length ? reasons.join(', ') : t('autoReply.stats.noHandovers')} />
            <StatCard
                label={t('autoReply.stats.firstReply')}
                value={duration(stats.median_first_reply_seconds.ai)}
                caption={t('autoReply.stats.humans', { time: duration(stats.median_first_reply_seconds.humans) })}
            />
            <StatCard label={t('autoReply.stats.csat')} value={t('autoReply.stats.csatNone')} caption={t('autoReply.stats.csatHint')} />
        </dl>
    );
}

function StatCard({ label, value, caption }: { label: string; value: string; caption: string }) {
    return (
        <div className="flex min-w-0 flex-col gap-1.5 rounded-lg border border-line-default bg-surface p-4 shadow-e1">
            <dt className="t-admin-overline text-fg-secondary">{label}</dt>
            <dd className="truncate t-admin-num-lg tabular text-fg-primary">{value}</dd>
            <dd className="truncate t-admin-caption text-fg-secondary">{caption}</dd>
        </div>
    );
}

function CardTitle({ id, title, subtitle }: { id: string; title: string; subtitle?: string }) {
    return (
        <div className="flex flex-col gap-1">
            <h2 id={id} className="t-admin-section text-fg-primary">
                {title}
            </h2>
            {subtitle && <p className="t-admin-caption text-fg-secondary">{subtitle}</p>}
        </div>
    );
}

/** A label + caption row with its switch on the right (Figma toggles). `off` rows are dimmed and locked. */
function ToggleRow({ label, hint, checked, onChange, disabled, dim = false }: { label: string; hint: string; checked: boolean; onChange?: (v: boolean) => void; disabled?: boolean; dim?: boolean }) {
    return (
        <li className="flex items-center gap-3 py-2.5 first:pt-0 last:pb-0">
            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                <span className={`t-admin-body-strong ${dim ? 'text-fg-tertiary' : 'text-fg-primary'}`}>{label}</span>
                <span className={`t-admin-caption ${dim ? 'text-fg-tertiary' : 'text-fg-secondary'}`}>{hint}</span>
            </div>
            <Switch checked={checked} label={label} disabled={disabled || dim} onChange={onChange} />
        </li>
    );
}

type CardProps = { draft: Draft; set: (patch: Partial<Draft>) => void; editable: boolean };

function ChannelsCard({ draft, set, editable }: CardProps) {
    const { t } = useI18n();
    const id = useId();
    return (
        <section aria-labelledby={id} className={card}>
            <div className="flex items-start gap-3">
                <div className="min-w-0 flex-1">
                    <CardTitle id={id} title={t('autoReply.channels')} subtitle={t('autoReply.enabledHint')} />
                </div>
                <span className="flex items-center gap-2 t-admin-caption-strong text-fg-primary">
                    {t(draft.enabled ? 'autoReply.on' : 'autoReply.off')}
                    <Switch checked={draft.enabled} label={t('autoReply.enabled')} disabled={!editable} onChange={(enabled) => set({ enabled })} />
                </span>
            </div>
            <ul className="flex flex-col">
                <ToggleRow
                    label={t('autoReply.channel.whatsapp')}
                    hint={t('autoReply.channel.whatsappHint')}
                    checked={draft.channels.whatsapp}
                    disabled={!editable || !draft.enabled}
                    onChange={(v) => set({ channels: { ...draft.channels, whatsapp: v } })}
                />
                <ToggleRow
                    label={t('autoReply.channel.messenger')}
                    hint={t('autoReply.channel.messengerHint')}
                    checked={draft.channels.messenger}
                    disabled={!editable || !draft.enabled}
                    onChange={(v) => set({ channels: { ...draft.channels, messenger: v } })}
                />
                <ToggleRow
                    label={t('autoReply.channel.liveChat')}
                    hint={t('autoReply.channel.liveChatHint')}
                    checked={draft.channels.live_chat}
                    disabled={!editable || !draft.enabled}
                    onChange={(v) => set({ channels: { ...draft.channels, live_chat: v } })}
                />
                <ToggleRow
                    label={t('autoReply.channel.instagram')}
                    hint={t('inboxInstagram.toggleHint')}
                    checked={draft.channels.instagram}
                    disabled={!editable || !draft.enabled}
                    onChange={(v) => set({ channels: { ...draft.channels, instagram: v } })}
                />
            </ul>
        </section>
    );
}

function SkillsCard({ draft, set, editable }: CardProps) {
    const { t } = useI18n();
    const id = useId();
    const skill = (key: Skill) => (
        <ToggleRow
            key={key}
            label={t(`autoReply.skill.${key}`)}
            hint={t(`autoReply.skill.${key}Hint`)}
            checked={draft.skills[key]}
            disabled={!editable}
            onChange={(v) => set({ skills: { ...draft.skills, [key]: v } })}
        />
    );
    return (
        <section aria-labelledby={id} className={card}>
            <CardTitle id={id} title={t('autoReply.skills.title')} subtitle={t('autoReply.skills.subtitle')} />
            <ul className="flex flex-col">
                {skill('orders')}
                {draft.skills.orders && (
                    <li className="ml-4 border-l-2 border-line-default pl-3">
                        <ul>
                            <ToggleRow label={t('autoReply.orderFacts')} hint={t('autoReply.orderFactsHint')} checked={draft.order_facts} disabled={!editable} onChange={(order_facts) => set({ order_facts })} />
                        </ul>
                    </li>
                )}
                {skill('delivery')}
                {skill('products')}
                <ToggleRow label={t('autoReply.skill.recommendations')} hint={t('autoReply.channel.notYet')} checked={false} dim />
                {skill('returns')}
                <ToggleRow label={t('autoReply.skill.refunds')} hint={t('autoReply.skill.refundsHint')} checked={false} dim />
            </ul>
        </section>
    );
}

function SourcesCard({ data, instructions }: { data: AutoReplySettings; instructions: string }) {
    const { t } = useI18n();
    const id = useId();
    const rows: { icon: ComponentType<IconProps>; title: string; hint: string; state: 'ok' | 'missing' | 'off' }[] = [
        { icon: PackageIcon, title: t('autoReply.source.catalogue'), hint: t('autoReply.source.catalogueHint', { n: data.sources.products }), state: data.sources.products > 0 ? 'ok' : 'missing' },
        {
            icon: TruckIcon,
            title: t('autoReply.source.rates'),
            hint: data.sources.rate_card ? t('autoReply.source.ratesHint', { courier: data.sources.rate_card }) : t('autoReply.source.ratesMissing'),
            state: data.sources.rate_card ? 'ok' : 'missing',
        },
        { icon: BooksIcon, title: t('autoReply.kb.title'), hint: data.sources.knowledge > 0 ? t('autoReply.source.kbHint', { n: data.sources.knowledge }) : t('autoReply.source.kbMissing'), state: data.sources.knowledge > 0 ? 'ok' : 'missing' },
        { icon: NotePencilIcon, title: t('autoReply.instructions.title'), hint: instructions.trim() ? t('autoReply.source.notesHint', { n: instructions.length }) : t('autoReply.source.notesMissing'), state: instructions.trim() ? 'ok' : 'missing' },
    ];
    return (
        <section aria-labelledby={id} className={card}>
            <CardTitle id={id} title={t('autoReply.source.title')} />
            <ul className="flex flex-col gap-3">
                {rows.map(({ icon: Icon, title, hint, state }) => (
                    <li key={title} className={`flex items-center gap-3 rounded-md bg-subtle px-4 py-3 ${state === 'off' ? 'opacity-70' : ''}`}>
                        <Icon size={18} aria-hidden className="shrink-0 text-fg-secondary" />
                        <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span className="t-admin-body-strong text-fg-primary">{title}</span>
                            <span className="t-admin-caption text-fg-secondary">{hint}</span>
                        </div>
                        {state === 'ok' && <CheckCircleIcon size={18} aria-label={t('autoReply.source.ok')} className="shrink-0 text-feedback-success" />}
                        {state === 'missing' && <WarningIcon size={18} aria-label={t('autoReply.source.missing')} className="shrink-0 text-feedback-warning" />}
                        {state === 'off' && <MinusCircleIcon size={18} aria-label={t('autoReply.source.off')} className="shrink-0 text-fg-tertiary" />}
                    </li>
                ))}
            </ul>
        </section>
    );
}

function HandoverCard({ draft, set, errors }: { draft: Draft; set: (patch: Partial<Draft>) => void; errors: Record<string, string> }) {
    const { t } = useI18n();
    const id = useId();
    const triggers = [
        t('autoReply.trigger.confidence', { n: draft.confidence }),
        t('autoReply.trigger.person'),
        t('autoReply.trigger.angry'),
        t('autoReply.trigger.refund'),
        t('autoReply.trigger.repeat'),
        t('autoReply.trigger.photo'),
    ];
    const select = (label: string, value: string, onChange: (v: string) => void, options: [string, string][]) => (
        <Field label={label}>
            {(f) => (
                <Select id={f.id} aria-describedby={f.describedBy} value={value} onChange={(e) => onChange(e.target.value)}>
                    {options.map(([v, l]) => (
                        <option key={v} value={v}>
                            {l}
                        </option>
                    ))}
                </Select>
            )}
        </Field>
    );

    return (
        <section aria-labelledby={id} className={card}>
            <CardTitle id={id} title={t('autoReply.handover.title')} />
            <ul aria-label={t('autoReply.handover.triggers')} className="flex flex-wrap gap-2">
                {triggers.map((label) => (
                    <li key={label} className="inline-flex h-6 items-center gap-1 rounded-xs border border-line-default bg-tile-peach px-2 t-admin-caption-strong text-fg-primary">
                        <HeadsetIcon size={13} weight="fill" aria-hidden className="text-feedback-warning" />
                        {label}
                    </li>
                ))}
            </ul>
            <div className="grid gap-4 md:grid-cols-3">
                {select(t('autoReply.tone'), draft.tone, (tone) => set({ tone }), [
                    ['friendly', t('autoReply.tone.friendly')],
                    ['formal', t('autoReply.tone.formal')],
                ])}
                {select(t('autoReply.language'), draft.language, (language) => set({ language }), [
                    ['customer', t('autoReply.language.customer')],
                    ['bn', t('autoReply.language.bn')],
                    ['en', t('autoReply.language.en')],
                ])}
                {select(t('autoReply.hours.title'), draft.hours ? 'set' : 'always', (v) => set({ hours: v === 'set' }), [
                    ['always', t('autoReply.hours.always')],
                    ['set', draft.hours ? t('autoReply.hours.range', { open: draft.open, close: draft.close }) : t('autoReply.hours.set')],
                ])}
                {select(t('autoReply.resumeHours'), draft.resume_hours, (resume_hours) => set({ resume_hours }), RESUME_HOURS.map((h) => [String(h), t('autoReply.resumeOption', { n: h })]))}
                {select(t('autoReply.confidence'), draft.confidence, (confidence) => set({ confidence }), CONFIDENCE.map((c) => [String(c), `${c}%`]))}
                {draft.hours && (
                    <div className="grid grid-cols-2 gap-2">
                        <Field label={t('autoReply.hours.open')} error={errors['office_hours.open']}>
                            {(f) => <Input id={f.id} aria-describedby={f.describedBy} aria-invalid={f.invalid || undefined} type="time" value={draft.open} onChange={(e) => set({ open: e.target.value })} />}
                        </Field>
                        <Field label={t('autoReply.hours.close')} error={errors['office_hours.close']}>
                            {(f) => <Input id={f.id} aria-describedby={f.describedBy} aria-invalid={f.invalid || undefined} type="time" value={draft.close} onChange={(e) => set({ close: e.target.value })} />}
                        </Field>
                    </div>
                )}
            </div>
            {(errors.resume_hours || errors.confidence) && <p className="t-admin-caption text-feedback-danger">{errors.resume_hours ?? errors.confidence}</p>}
            <p className="t-admin-caption text-fg-secondary">{t('autoReply.handover.note')}</p>
        </section>
    );
}

function InstructionsCard({ draft, set, error }: { draft: Draft; set: (patch: Partial<Draft>) => void; error?: string }) {
    const { t } = useI18n();
    const id = useId();
    return (
        <section aria-labelledby={id} className={card}>
            <CardTitle id={id} title={t('autoReply.instructions.title')} subtitle={t('autoReply.instructions.subtitle')} />
            <textarea
                aria-labelledby={id}
                rows={4}
                maxLength={2000}
                value={draft.custom_instructions}
                onChange={(e) => set({ custom_instructions: e.target.value })}
                placeholder={t('autoReply.instructions.placeholder')}
                className="lang-bn min-h-28 w-full resize-y rounded-md border-2 border-line-brand bg-surface px-3 py-2.5 t-admin-body text-fg-primary outline-none placeholder:text-fg-tertiary focus:border-line-focus disabled:border-line-default disabled:bg-disabled"
            />
            <p className="flex justify-between gap-2 t-admin-caption text-fg-secondary">
                <span className="tabular">{t('autoReply.instructions.count', { n: draft.custom_instructions.length })}</span>
                {error && <span className="text-feedback-danger">{error}</span>}
            </p>
        </section>
    );
}

type Exchange = { id: number; message: string; at: string; result: AutoReplyTest };

/**
 * Figma B · 45 test console: a chat — the test message as a customer bubble, the AI's answer (or
 * its handover) and "Why this answer". A dry run: nothing is sent. Not a <form> of its own (it sits
 * beside the settings form), so Enter sends the test and never saves the settings.
 */
function TestConsole() {
    const { t, locale } = useI18n();
    const id = useId();
    const [message, setMessage] = useState('');
    const [log, setLog] = useState<Exchange[]>([]);
    const run = useAutoReplyTest();
    const last = log[log.length - 1];

    const go = () => {
        const text = message.trim();
        if (!text || run.isPending) return;
        run.mutate(
            { message: text },
            {
                onSuccess: (result) => {
                    setLog((l) => [...l.slice(-2), { id: Date.now(), message: text, at: new Date().toISOString(), result }]);
                    setMessage('');
                },
            },
        );
    };

    return (
        <section aria-labelledby={id} className={card}>
            <CardTitle id={id} title={t('autoReply.test.title')} subtitle={t('autoReply.test.dryRun')} />
            {log.length > 0 && (
                <ol role="log" className="flex flex-col gap-3">
                    {log.map((x) => (
                        <li key={x.id} className="flex flex-col gap-3">
                            <div className="flex flex-col items-start gap-1">
                                <p lang={langProps(x.message).lang} className={`max-w-[85%] rounded-md border border-line-default bg-surface px-3 py-2 t-admin-body text-fg-primary ${langProps(x.message).className}`}>
                                    {x.message}
                                </p>
                                <span className="t-admin-caption text-fg-tertiary tabular">{t('autoReply.test.customer', { time: dhakaTime(x.at, locale) })}</span>
                            </div>
                            {x.result.reply !== null ? (
                                <div className="flex flex-col items-end gap-1">
                                    <div className="max-w-[90%] rounded-md border border-line-brand bg-brand-subtle px-3 py-2">
                                        <p className="mb-1 flex items-center gap-1 t-admin-overline text-fg-brand">
                                            <RobotIcon size={12} weight="fill" aria-hidden />
                                            {t('autoReply.test.assistant')}
                                        </p>
                                        <p lang={langProps(x.result.reply).lang} className={`t-admin-body whitespace-pre-wrap text-fg-primary ${langProps(x.result.reply).className}`}>
                                            {x.result.reply}
                                        </p>
                                    </div>
                                    <span className="t-admin-caption text-fg-tertiary tabular">
                                        {t('autoReply.test.meta', { n: x.result.confidence, time: dhakaTime(x.at, locale) })}
                                    </span>
                                </div>
                            ) : (
                                <p className="flex items-start gap-1.5 self-end rounded-md bg-warning-subtle px-3 py-2 t-admin-caption text-fg-primary">
                                    <HeadsetIcon size={14} aria-hidden className="mt-px shrink-0 text-feedback-warning" />
                                    {t('autoReply.test.wouldHandOver', { reason: t(`inbox.handover.${x.result.handover_reason ?? 'other'}` as MessageKey) })}
                                </p>
                            )}
                        </li>
                    ))}
                </ol>
            )}
            <div className="flex flex-col gap-2">
                <textarea
                    aria-label={t('autoReply.test.label')}
                    rows={2}
                    maxLength={1000}
                    value={message}
                    onChange={(e) => setMessage(e.target.value)}
                    onKeyDown={(e) => {
                        if (e.key === 'Enter' && !e.shiftKey) {
                            e.preventDefault();
                            go();
                        }
                    }}
                    placeholder={t('autoReply.test.placeholder')}
                    className="lang-bn w-full resize-none rounded-md border-2 border-line-brand bg-surface px-3 py-2 t-admin-body text-fg-primary outline-none placeholder:text-fg-tertiary focus:border-line-focus"
                />
                <div className="flex items-center justify-between gap-2">
                    <span className="t-admin-caption text-fg-tertiary">{t('autoReply.test.enterHint')}</span>
                    <Button type="button" size="sm" variant="outline" disabled={!message.trim() || run.isPending} onClick={go}>
                        {run.isPending ? t('autoReply.test.running') : t('autoReply.test.run')}
                    </Button>
                </div>
            </div>
            {run.isError && <AiErrorNotice error={run.error} onRetry={go} />}
            {last && last.result.used.length > 0 && (
                <div className="flex flex-col gap-1.5 rounded-md bg-subtle px-3 py-2.5">
                    <span className="t-admin-overline text-fg-secondary">{t('autoReply.test.used')}</span>
                    <ul className="flex flex-col gap-0.5">
                        {last.result.used.map((u) => (
                            <li key={u} lang={langProps(u).lang} className={`t-admin-caption text-fg-primary ${langProps(u).className}`}>
                                {u}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </section>
    );
}
