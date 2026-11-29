import { useId, useState } from 'react';
import { updateInboxWelcomeRequestSchema } from '@toymart/api-types/zod';
import { ApiError } from '@/lib/api';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { QueryError } from '@/components/ui/QueryError';
import { Select } from '@/components/ui/Select';
import { useToast } from '@/components/ui/Toast';
import { Switch } from '@/features/ai/settings/AiSettingsPage';
import { useSaveWelcome, useWelcome, type SavedReply, type WelcomeInput, type WelcomeSettings } from './api';

type Unit = 'days' | 'hours';
type Draft = { enabled: boolean; newId: number | null; returningId: number | null; amount: string; unit: Unit; whatsapp: boolean; messenger: boolean; instagram: boolean };
type Errors = Partial<Record<'new_reply_id' | 'returning_reply_id' | 'quiet_hours', string>>;

/** The editable fields the client checks itself; anything else the server reports comes back as a toast. */
const clientError: Record<keyof Errors, MessageKey> = {
    new_reply_id: 'savedReplies.welcome.error.reply',
    returning_reply_id: 'savedReplies.welcome.error.reply',
    quiet_hours: 'savedReplies.welcome.error.quietHours',
};

function draftOf(s: WelcomeSettings): Draft {
    const days = s.quiet_hours % 24 === 0;
    return {
        enabled: s.enabled,
        newId: s.new_reply_id,
        returningId: s.returning_reply_id,
        amount: String(days ? s.quiet_hours / 24 : s.quiet_hours),
        unit: days ? 'days' : 'hours',
        whatsapp: s.channels.whatsapp,
        messenger: s.channels.messenger,
        instagram: s.channels.instagram,
    };
}

/**
 * Figma B · 48 "Saved replies · Welcome message (F3)": one shared saved reply that goes out by itself,
 * free, on a customer's first message — or a second one when they come back after a quiet gap. The
 * server decides when it is sent (and when it is not); this card only edits the settings.
 */
export function WelcomeCard({ replies }: { replies: SavedReply[] }) {
    const welcome = useWelcome();

    if (welcome.isError) return <QueryError error={welcome.error} onRetry={() => void welcome.refetch()} />;
    if (welcome.isPending) return <div className="h-60 animate-pulse rounded-lg bg-subtle" aria-busy="true" />;
    return <WelcomeForm key={JSON.stringify(welcome.data)} settings={welcome.data} replies={replies} />;
}

function WelcomeForm({ settings, replies }: { settings: WelcomeSettings; replies: SavedReply[] }) {
    const { t } = useI18n();
    const id = useId();
    const { notify } = useToast();
    const save = useSaveWelcome();
    const [draft, setDraft] = useState<Draft>(() => draftOf(settings));
    const [errors, setErrors] = useState<Errors>({});
    const readOnly = !settings.can_update;
    const set = (next: Partial<Draft>) => setDraft((d) => ({ ...d, ...next }));

    // Only the team's replies can welcome a customer; a private or archived one is never offered.
    const choices = replies.filter((r) => r.shared && !r.archived);
    const missing = (value: number | null) => value !== null && !choices.some((r) => r.id === value);

    const submit = () => {
        const amount = Number(draft.amount);
        const input: WelcomeInput = {
            enabled: draft.enabled,
            new_reply_id: draft.newId,
            returning_reply_id: draft.returningId,
            // Unit conversion only: the server stores hours.
            quiet_hours: draft.unit === 'days' ? amount * 24 : amount,
            channels: { whatsapp: draft.whatsapp, messenger: draft.messenger, instagram: draft.instagram },
        };
        const next: Errors = {};
        const parsed = updateInboxWelcomeRequestSchema.safeParse(input);
        if (!parsed.success) {
            for (const issue of parsed.error.issues) {
                const field = issue.path[0];
                if (field === 'new_reply_id' || field === 'returning_reply_id' || field === 'quiet_hours') next[field] = t(clientError[field]);
            }
        }
        if (draft.enabled && draft.newId === null) next.new_reply_id = t('savedReplies.welcome.error.reply');
        if (!parsed.success || Object.keys(next).length > 0) {
            setErrors(next);
            if (Object.keys(next).length === 0) notify(t('savedReplies.welcome.failed'), 'danger');
            return;
        }
        setErrors({});
        save.mutate(parsed.data, {
            onSuccess: () => notify(t('savedReplies.welcome.saved')),
            onError: (e) => {
                if (e instanceof ApiError && e.problem.errors) setErrors(Object.fromEntries(e.problem.errors.map((x) => [x.field, x.message])) as Errors);
                else notify(e instanceof ApiError ? (e.problem.detail ?? t('savedReplies.welcome.failed')) : t('savedReplies.welcome.failed'), 'danger');
            },
        });
    };

    const option = (r: SavedReply) => (
        <option key={r.id} value={r.id}>
            {t('savedReplies.welcome.option', { name: r.name, shortcut: r.shortcut })}
        </option>
    );

    return (
        <section aria-labelledby={`${id}-title`} className="flex flex-col gap-4 rounded-lg border border-line-default bg-surface px-5 py-4 shadow-e1">
            <div className="flex items-start justify-between gap-4">
                <div className="flex min-w-0 flex-col gap-0.5">
                    <h2 id={`${id}-title`} className="t-admin-body-strong text-fg-primary">
                        {t('savedReplies.welcome.title')}
                    </h2>
                    <p className="t-admin-caption text-fg-secondary">{t('savedReplies.welcome.body')}</p>
                </div>
                <Switch checked={draft.enabled} label={t('savedReplies.welcome.switch')} disabled={readOnly} onChange={(enabled) => set({ enabled })} />
            </div>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <Field label={t('savedReplies.welcome.new')} error={errors.new_reply_id}>
                    {({ id: fieldId, describedBy, invalid }) => (
                        <Select
                            id={fieldId}
                            value={draft.newId ?? ''}
                            disabled={readOnly}
                            aria-describedby={describedBy}
                            aria-invalid={invalid || undefined}
                            onChange={(e) => set({ newId: e.target.value === '' ? null : Number(e.target.value) })}
                        >
                            <option value="">{t('savedReplies.welcome.choose')}</option>
                            {missing(draft.newId) && <option value={draft.newId ?? ''}>{t('savedReplies.welcome.unavailable')}</option>}
                            {choices.map(option)}
                        </Select>
                    )}
                </Field>
                <Field label={t('savedReplies.welcome.returning')} error={errors.returning_reply_id}>
                    {({ id: fieldId, describedBy, invalid }) => (
                        <Select
                            id={fieldId}
                            value={draft.returningId ?? ''}
                            disabled={readOnly}
                            aria-describedby={describedBy}
                            aria-invalid={invalid || undefined}
                            onChange={(e) => set({ returningId: e.target.value === '' ? null : Number(e.target.value) })}
                        >
                            <option value="">{t('savedReplies.welcome.same')}</option>
                            {missing(draft.returningId) && <option value={draft.returningId ?? ''}>{t('savedReplies.welcome.unavailable')}</option>}
                            {choices.map(option)}
                        </Select>
                    )}
                </Field>
            </div>

            <Field label={t('savedReplies.welcome.again')} error={errors.quiet_hours}>
                {({ id: fieldId, describedBy, invalid }) => (
                    <div className="flex flex-wrap items-center gap-2">
                        <Input
                            id={fieldId}
                            type="number"
                            inputMode="numeric"
                            min={1}
                            step={1}
                            value={draft.amount}
                            disabled={readOnly}
                            aria-describedby={describedBy}
                            aria-invalid={invalid || undefined}
                            onChange={(e) => set({ amount: e.target.value })}
                            className="w-24 tabular"
                        />
                        <Select aria-label={t('savedReplies.welcome.unit')} value={draft.unit} disabled={readOnly} onChange={(e) => set({ unit: e.target.value as Unit })} className="w-35">
                            <option value="days">{t('savedReplies.welcome.unit.days')}</option>
                            <option value="hours">{t('savedReplies.welcome.unit.hours')}</option>
                        </Select>
                        <span className="t-admin-caption text-fg-secondary">{t('savedReplies.welcome.againHint')}</span>
                    </div>
                )}
            </Field>

            <fieldset className="flex flex-col gap-1.5">
                <legend className="mb-1.5 t-admin-body-strong text-fg-primary">{t('savedReplies.welcome.channels')}</legend>
                {/* Figma 736:65433: one channel per row. */}
                <div className="flex flex-col gap-2">
                    <label className="inline-flex items-center gap-2 t-admin-body text-fg-primary">
                        <input type="checkbox" checked={draft.whatsapp} disabled={readOnly} onChange={(e) => set({ whatsapp: e.target.checked })} className="size-4 shrink-0 accent-brand" />
                        {t('savedReplies.welcome.whatsapp')}
                    </label>
                    <label className="inline-flex items-center gap-2 t-admin-body text-fg-primary">
                        <input type="checkbox" checked={draft.messenger} disabled={readOnly} onChange={(e) => set({ messenger: e.target.checked })} className="size-4 shrink-0 accent-brand" />
                        {t('savedReplies.welcome.messenger')}
                    </label>
                    <label className="inline-flex items-center gap-2 t-admin-body text-fg-primary">
                        <input type="checkbox" checked={draft.instagram} disabled={readOnly} onChange={(e) => set({ instagram: e.target.checked })} className="size-4 shrink-0 accent-brand" />
                        {t('inboxInstagram.toggle')}
                    </label>
                </div>
                <p className="t-admin-caption text-fg-secondary">{t('savedReplies.welcome.channelsHint')}</p>
            </fieldset>

            <p className="rounded-xs bg-info-subtle px-3 py-2 t-admin-caption text-fg-primary">{t('savedReplies.welcome.note')}</p>

            {!readOnly && (
                <div className="flex justify-end">
                    <Button onClick={submit} disabled={save.isPending}>
                        {t('savedReplies.welcome.save')}
                    </Button>
                </div>
            )}
        </section>
    );
}
