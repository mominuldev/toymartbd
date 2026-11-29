import { useMemo, useState, type ReactNode } from 'react';
import { useNavigate, useParams } from 'react-router';
import { MegaphoneIcon, PaperPlaneTiltIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { Button } from '@/components/ui/Button';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Field, inputClass } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { QueryError } from '@/components/ui/QueryError';
import { SegmentedControl } from '@/components/ui/SegmentedControl';
import { Select } from '@/components/ui/Select';
import { useToast } from '@/components/ui/Toast';
import { ApiError } from '@/lib/api';
import { formatCount } from '@/lib/money';
import { useSavedReplies } from '../savedReplies/api';
import { ChannelChip, dhakaDayTime } from '../parts';
import { StatusLabel } from './BroadcastsPage';
import {
    boughtOptions,
    defaultAudience,
    hourOptions,
    interestOptions,
    skipOptions,
    useBroadcast,
    useCancelBroadcast,
    useReach,
    useSaveBroadcast,
    useSchedule,
    useSendNow,
    useSendTest,
    useTestChats,
    type Audience,
    type Broadcast,
    type BroadcastInput,
} from './api';

/** The channels a broadcast may use; Instagram is listed once the server accepts it (F7). */
const channelOptions = ['whatsapp', 'messenger', 'instagram'] as const;

/** An ISO instant as the Dhaka wall-clock value a datetime-local input shows ("2026-11-29T18:30"). */
export function toDhakaLocal(iso: string | null): string {
    if (!iso) return '';
    const parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Dhaka', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date(iso));
    const get = (type: string) => parts.find((p) => p.type === type)?.value ?? '';
    return `${get('year')}-${get('month')}-${get('day')}T${get('hour')}:${get('minute')}`;
}

function fromBroadcast(b: Broadcast): BroadcastInput {
    return {
        name: b.name,
        audience: { ...b.audience, interests: [...b.audience.interests] },
        saved_reply_id: b.saved_reply?.id ?? null,
        offer_note: b.offer_note,
        offer_valid_until: toDhakaLocal(b.offer_valid_until) || null,
    };
}

const blank: BroadcastInput = { name: '', audience: defaultAudience, saved_reply_id: null, offer_note: null, offer_valid_until: null };

/**
 * Inbox › Broadcasts › composer (F9): "1 · Who", "2 · What they see", "3 · The offer (staff note)". A saved
 * draft then offers Send a test → Send now / Schedule…; a started one shows its results.
 */
export function BroadcastComposerPage() {
    const { broadcastId } = useParams();
    const id = broadcastId && /^\d+$/.test(broadcastId) ? Number(broadcastId) : null;
    const one = useBroadcast(id);

    if (id !== null && one.isError) return <QueryError error={one.error} onRetry={() => void one.refetch()} />;
    if (id !== null && !one.data) return <div className="h-60 animate-pulse rounded-md bg-subtle" aria-busy="true" />;

    return <Composer key={one.data?.id ?? 'new'} broadcast={one.data ?? null} />;
}

function Composer({ broadcast }: { broadcast: Broadcast | null }) {
    const { t } = useI18n();
    const navigate = useNavigate();
    const toast = useToast();
    const saved = useMemo(() => (broadcast ? fromBroadcast(broadcast) : blank), [broadcast]);
    const [form, setForm] = useState<BroadcastInput>(saved);
    const [error, setError] = useState<string | null>(null);
    const save = useSaveBroadcast();
    const editable = broadcast === null || (broadcast.status === 'draft' && broadcast.can_send);
    const dirty = JSON.stringify(form) !== JSON.stringify(saved);
    const setAudience = (patch: Partial<Audience>) => setForm((f) => ({ ...f, audience: { ...f.audience, ...patch } }));

    const submit = () => {
        if (!form.name.trim()) return setError(t('inboxBroadcasts.nameRequired'));
        if (form.audience.channels.length === 0) return setError(t('inboxBroadcasts.channelRequired'));
        setError(null);
        save.mutate(
            { id: broadcast?.id ?? null, input: { ...form, offer_note: form.offer_note?.trim() ? form.offer_note : null, offer_valid_until: form.offer_valid_until || null } },
            {
                onSuccess: (data) => {
                    toast.notify(t('inboxBroadcasts.saved'), 'success');
                    if (!broadcast) void navigate(`/inbox/broadcasts/${data.id}`, { replace: true });
                },
                onError: (e) => setError(e instanceof ApiError ? (e.problem.errors?.[0]?.message ?? e.problem.detail ?? e.problem.title) : String(e)),
            },
        );
    };

    return (
        <div className="flex flex-col gap-6">
            <ContentHeader
                breadcrumb={[{ label: t('inboxBroadcasts.crumbInbox'), to: '/inbox' }, { label: t('inboxBroadcasts.composer.back'), to: '/inbox/broadcasts' }, { label: broadcast?.name ?? t('inboxBroadcasts.composer.newTitle') }]}
                title={broadcast?.name ?? t('inboxBroadcasts.composer.newTitle')}
                subtitle={t('inboxBroadcasts.composer.subtitle')}
                titleAddon={broadcast ? <StatusLabel b={broadcast} /> : undefined}
            />
            <div className="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
                {/* Figma 750:69310: Who, What they see and the Offer on the left; the phone preview on the right. */}
                <div className="flex flex-col gap-6">
                    <WhoSection form={form} setForm={setForm} setAudience={setAudience} editable={editable} broadcastId={broadcast?.id ?? null} />
                    <WhatSection form={form} setForm={setForm} editable={editable} />
                    <OfferSection form={form} setForm={setForm} editable={editable} />
                    {editable && (
                        <div className="flex flex-wrap items-center gap-3">
                            <Button onClick={submit} disabled={save.isPending || (broadcast !== null && !dirty)}>
                                {t('inboxBroadcasts.save')}
                            </Button>
                            {error && (
                                <p role="alert" className="t-admin-caption text-feedback-danger">
                                    {error}
                                </p>
                            )}
                        </div>
                    )}
                    {broadcast && broadcast.status === 'draft' && broadcast.can_send && <DraftActions broadcast={broadcast} dirty={dirty} />}
                </div>
                <div className="flex flex-col gap-6 xl:sticky xl:top-6">
                    <PreviewCard form={form} broadcastId={broadcast?.id ?? null} />
                    {broadcast && broadcast.status !== 'draft' && <Results broadcast={broadcast} />}
                </div>
            </div>
        </div>
    );
}

function Card({ title, children, label }: { title: string; children: ReactNode; label?: string }) {
    return (
        <section aria-label={label ?? title} className="flex flex-col gap-4 rounded-lg border border-line-default bg-surface px-5 py-4 shadow-e1">
            <h2 className="t-admin-section text-fg-primary">{title}</h2>
            {children}
        </section>
    );
}

type SectionProps = { form: BroadcastInput; setForm: (fn: (f: BroadcastInput) => BroadcastInput) => void; editable: boolean };

function WhoSection({ form, setForm, setAudience, editable, broadcastId }: SectionProps & { setAudience: (p: Partial<Audience>) => void; broadcastId: number | null }) {
    const { t } = useI18n();
    const a = form.audience;
    const reach = useReach({ audience: a, saved_reply_id: null, broadcast_id: broadcastId }, a.channels.length > 0);
    const toggle = <T extends string>(list: T[], value: T): T[] => (list.includes(value) ? list.filter((v) => v !== value) : [...list, value]);

    return (
        <Card title={t('inboxBroadcasts.who')}>
            <Field label={t('inboxBroadcasts.name')} hint={t('inboxBroadcasts.nameHint')} required>
                {({ id, describedBy }) => <Input id={id} aria-describedby={describedBy} value={form.name} maxLength={120} disabled={!editable} onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))} />}
            </Field>
            <Field label={t('inboxBroadcasts.hours')}>
                {({ id }) => (
                    <Select id={id} value={a.inbound_within_hours} disabled={!editable} onChange={(e) => setAudience({ inbound_within_hours: Number(e.target.value) })}>
                        {hourOptions.map((h) => (
                            <option key={h} value={h}>
                                {h === 1 ? t('inboxBroadcasts.hoursOption1') : t('inboxBroadcasts.hoursOption', { n: h })}
                            </option>
                        ))}
                    </Select>
                )}
            </Field>
            <fieldset className="flex flex-col gap-2">
                <legend className="mb-1.5 t-admin-body-strong text-fg-primary">{t('inboxBroadcasts.channels')}</legend>
                <div className="flex flex-wrap gap-4">
                    {channelOptions.map((c) => (
                        <label key={c} className="inline-flex items-center gap-2 t-admin-body text-fg-primary">
                            <input type="checkbox" className="size-4 shrink-0 accent-brand" checked={a.channels.includes(c)} disabled={!editable} onChange={() => setAudience({ channels: toggle(a.channels, c) })} />
                            {t(`inboxBroadcasts.channel.${c}` as MessageKey)}
                        </label>
                    ))}
                </div>
                {a.channels.includes('whatsapp') && <p className="t-admin-caption text-fg-tertiary">{t('inboxBroadcasts.whatsappCost')}</p>}
            </fieldset>
            <fieldset className="flex flex-col gap-2">
                <legend className="mb-1.5 t-admin-body-strong text-fg-primary">{t('inboxBroadcasts.interest')}</legend>
                <div className="flex flex-wrap gap-2">
                    {interestOptions.map((i) => (
                        <button
                            key={i}
                            type="button"
                            aria-pressed={a.interests.includes(i)}
                            disabled={!editable}
                            onClick={() => setAudience({ interests: toggle(a.interests, i) })}
                            className="h-8 rounded-full border border-line-default px-3 t-admin-button-sm text-fg-secondary hover:bg-subtle aria-pressed:border-line-brand aria-pressed:bg-brand-subtle aria-pressed:text-fg-brand"
                        >
                            {t(`inboxBroadcasts.interest.${i}` as MessageKey)}
                        </button>
                    ))}
                </div>
                <p className="t-admin-caption text-fg-tertiary">{t('inboxBroadcasts.interestHint')}</p>
            </fieldset>
            <div className="flex flex-col gap-1.5">
                <span className="t-admin-body-strong text-fg-primary">{t('inboxBroadcasts.bought')}</span>
                <SegmentedControl
                    label={t('inboxBroadcasts.bought')}
                    options={boughtOptions.map((value) => ({ value, label: t(`inboxBroadcasts.bought.${value}` as MessageKey) }))}
                    value={a.bought_before}
                    onChange={(value) => editable && setAudience({ bought_before: value })}
                    className="self-start"
                />
            </div>
            <Field label={t('inboxBroadcasts.skipRecent')}>
                {({ id }) => (
                    <Select id={id} value={a.skip_recent_hours} disabled={!editable} onChange={(e) => setAudience({ skip_recent_hours: Number(e.target.value) })}>
                        {skipOptions.map((h) => (
                            <option key={h} value={h}>
                                {h >= 48 ? t('inboxBroadcasts.skipOptionDays', { n: h / 24 }) : t('inboxBroadcasts.skipOption', { n: h })}
                            </option>
                        ))}
                    </Select>
                )}
            </Field>
            <div className="flex flex-col gap-1 rounded-md bg-subtle px-4 py-3" aria-live="polite">
                <p className="flex items-baseline gap-2 tabular" data-testid="reach">
                    {reach.data ? (
                        <>
                            <span className="t-admin-num-lg text-fg-primary">{formatCount(reach.data.count)}</span>
                            <span className="t-admin-body text-fg-secondary">{t('inboxBroadcasts.reachSuffix')}</span>
                        </>
                    ) : (
                        <span className="t-admin-body text-fg-secondary">{t('inboxBroadcasts.reachLoading')}</span>
                    )}
                </p>
                {reach.data && (
                    <p className="t-admin-caption text-fg-secondary tabular">
                        {t('inboxBroadcasts.excluded', {
                            notCustomer: formatCount(reach.data.excluded.not_customer),
                            optedOut: formatCount(reach.data.excluded.opted_out),
                            off: formatCount(reach.data.excluded.automation_off),
                            recent: formatCount(reach.data.excluded.recently_broadcast),
                        })}
                    </p>
                )}
                <p className="t-admin-caption text-fg-tertiary">{t('inboxBroadcasts.alwaysOut')}</p>
            </div>
        </Card>
    );
}

function WhatSection({ form, setForm, editable }: SectionProps) {
    const { t } = useI18n();
    const replies = useSavedReplies(false);
    const shared = (replies.data?.data ?? []).filter((r) => r.shared && !r.archived);

    return (
        <Card title={t('inboxBroadcasts.what')}>
            <Field label={t('inboxBroadcasts.reply')} hint={t('inboxBroadcasts.replyHint')}>
                {({ id, describedBy }) => (
                    <Select
                        id={id}
                        aria-describedby={describedBy}
                        value={form.saved_reply_id ?? ''}
                        disabled={!editable}
                        onChange={(e) => setForm((f) => ({ ...f, saved_reply_id: e.target.value ? Number(e.target.value) : null }))}
                    >
                        <option value="">{t('inboxBroadcasts.replyChoose')}</option>
                        {shared.map((r) => (
                            <option key={r.id} value={r.id}>
                                {t('inboxBroadcasts.replyOption', { name: r.name, shortcut: r.shortcut })}
                            </option>
                        ))}
                    </Select>
                )}
            </Field>
            <p className="t-admin-caption text-fg-tertiary">{t('inboxBroadcasts.optOutNote')}</p>
        </Card>
    );
}

/** Figma 750:69310 right column: the reply as the customer's phone shows it, filled for a sample recipient by the server. */
function PreviewCard({ form, broadcastId }: { form: BroadcastInput; broadcastId: number | null }) {
    const { t } = useI18n();
    const reach = useReach({ audience: form.audience, saved_reply_id: form.saved_reply_id, broadcast_id: broadcastId }, form.saved_reply_id !== null && form.audience.channels.length > 0);
    const preview = form.saved_reply_id !== null ? reach.data?.preview : null;
    const sample = reach.data?.sample;

    return (
        <section className="flex flex-col gap-3 rounded-lg border border-line-default bg-surface p-5 shadow-e1" aria-label={t('inboxBroadcasts.previewTitle')}>
            <p className="t-admin-overline text-fg-tertiary uppercase">{t('inboxBroadcasts.previewTitle')}</p>
            <div className="flex min-h-80 w-full flex-col gap-2 rounded-xl border border-line-default bg-subtle p-3" aria-label={t('inboxBroadcasts.preview')} role="figure">
                <p className="t-admin-caption text-fg-secondary">
                    {preview ? (sample ? t('inboxBroadcasts.previewFor', { name: sample.contact_name ?? t('inboxBroadcasts.noName') }) : t('inboxBroadcasts.previewSample')) : t('inboxBroadcasts.preview')}
                </p>
                {preview ? (
                    <>
                        {preview.text && (
                            <p className="self-end max-w-[90%] whitespace-pre-wrap rounded-md border border-line-brand bg-brand-subtle px-3 py-2 t-admin-body text-fg-primary" data-testid="preview-text">
                                {preview.text}
                            </p>
                        )}
                        {preview.products.map((p) => (
                            <p key={p.product_id} className="self-end rounded-md border border-line-default bg-surface px-3 py-2 t-admin-caption text-fg-primary">
                                {t('inboxBroadcasts.previewProduct', { name: p.name })}
                            </p>
                        ))}
                        {!preview.ready && <p className="t-admin-caption text-feedback-warning">{t('inboxBroadcasts.previewMissing', { blanks: preview.missing.map((m) => `{${m}}`).join(', ') })}</p>}
                    </>
                ) : (
                    <p className="py-6 text-center t-admin-caption text-fg-tertiary">{t('inboxBroadcasts.previewEmpty')}</p>
                )}
            </div>
        </section>
    );
}

function OfferSection({ form, setForm, editable }: SectionProps) {
    const { t } = useI18n();
    return (
        <Card title={t('inboxBroadcasts.offer')}>
            <Field label={t('inboxBroadcasts.offerNote')} hint={t('inboxBroadcasts.offerNoteHint')} optional>
                {({ id, describedBy }) => (
                    <textarea
                        id={id}
                        aria-describedby={describedBy}
                        rows={3}
                        maxLength={500}
                        disabled={!editable}
                        className={`${inputClass} min-h-20 py-2`}
                        value={form.offer_note ?? ''}
                        onChange={(e) => setForm((f) => ({ ...f, offer_note: e.target.value }))}
                    />
                )}
            </Field>
            <Field label={t('inboxBroadcasts.offerUntil')} optional>
                {({ id }) => <Input id={id} type="datetime-local" disabled={!editable} value={form.offer_valid_until ?? ''} onChange={(e) => setForm((f) => ({ ...f, offer_valid_until: e.target.value || null }))} />}
            </Field>
        </Card>
    );
}

function DraftActions({ broadcast, dirty }: { broadcast: Broadcast; dirty: boolean }) {
    const { t, locale } = useI18n();
    const toast = useToast();
    const [panel, setPanel] = useState<'none' | 'test' | 'schedule'>('none');
    const [confirmSend, setConfirmSend] = useState(false);
    const [sendKey] = useState(() => crypto.randomUUID());
    const [scheduleKey] = useState(() => crypto.randomUUID());
    const [at, setAt] = useState('');
    const [actionError, setActionError] = useState<string | null>(null);
    const sendNow = useSendNow(broadcast.id);
    const schedule = useSchedule(broadcast.id);
    const reach = useReach({ audience: broadcast.audience, saved_reply_id: null, broadcast_id: broadcast.id }, true);
    const tested = broadcast.tested_at !== null;
    const fail = (e: unknown) => setActionError(e instanceof ApiError ? (e.problem.errors?.[0]?.message ?? e.problem.detail ?? e.problem.title) : String(e));

    return (
        <section aria-label={t('inboxBroadcasts.test')} className="flex flex-col gap-3 rounded-lg border border-line-default bg-surface px-5 py-4 shadow-e1">
            {dirty ? (
                <p className="t-admin-caption text-feedback-warning">{t('inboxBroadcasts.saveFirst')}</p>
            ) : (
                <p className="t-admin-caption text-fg-secondary">{tested && broadcast.tested_at ? t('inboxBroadcasts.testedAt', { time: dhakaDayTime(broadcast.tested_at, locale) }) : t('inboxBroadcasts.needsTest')}</p>
            )}
            <div className="flex flex-wrap gap-2">
                <Button variant="outline" disabled={dirty} onClick={() => setPanel(panel === 'test' ? 'none' : 'test')}>
                    <PaperPlaneTiltIcon size={16} aria-hidden />
                    {t('inboxBroadcasts.test')}
                </Button>
                <Button disabled={dirty || !tested} onClick={() => setConfirmSend(true)}>
                    <MegaphoneIcon size={16} aria-hidden />
                    {t('inboxBroadcasts.sendNow')}
                </Button>
                <Button variant="secondary" disabled={dirty || !tested} onClick={() => setPanel(panel === 'schedule' ? 'none' : 'schedule')}>
                    {t('inboxBroadcasts.schedule')}
                </Button>
            </div>
            {actionError && (
                <p role="alert" className="t-admin-caption text-feedback-danger">
                    {actionError}
                </p>
            )}
            {panel === 'test' && <TestPicker broadcast={broadcast} onDone={() => setPanel('none')} />}
            {panel === 'schedule' && (
                <div className="flex flex-col gap-2 rounded-md border border-line-default p-3">
                    <Field label={t('inboxBroadcasts.scheduleAt')} hint={t('inboxBroadcasts.scheduleHint')}>
                        {({ id, describedBy }) => <Input id={id} type="datetime-local" aria-describedby={describedBy} value={at} onChange={(e) => setAt(e.target.value)} />}
                    </Field>
                    <Button
                        className="self-start"
                        disabled={!at || schedule.isPending}
                        onClick={() =>
                            schedule.mutate(
                                { at, key: scheduleKey },
                                {
                                    onSuccess: () => {
                                        toast.notify(t('inboxBroadcasts.scheduled'), 'success');
                                        setPanel('none');
                                    },
                                    onError: fail,
                                },
                            )
                        }
                    >
                        {t('inboxBroadcasts.scheduleConfirm')}
                    </Button>
                </div>
            )}
            <ConfirmDialog
                open={confirmSend}
                title={t('inboxBroadcasts.sendNowTitle')}
                body={t('inboxBroadcasts.sendNowBody', { n: formatCount(reach.data?.count ?? 0) })}
                confirmLabel={t('inboxBroadcasts.sendNowConfirm')}
                cancelLabel={t('inboxBroadcasts.keep')}
                pending={sendNow.isPending}
                onClose={() => setConfirmSend(false)}
                onConfirm={() =>
                    sendNow.mutate(
                        { key: sendKey },
                        {
                            onSuccess: () => {
                                setConfirmSend(false);
                                toast.notify(t('inboxBroadcasts.started'), 'success');
                            },
                            onError: (e) => {
                                setConfirmSend(false);
                                fail(e);
                            },
                        },
                    )
                }
            />
        </section>
    );
}

function TestPicker({ broadcast, onDone }: { broadcast: Broadcast; onDone: () => void }) {
    const { t } = useI18n();
    const toast = useToast();
    const [search, setSearch] = useState('');
    const [key] = useState(() => crypto.randomUUID());
    const [error, setError] = useState<string | null>(null);
    const chats = useTestChats(search, true);
    const send = useSendTest(broadcast.id);
    const rows = chats.data?.data ?? [];

    return (
        <div className="flex flex-col gap-2 rounded-md border border-line-default p-3" role="group" aria-label={t('inboxBroadcasts.testTitle')}>
            <p className="t-admin-body-strong text-fg-primary">{t('inboxBroadcasts.testTitle')}</p>
            <p className="t-admin-caption text-fg-secondary">{t('inboxBroadcasts.testBody')}</p>
            <Input type="search" aria-label={t('inboxBroadcasts.testSearch')} placeholder={t('inboxBroadcasts.testSearch')} value={search} onChange={(e) => setSearch(e.target.value)} size="sm" />
            {chats.isError ? (
                <QueryError error={chats.error} onRetry={() => void chats.refetch()} />
            ) : rows.length === 0 && !chats.isPending ? (
                <p className="t-admin-caption text-fg-tertiary">{t('inboxBroadcasts.testNone')}</p>
            ) : (
                <ul className="flex flex-col divide-y divide-line-default">
                    {rows.map((c) => {
                        const name = c.contact_name ?? t('inboxBroadcasts.noName');
                        return (
                            <li key={c.id} className="flex items-center gap-2 py-2">
                                <span className="min-w-0 flex-1 truncate t-admin-body text-fg-primary">{name}</span>
                                <ChannelChip channel={c.channel as Parameters<typeof ChannelChip>[0]['channel']} />
                                <Button
                                    size="sm"
                                    variant="outline"
                                    aria-label={t('inboxBroadcasts.testTo', { name })}
                                    disabled={send.isPending}
                                    onClick={() =>
                                        send.mutate(
                                            { conversationId: c.id, key },
                                            {
                                                onSuccess: () => {
                                                    toast.notify(t('inboxBroadcasts.testSent', { name }), 'success');
                                                    onDone();
                                                },
                                                onError: (e) => setError(e instanceof ApiError ? (e.problem.errors?.[0]?.message ?? e.problem.detail ?? e.problem.title) : String(e)),
                                            },
                                        )
                                    }
                                >
                                    {t('inboxBroadcasts.test')}
                                </Button>
                            </li>
                        );
                    })}
                </ul>
            )}
            {error && (
                <p role="alert" className="t-admin-caption text-feedback-danger">
                    {error}
                </p>
            )}
        </div>
    );
}

function Results({ broadcast }: { broadcast: Broadcast }) {
    const { t } = useI18n();
    const [confirm, setConfirm] = useState(false);
    const toast = useToast();
    const cancel = useCancelBroadcast(broadcast.id);
    const s = broadcast.stats;
    const reasons = Object.entries(s.skipped_by_reason).filter(([, n]) => n > 0);
    const cell = (label: string, value: number, hint?: string) => (
        <div className="flex flex-col gap-0.5">
            <dt className="t-admin-caption text-fg-secondary">{label}</dt>
            <dd className="t-admin-num-lg text-fg-primary tabular">{formatCount(value)}</dd>
            {hint && <dd className="t-admin-caption text-fg-tertiary">{hint}</dd>}
        </div>
    );

    return (
        <Card title={t('inboxBroadcasts.stats.title')}>
            <dl className="grid grid-cols-2 gap-4">
                {cell(t('inboxBroadcasts.stats.sent'), s.sent)}
                {cell(t('inboxBroadcasts.stats.queued'), s.queued)}
                {cell(t('inboxBroadcasts.stats.skipped'), s.skipped)}
                {cell(t('inboxBroadcasts.stats.failed'), s.failed)}
                {cell(t('inboxBroadcasts.stats.replied'), s.replied)}
                {cell(t('inboxBroadcasts.stats.ordered'), s.ordered, t('inboxBroadcasts.stats.orderedHint'))}
            </dl>
            {reasons.length > 0 && (
                <ul className="flex flex-col gap-1">
                    {reasons.map(([reason, n]) => (
                        <li key={reason} className="flex justify-between t-admin-caption text-fg-secondary tabular">
                            <span>{t(`inboxBroadcasts.reason.${reason}` as MessageKey)}</span>
                            <span>{formatCount(n)}</span>
                        </li>
                    ))}
                </ul>
            )}
            {(broadcast.status === 'scheduled' || broadcast.status === 'sending') && broadcast.can_send && (
                <>
                    <Button variant="danger" className="self-start" onClick={() => setConfirm(true)}>
                        {t('inboxBroadcasts.cancel')}
                    </Button>
                    <ConfirmDialog
                        open={confirm}
                        title={t('inboxBroadcasts.cancelTitle')}
                        body={t('inboxBroadcasts.cancelBody')}
                        confirmLabel={t('inboxBroadcasts.cancel')}
                        cancelLabel={t('inboxBroadcasts.keep')}
                        pending={cancel.isPending}
                        onClose={() => setConfirm(false)}
                        onConfirm={() =>
                            cancel.mutate(undefined, {
                                onSuccess: () => {
                                    setConfirm(false);
                                    toast.notify(t('inboxBroadcasts.cancelled'), 'success');
                                },
                            })
                        }
                    />
                </>
            )}
        </Card>
    );
}
