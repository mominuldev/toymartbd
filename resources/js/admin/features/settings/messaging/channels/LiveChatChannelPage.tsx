import { useEffect, useId, useState, type FormEvent, type ReactNode } from 'react';
import { Link } from 'react-router';
import { ChatCircleIcon, ChatsCircleIcon, CheckCircleIcon, GlobeIcon, InfoIcon, LockSimpleIcon, PaperPlaneRightIcon, RobotIcon, WarningIcon, XIcon } from '@phosphor-icons/react';
import { updateLiveChatSettingsRequestSchema } from '@toymart/api-types/zod';
import { translate, useI18n, useCatalog } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { can, useMe } from '@/lib/auth';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { Button, buttonClass } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { QueryError } from '@/components/ui/QueryError';
import { SegmentedControl } from '@/components/ui/SegmentedControl';
import { StatusChip } from '@/components/ui/StatusChip';
import { useToast } from '@/components/ui/Toast';
import { Note, UnsavedChangesGuard, useSavedFlash } from '@/features/storeSettings/parts';
import { Switch } from '@/components/ui/Switch';
import { useLiveChatSettings, useSaveLiveChatSettings, type LiveChatSettings, type LiveChatSettingsInput } from './liveChatApi';
import { problemFieldErrors } from '@/lib/forms';

const FORM_ID = 'live-chat-form';
const card = 'flex min-w-0 flex-col gap-4 rounded-lg border border-line-default bg-surface p-5 shadow-e1';
const MAX_TEXT = 300;
const MAX_TEAM = 60;
const MAX_DOMAINS = 10;
/** The server's check (LiveChatSettings::validDomain) — a host, optional port, no scheme or path. */
const DOMAIN = /^(localhost|([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63})(:\d{1,5})?$/;
const QUICK = ['order_status', 'delivery_charge', 'stock'] as const;

type Pair = { bn: string; en: string };
type Quick = (typeof QUICK)[number];
type Draft = {
    enabled: boolean;
    greeting: Pair;
    team_name: Pair;
    show_staff_names: boolean;
    quick_questions: Record<Quick, boolean>;
    ask_identity: 'off' | 'optional';
    hours: boolean;
    open: string;
    close: string;
    offline_message: Pair;
    allowed_domains: string[];
    hide_on_checkout: boolean;
    ai_enabled: boolean;
};

const toDraft = (s: LiveChatSettings): Draft => ({
    enabled: s.enabled,
    greeting: { ...s.greeting },
    team_name: { ...s.team_name },
    show_staff_names: s.show_staff_names,
    quick_questions: { order_status: s.quick_questions.order_status, delivery_charge: s.quick_questions.delivery_charge, stock: s.quick_questions.stock },
    ask_identity: s.ask_identity,
    hours: s.office_hours !== null,
    open: s.office_hours?.open ?? '09:00',
    close: s.office_hours?.close ?? '00:00',
    offline_message: { ...s.offline_message },
    allowed_domains: [...s.allowed_domains],
    hide_on_checkout: s.hide_on_checkout,
    ai_enabled: s.ai_enabled,
});

const toInput = (d: Draft): LiveChatSettingsInput => ({
    enabled: d.enabled,
    greeting: d.greeting,
    team_name: d.team_name,
    show_staff_names: d.show_staff_names,
    quick_questions: { ...d.quick_questions, talk_to_person: true },
    ask_identity: d.ask_identity,
    office_hours: d.hours ? { open: d.open, close: d.close } : null,
    offline_message: d.offline_message,
    allowed_domains: d.allowed_domains,
    hide_on_checkout: d.hide_on_checkout,
    ai_enabled: d.ai_enabled,
});

/**
 * Integrations › Live chat (Figma B · 56 713:60398, docs/api/live-chat.md): the storefront chat
 * bubble's settings — greeting and team name in both languages, quick questions, whether to ask
 * who the visitor is (never mandatory), office hours with the offline message, allowed websites
 * and the AI switch — with a live preview on the right. Read with settings.view; changed with
 * settings.manage_integrations (the server says which through `can`), audited.
 *
 * Not built (no setting on the server): bubble position, bubble colour, the desktop label, the
 * "link to a customer" and "Leave a message" switches — the widget always does the drawn default.
 */
export function LiveChatChannelPage() {
    const { t } = useI18n();
    const { data: me } = useMe();
    const allowed = can(me, 'settings.view');
    const settings = useLiveChatSettings(allowed);

    if (me && !allowed) return <p className="t-admin-body text-fg-secondary">{t('error.forbidden')}</p>;

    const header = (actions?: ReactNode) => (
        <ContentHeader
            breadcrumb={[{ label: t('nav.integrations'), to: '/integrations' }, { label: t('nav.integrations.liveChat') }]}
            title={t('liveChat.title')}
            subtitle={t('liveChat.subtitle')}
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
    return <LiveChatForm data={settings.data} header={header} />;
}

function LiveChatForm({ data, header }: { data: LiveChatSettings; header: (actions?: ReactNode) => ReactNode }) {
    const { t } = useI18n();
    const { notify } = useToast();
    const save = useSaveLiveChatSettings();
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
        const parsed = updateLiveChatSettingsRequestSchema.safeParse(input);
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
                else notify(t('liveChat.saveFailed'), 'danger');
            },
        });
    };

    const actions = (
        <>
            {justSaved && !dirty && (
                <p role="status" className="flex items-center gap-1.5 t-admin-body text-fg-primary">
                    <CheckCircleIcon size={16} aria-hidden className="text-feedback-success" />
                    {t('liveChat.saved')}
                </p>
            )}
            {dirty && (
                <Button variant="ghost" disabled={save.isPending} onClick={() => setDraft(toDraft(data))}>
                    {t('liveChat.discard')}
                </Button>
            )}
            {editable && (
                <Button type="submit" form={FORM_ID} disabled={!dirty || save.isPending}>
                    {save.isPending ? t('liveChat.saving') : t('liveChat.save')}
                </Button>
            )}
        </>
    );

    return (
        <section className="flex flex-col gap-6">
            {header(actions)}
            {editable && <UnsavedChangesGuard when={dirty} />}
            {!editable && <Note>{t('liveChat.readOnly')}</Note>}

            <form id={FORM_ID} onSubmit={submit} noValidate className="grid min-w-0 items-start gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
                <fieldset disabled={!editable} className="flex min-w-0 flex-col gap-6">
                    <WidgetCard data={data} draft={draft} set={set} />
                    <GreetingCard draft={draft} set={set} errors={errors} />
                    <PlacementCard draft={draft} set={set} />
                    <QuickCard draft={draft} set={set} />
                    <IdentityCard draft={draft} set={set} />
                    <HoursCard draft={draft} set={set} errors={errors} />
                    <DomainsCard draft={draft} set={set} errors={errors} editable={editable} />
                    <AiCard data={data} draft={draft} set={set} />
                </fieldset>
                <div className="flex min-w-0 flex-col gap-6 xl:sticky xl:top-4">
                    <Preview draft={draft} />
                    <section className={card}>
                        <h2 className="t-admin-body-strong text-fg-primary">{t('liveChat.who.title')}</h2>
                        <p className="t-admin-caption text-fg-secondary">{t('liveChat.who.body')}</p>
                    </section>
                </div>
            </form>
        </section>
    );
}

type CardProps = { draft: Draft; set: (patch: Partial<Draft>) => void };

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

function ToggleRow({ label, hint, checked, onChange, disabled }: { label: string; hint?: string; checked: boolean; onChange?: (v: boolean) => void; disabled?: boolean }) {
    return (
        <div className="flex items-center gap-3">
            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                <span className="t-admin-body-strong text-fg-primary">{label}</span>
                {hint && <span className="t-admin-caption text-fg-secondary">{hint}</span>}
            </div>
            <Switch checked={checked} label={label} disabled={disabled} onChange={onChange} />
        </div>
    );
}

/** A Bangla or English text area with its character count. */
function TextPair({ label, value, onChange, error, max, lang, hint }: { label: string; value: string; onChange: (v: string) => void; error?: string; max: number; lang: 'bn' | 'en'; hint?: string }) {
    const { t } = useI18n();
    return (
        <Field label={label} error={error} hint={hint ?? t('liveChat.count', { n: value.length, max })}>
            {(f) => (
                <textarea
                    id={f.id}
                    aria-describedby={f.describedBy}
                    aria-invalid={f.invalid || undefined}
                    lang={lang}
                    rows={3}
                    maxLength={max}
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                    className={`${lang === 'bn' ? 'lang-bn ' : ''}min-h-20 w-full resize-y rounded-md border border-line-default bg-surface px-3 py-2 t-admin-body text-fg-primary outline-none focus:border-line-focus focus:shadow-none disabled:bg-disabled`}
                />
            )}
        </Field>
    );
}

function WidgetCard({ data, draft, set }: CardProps & { data: LiveChatSettings }) {
    const { t } = useI18n();
    const id = useId();
    const state = !data.enabled ? { tone: 'neutral' as const, label: t('liveChat.widget.off') } : data.online_now ? { tone: 'success' as const, label: t('liveChat.widget.online') } : { tone: 'warning' as const, label: t('liveChat.widget.offline') };
    const stats: { label: string; value: number; hint: string }[] = [
        { label: t('liveChat.stats.open'), value: data.stats.open, hint: t('liveChat.stats.openHint') },
        { label: t('liveChat.stats.waiting'), value: data.stats.waiting, hint: t('liveChat.stats.waitingHint') },
        { label: t('liveChat.stats.online'), value: data.stats.visitors_online, hint: t('liveChat.stats.onlineHint') },
    ];
    return (
        <section aria-labelledby={id} className={card}>
            <div className="flex flex-wrap items-start gap-4">
                <span aria-hidden className="flex size-10 shrink-0 items-center justify-center rounded-md bg-tile-lavender text-fg-brand">
                    <ChatCircleIcon size={20} weight="fill" />
                </span>
                <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                    <h2 id={id} className="t-admin-section text-fg-primary">
                        {t('liveChat.widget.title')}
                    </h2>
                    <span className="self-start">
                        <StatusChip tone={state.tone} label={state.label} />
                    </span>
                    <p className="t-admin-caption text-fg-secondary">{t(draft.hide_on_checkout ? 'liveChat.widget.where' : 'liveChat.widget.whereAll')}</p>
                </div>
                <div className="flex w-full max-w-64 items-start gap-3">
                    <ToggleRow label={t('liveChat.widget.show')} hint={t('liveChat.widget.showHint')} checked={draft.enabled} onChange={(enabled) => set({ enabled })} />
                </div>
            </div>
            <dl className="grid gap-4 border-t border-line-default pt-4 sm:grid-cols-3">
                {stats.map((s) => (
                    <div key={s.label} className="flex min-w-0 flex-col gap-1">
                        <dt className="t-admin-caption text-fg-secondary">{s.label}</dt>
                        <dd className="t-admin-num-lg tabular text-fg-primary">{s.value}</dd>
                        <dd className="t-admin-caption text-fg-tertiary">{s.hint}</dd>
                    </div>
                ))}
            </dl>
            <Link to="/inbox?channel=live_chat" className={`${buttonClass('outline', 'sm')} gap-2 self-start`}>
                <ChatsCircleIcon size={16} aria-hidden />
                {t('liveChat.openChats')}
            </Link>
        </section>
    );
}

function GreetingCard({ draft, set, errors }: CardProps & { errors: Record<string, string> }) {
    const { t } = useI18n();
    const id = useId();
    const pair = (key: 'greeting' | 'team_name', lang: 'bn' | 'en', v: string) => set({ [key]: { ...draft[key], [lang]: v } } as Partial<Draft>);
    return (
        <section aria-labelledby={id} className={card}>
            <CardTitle id={id} title={t('liveChat.greeting.title')} subtitle={t('liveChat.greeting.subtitle')} />
            <div className="grid gap-4 md:grid-cols-2">
                <TextPair label={t('liveChat.greeting.bn')} lang="bn" max={MAX_TEXT} value={draft.greeting.bn} onChange={(v) => pair('greeting', 'bn', v)} error={errors['greeting.bn']} />
                <TextPair label={t('liveChat.greeting.en')} lang="en" max={MAX_TEXT} value={draft.greeting.en} onChange={(v) => pair('greeting', 'en', v)} error={errors['greeting.en']} />
                <Field label={t('liveChat.team.bn')} error={errors['team_name.bn']}>
                    {(f) => <Input id={f.id} aria-describedby={f.describedBy} aria-invalid={f.invalid || undefined} lang="bn" className="lang-bn" maxLength={MAX_TEAM} value={draft.team_name.bn} onChange={(e) => pair('team_name', 'bn', e.target.value)} />}
                </Field>
                <Field label={t('liveChat.team.en')} error={errors['team_name.en']}>
                    {(f) => <Input id={f.id} aria-describedby={f.describedBy} aria-invalid={f.invalid || undefined} lang="en" maxLength={MAX_TEAM} value={draft.team_name.en} onChange={(e) => pair('team_name', 'en', e.target.value)} />}
                </Field>
            </div>
            <ToggleRow
                label={t('liveChat.staffNames')}
                hint={t('liveChat.staffNamesHint', { name: t('liveChat.staffNamesSample'), team: draft.team_name.bn || draft.team_name.en })}
                checked={draft.show_staff_names}
                onChange={(show_staff_names) => set({ show_staff_names })}
            />
        </section>
    );
}

function PlacementCard({ draft, set }: CardProps) {
    const { t } = useI18n();
    const id = useId();
    return (
        <section aria-labelledby={id} className={card}>
            <CardTitle id={id} title={t('liveChat.look.title')} />
            <ToggleRow label={t('liveChat.hideCheckout')} hint={t('liveChat.hideCheckoutHint')} checked={draft.hide_on_checkout} onChange={(hide_on_checkout) => set({ hide_on_checkout })} />
        </section>
    );
}

function QuickCard({ draft, set }: CardProps) {
    const { t } = useI18n();
    const { catalogs } = useBothLanguages();
    const id = useId();
    return (
        <section aria-labelledby={id} className={card}>
            <CardTitle id={id} title={t('liveChat.quick.title')} subtitle={t('liveChat.quick.subtitle')} />
            <ul className="flex flex-col divide-y divide-line-default rounded-md border border-line-default">
                {QUICK.map((key) => {
                    const on = draft.quick_questions[key];
                    return (
                        <li key={key} className="flex items-center gap-3 px-4 py-3">
                            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span lang="bn" className="lang-bn t-admin-body-strong text-fg-primary">
                                    {catalogs.bn(`liveChat.quick.${key}`)}
                                </span>
                                <span className="t-admin-caption text-fg-secondary">
                                    {catalogs.en(`liveChat.quick.${key}`)} · {t(`liveChat.quick.${key}Hint` as MessageKey)}
                                </span>
                            </div>
                            <span className="hidden w-16 t-admin-caption text-fg-secondary sm:inline">{t(on ? 'liveChat.quick.shown' : 'liveChat.quick.hidden')}</span>
                            <Switch checked={on} label={t(`liveChat.quick.${key}` as MessageKey)} onChange={(v) => set({ quick_questions: { ...draft.quick_questions, [key]: v } })} />
                        </li>
                    );
                })}
                <li className="flex items-center gap-3 px-4 py-3">
                    <LockSimpleIcon size={16} aria-hidden className="shrink-0 text-fg-tertiary" />
                    <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                        <span lang="bn" className="lang-bn t-admin-body-strong text-fg-primary">
                            {catalogs.bn('liveChat.quick.talk_to_person')}
                        </span>
                        <span className="t-admin-caption text-fg-secondary">
                            {catalogs.en('liveChat.quick.talk_to_person')} · {t('liveChat.quick.talk_to_personHint')}
                        </span>
                    </div>
                    <span className="hidden w-16 t-admin-caption text-fg-tertiary sm:inline">{t('liveChat.quick.always')}</span>
                    <Switch checked label={t('liveChat.quick.talk_to_person')} disabled />
                </li>
            </ul>
        </section>
    );
}

function IdentityCard({ draft, set }: CardProps) {
    const { t } = useI18n();
    const id = useId();
    return (
        <section aria-labelledby={id} className={card}>
            <CardTitle id={id} title={t('liveChat.identity.title')} subtitle={t('liveChat.identity.subtitle')} />
            <SegmentedControl
                label={t('liveChat.identity.label')}
                className="self-start"
                value={draft.ask_identity}
                onChange={(ask_identity) => set({ ask_identity })}
                options={[
                    { value: 'off', label: t('liveChat.identity.off') },
                    { value: 'optional', label: t('liveChat.identity.optional') },
                ]}
            />
            {draft.ask_identity === 'optional' && <p className="t-admin-caption text-fg-secondary">{t('liveChat.identity.asks')}</p>}
            <p className="t-admin-caption text-fg-tertiary">{t('liveChat.identity.note')}</p>
        </section>
    );
}

function HoursCard({ draft, set, errors }: CardProps & { errors: Record<string, string> }) {
    const { t } = useI18n();
    const id = useId();
    const offline = (lang: 'bn' | 'en', v: string) => set({ offline_message: { ...draft.offline_message, [lang]: v } });
    return (
        <section aria-labelledby={id} className={card}>
            <CardTitle id={id} title={t('liveChat.hours.title')} subtitle={t('liveChat.hours.subtitle')} />
            <ToggleRow label={t('liveChat.hours.use')} hint={t('liveChat.hours.useHint')} checked={draft.hours} onChange={(hours) => set({ hours })} />
            {draft.hours && (
                <>
                    <div className="grid max-w-md grid-cols-2 gap-3">
                        <Field label={t('liveChat.hours.open')} error={errors['office_hours.open']}>
                            {(f) => <Input id={f.id} aria-describedby={f.describedBy} aria-invalid={f.invalid || undefined} type="time" value={draft.open} onChange={(e) => set({ open: e.target.value })} />}
                        </Field>
                        <Field label={t('liveChat.hours.close')} error={errors['office_hours.close']}>
                            {(f) => <Input id={f.id} aria-describedby={f.describedBy} aria-invalid={f.invalid || undefined} type="time" value={draft.close} onChange={(e) => set({ close: e.target.value })} />}
                        </Field>
                    </div>
                    <p className="t-admin-caption text-fg-tertiary">{t('liveChat.hours.midnight')}</p>
                    <div className="grid gap-4 md:grid-cols-2">
                        <TextPair label={t('liveChat.offline.bn')} lang="bn" max={MAX_TEXT} value={draft.offline_message.bn} onChange={(v) => offline('bn', v)} error={errors['offline_message.bn']} hint={t('liveChat.offline.hint')} />
                        <TextPair label={t('liveChat.offline.en')} lang="en" max={MAX_TEXT} value={draft.offline_message.en} onChange={(v) => offline('en', v)} error={errors['offline_message.en']} hint={t('liveChat.offline.hint')} />
                    </div>
                </>
            )}
        </section>
    );
}

function DomainsCard({ draft, set, errors, editable }: CardProps & { errors: Record<string, string>; editable: boolean }) {
    const { t } = useI18n();
    const id = useId();
    const [value, setValue] = useState('');
    const [error, setError] = useState<string | null>(null);
    const serverError = Object.entries(errors).find(([k]) => k.startsWith('allowed_domains'))?.[1];

    const add = () => {
        const host = value.trim().toLowerCase();
        if (!host) return;
        if (!DOMAIN.test(host)) return setError(t('liveChat.domains.invalid'));
        if (draft.allowed_domains.length >= MAX_DOMAINS) return setError(t('liveChat.domains.max', { n: MAX_DOMAINS }));
        setError(null);
        setValue('');
        if (!draft.allowed_domains.includes(host)) set({ allowed_domains: [...draft.allowed_domains, host] });
    };

    return (
        <section aria-labelledby={id} className={card}>
            <CardTitle id={id} title={t('liveChat.domains.title')} subtitle={t('liveChat.domains.subtitle')} />
            {draft.allowed_domains.length === 0 ? (
                <p className="t-admin-caption text-fg-secondary">{t('liveChat.domains.none')}</p>
            ) : (
                <ul className="flex flex-wrap gap-2">
                    {draft.allowed_domains.map((domain) => (
                        <li key={domain} className="inline-flex h-7 items-center gap-1.5 rounded-sm border border-line-default bg-subtle ps-2 pe-1 font-mono t-admin-caption text-fg-primary">
                            <GlobeIcon size={14} aria-hidden className="text-fg-secondary" />
                            {domain}
                            {editable && (
                                <button
                                    type="button"
                                    aria-label={t('liveChat.domains.remove', { domain })}
                                    onClick={() => set({ allowed_domains: draft.allowed_domains.filter((d) => d !== domain) })}
                                    className="flex size-5 items-center justify-center rounded-xs text-fg-secondary hover:bg-surface hover:text-fg-primary"
                                >
                                    <XIcon size={12} aria-hidden />
                                </button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <div className="flex items-end gap-2">
                <div className="min-w-0 flex-1">
                    <Field label={t('liveChat.domains.add')} error={error ?? serverError}>
                        {(f) => (
                            <Input
                                id={f.id}
                                aria-describedby={f.describedBy}
                                aria-invalid={f.invalid || undefined}
                                inputMode="url"
                                autoComplete="off"
                                spellCheck={false}
                                placeholder={t('liveChat.domains.placeholder')}
                                value={value}
                                onChange={(e) => setValue(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        e.preventDefault();
                                        add();
                                    }
                                }}
                            />
                        )}
                    </Field>
                </div>
                <Button type="button" variant="outline" onClick={add} className={error ?? serverError ? 'mb-6' : ''}>
                    {t('liveChat.domains.addButton')}
                </Button>
            </div>
            <p className="t-admin-caption text-fg-tertiary">{t('liveChat.domains.note')}</p>
        </section>
    );
}

function AiCard({ data, draft, set }: CardProps & { data: LiveChatSettings }) {
    useCatalog('bn'); // its Bangla text needs the Bangla catalog in an English session
    const { t } = useI18n();
    const id = useId();
    return (
        <section aria-labelledby={id} className={card}>
            <CardTitle id={id} title={t('liveChat.ai.title')} subtitle={t('liveChat.ai.subtitle')} />
            <ToggleRow label={t('liveChat.ai.label')} hint={t('liveChat.ai.hint')} checked={draft.ai_enabled} onChange={(ai_enabled) => set({ ai_enabled })} />
            {draft.ai_enabled && !data.ai_active && (
                <p role="status" className="flex items-start gap-2 rounded-sm bg-warning-subtle px-3.5 py-3 t-admin-caption text-fg-primary">
                    <WarningIcon size={16} aria-hidden className="mt-px shrink-0 text-feedback-warning" />
                    {t('liveChat.ai.inactive')}
                </p>
            )}
            <Link to="/integrations/ai/auto-reply" className={`${buttonClass('outline', 'sm')} gap-2 self-start`}>
                <RobotIcon size={16} aria-hidden />
                {t('liveChat.ai.open')}
            </Link>
            <p className="flex items-start gap-2 rounded-md bg-info-subtle p-3 t-admin-caption text-fg-secondary">
                <InfoIcon size={16} aria-hidden className="shrink-0 text-feedback-info" />
                <span>{t('liveChat.ai.window')}</span>
            </p>
        </section>
    );
}

/** Both catalogues at once: the quick questions and the preview show a language other than the admin's. */
function useBothLanguages() {
    return {
        catalogs: {
            bn: (key: MessageKey) => translate('bn', key),
            en: (key: MessageKey) => translate('en', key),
        },
    };
}

/**
 * Figma B · 56 preview: the widget as a visitor sees it, in either language, online or offline.
 * Display only — the storefront renders the real one from GET /storefront/live-chat/config.
 */
function Preview({ draft }: { draft: Draft }) {
    useCatalog('bn'); // its Bangla text needs the Bangla catalog in an English session
    const { t } = useI18n();
    const id = useId();
    const [lang, setLang] = useState<'bn' | 'en'>('bn');
    const [state, setState] = useState<'online' | 'offline'>('online');
    const offline = state === 'offline' && draft.hours;
    const v = (key: MessageKey, vars?: Record<string, string | number>) => translate(lang, key, vars);
    const body = offline ? draft.offline_message[lang].replace('{back_at}', draft.open) : draft.greeting[lang];
    const chips = [...QUICK.filter((q) => draft.quick_questions[q]), 'talk_to_person' as const];
    const bn = lang === 'bn' ? 'lang-bn' : '';

    return (
        <section aria-labelledby={id} className={card}>
            <CardTitle id={id} title={t('liveChat.preview.title')} subtitle={t('liveChat.preview.subtitle')} />
            <div className="flex flex-wrap gap-2">
                <SegmentedControl
                    label={t('liveChat.preview.lang')}
                    value={lang}
                    onChange={setLang}
                    options={[
                        { value: 'bn', label: 'বাংলা', lang: 'bn' },
                        { value: 'en', label: 'English', lang: 'en' },
                    ]}
                />
                <SegmentedControl
                    label={t('liveChat.preview.state')}
                    value={state}
                    onChange={setState}
                    options={[
                        { value: 'online', label: t('liveChat.preview.online') },
                        { value: 'offline', label: t('liveChat.preview.offline') },
                    ]}
                />
            </div>
            <div lang={lang} className="flex flex-col items-end gap-3 rounded-md bg-subtle p-4">
                <div className="flex w-full flex-col overflow-hidden rounded-lg border border-line-default bg-surface shadow-e3">
                    <div className="flex items-center gap-2 bg-brand px-3 py-2.5 text-fg-on-brand">
                        <ChatCircleIcon size={20} weight="fill" aria-hidden />
                        <div className="flex min-w-0 flex-col">
                            <span className={`truncate t-admin-body-strong ${bn}`}>{draft.team_name[lang]}</span>
                            <span className={`truncate t-admin-caption opacity-90 ${bn}`}>{offline ? v('liveChat.preview.offlineLine', { time: draft.open }) : v('liveChat.preview.onlineLine')}</span>
                        </div>
                    </div>
                    <div className="flex flex-col gap-3 p-3">
                        <p className={`rounded-md bg-brand-subtle px-3 py-2 t-admin-body whitespace-pre-wrap text-fg-primary ${bn}`}>{body}</p>
                        {offline ? (
                            <span className={`${buttonClass('outline', 'sm')} self-start ${bn}`}>{v('liveChat.preview.leave')}</span>
                        ) : (
                            <ul className="flex flex-wrap gap-1.5">
                                {chips.map((q) => (
                                    <li key={q} className={`rounded-full border border-line-brand px-2.5 py-1 t-admin-caption-strong text-fg-brand ${bn}`}>
                                        {v(`liveChat.quick.${q}` as MessageKey)}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                    <div className="flex items-center gap-2 border-t border-line-default px-3 py-2">
                        <span className={`flex-1 t-admin-caption text-fg-tertiary ${bn}`}>{v('liveChat.preview.input')}</span>
                        <PaperPlaneRightIcon size={18} weight="fill" aria-hidden className="text-fg-brand" />
                    </div>
                </div>
                <span aria-hidden className="flex size-12 items-center justify-center rounded-full bg-brand text-fg-on-brand shadow-e2">
                    <ChatCircleIcon size={24} weight="fill" />
                </span>
            </div>
            <p className="t-admin-caption text-fg-tertiary">{t('liveChat.preview.note')}</p>
        </section>
    );
}
