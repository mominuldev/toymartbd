import { useId, useState, type ReactNode } from 'react';
import { updateInboxFollowUpSettingsRequestSchema } from '@toymart/api-types/zod';
import { ApiError } from '@/lib/api';
import { useI18n } from '@/i18n/I18nProvider';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { QueryError } from '@/components/ui/QueryError';
import { Select } from '@/components/ui/Select';
import { useToast } from '@/components/ui/Toast';
import { Switch } from '@/features/ai/settings/AiSettingsPage';
import type { SavedReply } from '../savedReplies/api';
import { useFollowUpSettings, useSaveFollowUpSettings, type FollowUpSettings, type FollowUpSettingsInput } from './api';

type ReplyField = 'hot.first_reply_id' | 'hot.second_reply_id' | 'warm.reply_id';
type Errors = Partial<Record<ReplyField, string>>;

/**
 * Inbox › Follow-ups settings (F8): the switch, which shared saved reply goes at 3 h and 20 h to a hot
 * customer and at 20 h to a warm one, and the channels. The server judges and sends; this card only
 * edits the settings.
 */
export function FollowUpSettingsCard({ replies }: { replies: SavedReply[] }) {
    const settings = useFollowUpSettings();

    if (settings.isError) return <QueryError error={settings.error} onRetry={() => void settings.refetch()} />;
    if (settings.isPending) return <div className="h-80 animate-pulse rounded-lg bg-subtle" aria-busy="true" />;
    return <SettingsForm key={JSON.stringify(settings.data)} settings={settings.data} replies={replies} />;
}

function SettingsForm({ settings, replies }: { settings: FollowUpSettings; replies: SavedReply[] }) {
    const { t } = useI18n();
    const id = useId();
    const { notify } = useToast();
    const save = useSaveFollowUpSettings();
    const [draft, setDraft] = useState<FollowUpSettingsInput>(() => ({ enabled: settings.enabled, hot: settings.hot, warm: settings.warm, channels: settings.channels }));
    const [errors, setErrors] = useState<Errors>({});
    const readOnly = !settings.can_update;

    // Only the team's live replies can go by themselves; a private or archived one is never offered.
    const choices = replies.filter((r) => r.shared && !r.archived);
    const missing = (value: number | null | undefined) => value != null && !choices.some((r) => r.id === value);
    const toId = (value: string): number | null => (value === '' ? null : Number(value));

    const submit = () => {
        const next: Errors = {};
        if (draft.enabled && draft.hot.enabled && draft.hot.first_reply_id == null) next['hot.first_reply_id'] = t('inboxFollowUps.settings.error.reply');
        if (draft.enabled && draft.warm.enabled && draft.warm.reply_id == null) next['warm.reply_id'] = t('inboxFollowUps.settings.error.reply');
        const parsed = updateInboxFollowUpSettingsRequestSchema.safeParse(draft);
        if (!parsed.success || Object.keys(next).length > 0) {
            setErrors(next);
            if (Object.keys(next).length === 0) notify(t('inboxFollowUps.settings.failed'), 'danger');
            return;
        }
        setErrors({});
        save.mutate(parsed.data, {
            onSuccess: () => notify(t('inboxFollowUps.settings.saved')),
            onError: (e) => {
                if (e instanceof ApiError && e.problem.errors) setErrors(Object.fromEntries(e.problem.errors.map((x) => [x.field, x.message])) as Errors);
                else notify(e instanceof ApiError ? (e.problem.detail ?? t('inboxFollowUps.settings.failed')) : t('inboxFollowUps.settings.failed'), 'danger');
            },
        });
    };

    const replySelect = (label: string, field: ReplyField, value: number | null | undefined, empty: string, onChange: (v: number | null) => void) => (
        <Field label={label} error={errors[field]}>
            {({ id: fieldId, describedBy, invalid }) => (
                <Select id={fieldId} value={value ?? ''} disabled={readOnly} aria-describedby={describedBy} aria-invalid={invalid || undefined} onChange={(e) => onChange(toId(e.target.value))}>
                    <option value="">{empty}</option>
                    {missing(value) && <option value={value ?? ''}>{t('inboxFollowUps.settings.unavailable')}</option>}
                    {choices.map((r) => (
                        <option key={r.id} value={r.id}>
                            {t('inboxFollowUps.settings.option', { name: r.name, shortcut: r.shortcut })}
                        </option>
                    ))}
                </Select>
            )}
        </Field>
    );

    return (
        <section aria-labelledby={`${id}-title`} className="flex flex-col gap-4 rounded-lg border border-line-default bg-surface px-5 py-4 shadow-e1">
            <div className="flex items-start justify-between gap-4">
                <div className="flex min-w-0 flex-col gap-0.5">
                    <h2 id={`${id}-title`} className="t-admin-body-strong text-fg-primary">
                        {t('inboxFollowUps.settings.title')}
                    </h2>
                    <p className="t-admin-caption text-fg-secondary">{t('inboxFollowUps.settings.body')}</p>
                </div>
                <Switch checked={draft.enabled} label={t('inboxFollowUps.settings.switch')} disabled={readOnly} onChange={(enabled) => setDraft((d) => ({ ...d, enabled }))} />
            </div>

            <Temperature
                title={t('inboxFollowUps.settings.hot')}
                hint={t('inboxFollowUps.settings.hotHint')}
                switchLabel={t('inboxFollowUps.settings.hotSwitch')}
                checked={draft.hot.enabled}
                disabled={readOnly}
                onToggle={(enabled) => setDraft((d) => ({ ...d, hot: { ...d.hot, enabled } }))}
            >
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    {replySelect(t('inboxFollowUps.settings.hotFirst'), 'hot.first_reply_id', draft.hot.first_reply_id, t('inboxFollowUps.settings.choose'), (v) =>
                        setDraft((d) => ({ ...d, hot: { ...d.hot, first_reply_id: v } })),
                    )}
                    {replySelect(t('inboxFollowUps.settings.hotSecond'), 'hot.second_reply_id', draft.hot.second_reply_id, t('inboxFollowUps.settings.noSecond'), (v) =>
                        setDraft((d) => ({ ...d, hot: { ...d.hot, second_reply_id: v } })),
                    )}
                </div>
            </Temperature>

            <Temperature
                title={t('inboxFollowUps.settings.warm')}
                hint={t('inboxFollowUps.settings.warmHint')}
                switchLabel={t('inboxFollowUps.settings.warmSwitch')}
                checked={draft.warm.enabled}
                disabled={readOnly}
                onToggle={(enabled) => setDraft((d) => ({ ...d, warm: { ...d.warm, enabled } }))}
            >
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    {replySelect(t('inboxFollowUps.settings.warmReply'), 'warm.reply_id', draft.warm.reply_id, t('inboxFollowUps.settings.choose'), (v) =>
                        setDraft((d) => ({ ...d, warm: { ...d.warm, reply_id: v } })),
                    )}
                </div>
            </Temperature>

            <fieldset className="flex flex-col gap-1.5">
                <legend className="mb-1.5 t-admin-body-strong text-fg-primary">{t('inboxFollowUps.settings.channels')}</legend>
                <div className="flex flex-col gap-2">
                    <label className="inline-flex items-center gap-2 t-admin-body text-fg-primary">
                        <input
                            type="checkbox"
                            checked={draft.channels.whatsapp}
                            disabled={readOnly}
                            onChange={(e) => setDraft((d) => ({ ...d, channels: { ...d.channels, whatsapp: e.target.checked } }))}
                            className="size-4 shrink-0 accent-brand"
                        />
                        {t('inboxFollowUps.settings.whatsapp')}
                    </label>
                    <label className="inline-flex items-center gap-2 t-admin-body text-fg-primary">
                        <input
                            type="checkbox"
                            checked={draft.channels.messenger}
                            disabled={readOnly}
                            onChange={(e) => setDraft((d) => ({ ...d, channels: { ...d.channels, messenger: e.target.checked } }))}
                            className="size-4 shrink-0 accent-brand"
                        />
                        {t('inboxFollowUps.settings.messenger')}
                    </label>
                    <label className="inline-flex items-center gap-2 t-admin-body text-fg-primary">
                        <input
                            type="checkbox"
                            checked={draft.channels.instagram ?? false}
                            disabled={readOnly}
                            onChange={(e) => setDraft((d) => ({ ...d, channels: { ...d.channels, instagram: e.target.checked } }))}
                            className="size-4 shrink-0 accent-brand"
                        />
                        {t('inboxInstagram.toggle')}
                    </label>
                </div>
            </fieldset>

            <p className="rounded-xs bg-info-subtle px-3 py-2 t-admin-caption text-fg-primary">{t('inboxFollowUps.settings.note')}</p>

            {!readOnly && (
                <div className="flex justify-end">
                    <Button onClick={submit} disabled={save.isPending}>
                        {t('inboxFollowUps.settings.save')}
                    </Button>
                </div>
            )}
        </section>
    );
}

function Temperature({
    title,
    hint,
    switchLabel,
    checked,
    disabled,
    onToggle,
    children,
}: {
    title: string;
    hint: string;
    switchLabel: string;
    checked: boolean;
    disabled: boolean;
    onToggle: (value: boolean) => void;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-3 border-t border-line-default pt-4">
            <div className="flex items-start justify-between gap-4">
                <div className="flex min-w-0 flex-col gap-0.5">
                    <h3 className="t-admin-body-strong text-fg-primary">{title}</h3>
                    <p className="t-admin-caption text-fg-secondary">{hint}</p>
                </div>
                <Switch checked={checked} label={switchLabel} disabled={disabled} onChange={onToggle} />
            </div>
            {children}
        </div>
    );
}
