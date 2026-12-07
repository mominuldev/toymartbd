import type { ComponentType, ReactNode } from 'react';
import { ArrowClockwiseIcon, ChatTextIcon, CoinsIcon, WalletIcon, type IconProps } from '@phosphor-icons/react';
import { ApiError } from '@/lib/api';
import { formatMoney } from '@/lib/money';
import { timeAgo } from '@/lib/format';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { IconButton } from '@/components/ui/IconButton';
import { StatusChip, type StatusTone } from '@/components/ui/StatusChip';
import { useSmsBalance, type MessagingSettings } from './api';

type ReveField = 'base_url' | 'sender_id' | 'api_key' | 'secret_key';

/** Which REVE details are still missing from the SAVED settings (what the driver sends with). */
export function missingReveFields(s: MessagingSettings): ReveField[] {
    const missing: ReveField[] = [];
    if (!s.reve_base_url) missing.push('base_url');
    if (!s.reve_sender_id) missing.push('sender_id');
    if (!s.reve_api_key_set) missing.push('api_key');
    if (!s.reve_secret_key_set) missing.push('secret_key');
    return missing;
}

/**
 * The SMS tab's top row: is SMS going out, the provider's balance, and our tariff. Reads the
 * saved settings, so it says what is live, not what is being typed.
 */
export function SmsOverview({ settings }: { settings: MessagingSettings }) {
    const { t } = useI18n();
    const driver = settings.sms_driver;
    const missing = driver === 'reve' ? missingReveFields(settings) : [];

    const status: { label: string; tone: StatusTone; hint: string } =
        driver === 'reve'
            ? missing.length === 0
                ? {
                      label: t('messaging.status.ready'),
                      tone: 'success',
                      hint: t('messaging.status.readyHint'),
                  }
                : {
                      label: t('messaging.status.setup'),
                      tone: 'warning',
                      hint: t('messaging.status.setupHint', {
                          missing: missing.map((field) => t(`messaging.missing.${field}` as MessageKey)).join(', '),
                      }),
                  }
            : driver === 'sms_net_bd'
            ? {
                  label: t('messaging.status.unverified'),
                  tone: 'warning',
                  hint: t('messaging.status.unverifiedHint'),
              }
            : {
                  label: t('messaging.status.off'),
                  tone: 'neutral',
                  hint: t('messaging.status.offHint'),
              };

    return (
        <section aria-label={t('messaging.overview')} className="grid gap-4 md:grid-cols-3">
            <OverviewCard icon={ChatTextIcon} label={t('messaging.status.provider')} hint={status.hint}>
                <span className="flex min-w-0 flex-wrap items-center gap-2">
                    <span className="t-admin-card-title truncate text-fg-primary">{t(`messaging.driver.${driver}` as MessageKey)}</span>
                    <StatusChip label={status.label} tone={status.tone} />
                </span>
            </OverviewCard>
            <BalanceCard driver={driver} />
            <OverviewCard icon={CoinsIcon} label={t('messaging.rate.title')} hint={t('messaging.rate.hint')}>
                <span className="t-admin-num-lg tabular text-fg-primary">
                    {t('messaging.rate.value', {
                        rate: formatMoney(settings.sms_cost_per_segment, 'fixed'),
                    })}
                </span>
            </OverviewCard>
        </section>
    );
}

function BalanceCard({ driver }: { driver: string }) {
    const { t, locale } = useI18n();
    const balance = useSmsBalance(true);
    const data = balance.data;
    const busy = balance.isFetching;

    let value: ReactNode;
    let hint: ReactNode;
    if (balance.isError) {
        value = t('messaging.balance.unavailable');
        hint =
            balance.error instanceof ApiError && balance.error.status === 429
                ? t('messaging.balance.tooMany')
                : balance.error instanceof ApiError
                ? balance.error.problem.title
                : t('error.title');
    } else if (!data) {
        value = <span className="text-fg-tertiary">{t('messaging.balance.checking')}</span>;
        hint = ' ';
    } else if (data.status === 'available' && data.amount !== null) {
        value = formatMoney(data.amount, 'auto');
        hint = t('messaging.balance.source', {
            when: timeAgo(data.checked_at, locale),
        });
    } else if (data.status === 'not_configured') {
        value = t('messaging.balance.notConfigured');
        hint = t('messaging.balance.notConfiguredHint');
    } else if (data.status === 'unavailable') {
        value = t('messaging.balance.unavailable');
        hint = data.error ?? t('error.title');
    } else {
        value = t('messaging.balance.unsupported');
        hint = t('messaging.balance.unsupportedHint');
    }
    const muted = !(data?.status === 'available') || balance.isError;

    return (
        <OverviewCard
            icon={WalletIcon}
            label={t('messaging.balance.title')}
            hint={<span aria-live="polite">{hint}</span>}
            aside={
                driver === 'reve' && (
                    <IconButton size="sm" aria-label={t('messaging.balance.refresh')} title={t('messaging.balance.refresh')} disabled={busy} onClick={() => void balance.refetch()}>
                        <ArrowClockwiseIcon size={16} aria-hidden className={busy ? 'animate-spin motion-reduce:animate-none' : ''} />
                    </IconButton>
                )
            }
        >
            <span data-testid="sms-balance" className={muted ? 't-admin-card-title text-fg-secondary' : 't-admin-num-lg tabular text-fg-primary'}>
                {value}
            </span>
        </OverviewCard>
    );
}

function OverviewCard({ icon: Icon, label, hint, aside, children }: { icon: ComponentType<IconProps>; label: string; hint: ReactNode; aside?: ReactNode; children: ReactNode }) {
    return (
        <div className="flex min-w-0 flex-col gap-2 rounded-md border border-line-default bg-surface p-4 shadow-e1">
            <span className="flex items-center gap-2">
                <span aria-hidden className="grid size-8 shrink-0 place-items-center rounded-sm bg-brand-subtle text-fg-brand">
                    <Icon size={16} weight="fill" />
                </span>
                <span className="min-w-0 flex-1 truncate t-admin-overline text-fg-secondary">{label}</span>
                {aside}
            </span>
            {children}
            <span className="t-admin-caption text-fg-secondary">{hint}</span>
        </div>
    );
}
