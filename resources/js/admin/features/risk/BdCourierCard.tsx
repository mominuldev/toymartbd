import { useEffect, useState } from 'react';
import { CheckCircleIcon, ShieldCheckIcon, TrashIcon, WarningIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { can, useMe } from '@/features/auth/api';
import { Switch } from '@/features/settings/messaging/Switch';
import { Button } from '@/components/ui/Button';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { StatusChip } from '@/components/ui/StatusChip';
import { useToast } from '@/components/ui/Toast';
import { ApiError } from '@/lib/api';
import { useBdCourierAccount, useRemoveBdCourier, useSaveBdCourier, useSaveFraudCheckSettings, useTestBdCourier, type BdCourierTest } from './api';
import { cardClass, dhakaTime, Meter } from './parts';

/**
 * Risk rules › Courier fraud check — BD Courier (Figma "B · 40 Risk rules · V2", card 812:79687).
 * Only BD Courier's own API key is stored — never a courier portal login (rule 24a) — encrypted,
 * shown as its last four characters (rule 20). The switch lets the connected couriers' own
 * official checks stand in when BD Courier cannot answer (owner request 2026-12-19). Reads need
 * risk.view; writes risk.manage_rules.
 */
export function BdCourierCard() {
    const { t, locale } = useI18n();
    const { notify } = useToast();
    const { data: me } = useMe();
    const editable = can(me, 'risk.manage_rules');
    const account = useBdCourierAccount();
    const save = useSaveBdCourier();
    const remove = useRemoveBdCourier();
    const test = useTestBdCourier();
    const settings = useSaveFraudCheckSettings();
    const [key, setKey] = useState('');
    const [baseUrl, setBaseUrl] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [confirming, setConfirming] = useState(false);
    const [result, setResult] = useState<BdCourierTest | null>(null);

    useEffect(() => {
        if (account.data) setBaseUrl(account.data.base_url ?? account.data.default_base_url);
    }, [account.data]);

    if (!account.data) return null;
    const a = account.data;
    const input = () => ({ ...(key.trim() !== '' ? { api_key: key.trim() } : {}), base_url: baseUrl.trim() || null });
    const fail = (e: unknown) => {
        if (e instanceof ApiError && e.problem.errors) setErrors(Object.fromEntries(e.problem.errors.map((x) => [x.field, x.message])));
        else notify(t('risk.error'), 'danger');
    };
    const plan = result?.plan;

    return (
        <section id="bdcourier" className={cardClass} aria-labelledby="bdcourier-title">
            <div className="flex items-start gap-3">
                <span aria-hidden className="grid size-9 shrink-0 place-items-center rounded-sm bg-brand-subtle text-fg-brand">
                    <ShieldCheckIcon size={20} />
                </span>
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <h2 id="bdcourier-title" className="t-admin-section text-fg-primary">
                        {t('fraud.account.title')}
                    </h2>
                    <p className="t-admin-caption text-fg-secondary">{t('fraud.account.body')}</p>
                </div>
                <StatusChip label={t(a.connected ? 'fraud.account.connected' : 'fraud.account.notConnected')} tone={a.connected ? 'success' : 'neutral'} />
            </div>

            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                <Field
                    label={t('fraud.account.key')}
                    hint={a.connected ? t('fraud.account.keyHintSaved', { when: a.updated_at ? dhakaTime(a.updated_at, locale) : '—' }) : t('fraud.account.keyHintNew')}
                    error={errors.api_key}
                >
                    {({ id, describedBy, invalid }) => (
                        <Input id={id} aria-describedby={describedBy} aria-invalid={invalid || undefined} type="password" autoComplete="off" value={key} placeholder={a.key_hint ?? ''} onChange={(e) => setKey(e.target.value)} disabled={!editable} />
                    )}
                </Field>
                <Field label={t('fraud.account.baseUrl')} hint={t('fraud.account.baseUrlHint')} error={errors.base_url}>
                    {({ id, describedBy, invalid }) => (
                        <Input id={id} aria-describedby={describedBy} aria-invalid={invalid || undefined} type="url" inputMode="url" value={baseUrl} onChange={(e) => setBaseUrl(e.target.value)} disabled={!editable} />
                    )}
                </Field>
            </div>

            {result && (
                <div className="grid grid-cols-1 gap-4 md:grid-cols-[3fr_2fr]">
                    {plan && !plan.active ? (
                        <div className="flex items-start gap-2 rounded-md bg-warning-subtle p-4">
                            <WarningIcon size={18} aria-hidden className="mt-0.5 shrink-0 text-feedback-warning" />
                            <div className="flex flex-col gap-0.5">
                                <p className="t-admin-body-strong text-fg-primary">{t('fraud.account.noPlan')}</p>
                                <p className="t-admin-caption text-fg-secondary">{t('fraud.account.noPlanBody')}</p>
                            </div>
                        </div>
                    ) : plan && plan.call_limit !== null ? (
                        <div className="flex flex-col gap-2 rounded-md bg-subtle p-4">
                            <p className="t-admin-overline text-fg-secondary">{t('fraud.account.plan')}</p>
                            <p className="t-admin-caption tabular text-fg-secondary">
                                <span className="t-admin-body-strong text-fg-primary">{plan.name ?? '—'}</span>{' '}
                                {t('fraud.account.planUsage', { used: plan.calls_used ?? 0, limit: plan.call_limit, left: plan.calls_left ?? 0 })}
                                {plan.expires_at ? ` · ${t('fraud.account.planRenews', { when: dhakaTime(plan.expires_at, locale) })}` : ''}
                            </p>
                            <Meter percent={plan.call_limit > 0 ? ((plan.calls_used ?? 0) / plan.call_limit) * 100 : 0} tone="bg-brand" size="md" />
                            <p className="t-admin-caption text-fg-secondary">{t('fraud.account.planNote')}</p>
                        </div>
                    ) : (
                        <span />
                    )}
                    <div role="status" className={`flex items-start gap-2 rounded-md p-4 ${result.ok ? 'bg-success-subtle' : 'bg-warning-subtle'}`}>
                        {result.ok ? (
                            <CheckCircleIcon size={18} aria-hidden className="mt-0.5 shrink-0 text-feedback-success" />
                        ) : (
                            <WarningIcon size={18} aria-hidden className="mt-0.5 shrink-0 text-feedback-warning" />
                        )}
                        <div className="flex flex-col gap-0.5">
                            <p className="t-admin-body-strong text-fg-primary">{t(`fraud.account.test.${result.ok ? 'ok' : (result.reason ?? 'provider_error')}` as MessageKey)}</p>
                            {result.ok && <p className="t-admin-caption text-fg-secondary">{t('fraud.account.test.okBody', { when: dhakaTime(result.tested_at, locale) })}</p>}
                        </div>
                    </div>
                </div>
            )}

            <div className="flex items-start gap-3 border-t border-line-default pt-4">
                <div className="flex flex-1 flex-col gap-0.5">
                    <p id="bdcourier-fallback" className="t-admin-body-strong text-fg-primary">
                        {t('fraud.account.fallback')}
                    </p>
                    <p className="t-admin-caption text-fg-secondary">{t('fraud.account.fallbackBody')}</p>
                </div>
                {editable ? (
                    <Switch
                        checked={a.use_courier_checks}
                        label={t('fraud.account.fallback')}
                        onChange={(value) => settings.mutate({ use_courier_checks: value }, { onSuccess: () => notify(t('fraud.account.fallbackSaved')), onError: fail })}
                    />
                ) : (
                    <StatusChip label={t(a.use_courier_checks ? 'fraud.account.connected' : 'fraud.account.notConnected')} tone={a.use_courier_checks ? 'success' : 'neutral'} />
                )}
            </div>

            {editable && (
                <div className="flex flex-wrap items-center gap-2">
                    {a.connected && (
                        <Button variant="ghost" onClick={() => setConfirming(true)}>
                            <TrashIcon size={16} aria-hidden />
                            {t('fraud.account.remove')}
                        </Button>
                    )}
                    <span className="flex-1" />
                    <Button variant="outline" disabled={test.isPending} onClick={() => test.mutate(input(), { onSuccess: setResult, onError: fail })}>
                        {t('fraud.account.test')}
                    </Button>
                    <Button
                        disabled={save.isPending || (!a.connected && key.trim() === '')}
                        onClick={() =>
                            save.mutate(input(), {
                                onSuccess: () => (setKey(''), setErrors({}), notify(t('fraud.account.saved'))),
                                onError: fail,
                            })
                        }
                    >
                        {t('fraud.account.save')}
                    </Button>
                </div>
            )}

            <ConfirmDialog
                open={confirming}
                title={t('fraud.account.remove')}
                body={t('fraud.account.removeConfirm')}
                confirmLabel={t('fraud.account.remove')}
                pending={remove.isPending}
                onClose={() => setConfirming(false)}
                onConfirm={() =>
                    remove.mutate(undefined, {
                        onSuccess: () => (setConfirming(false), setResult(null), notify(t('fraud.account.removed'))),
                        onError: fail,
                    })
                }
            />
        </section>
    );
}
