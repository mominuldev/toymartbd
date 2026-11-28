import { Link } from 'react-router';
import { DeviceMobileIcon, DesktopIcon, DeviceTabletIcon, PhoneIcon, WhatsappLogoIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { buttonClass } from '@/components/ui/Button';
import { StatusChip } from '@/components/ui/StatusChip';
import type { ConversationDetail } from './api';
import { dhakaDayTime, dhakaTime, langProps } from './parts';

export type Visitor = NonNullable<ConversationDetail['visitor']>;

const deviceIcon = { mobile: DeviceMobileIcon, tablet: DeviceTabletIcon, desktop: DesktopIcon } as const;

/**
 * Figma B · 57 VISITOR panel (live chat only): presence, who they said they are (the phone masked
 * without customers.view_pii — the server sends the full number only to those who may see it), a
 * customer match that is never verified, Call / WhatsApp for staff who see the full number, and
 * the pages of this visit (paths only; the server never stores a query string).
 */
export function VisitorPanel({ visitor }: { visitor: Visitor }) {
    const { t, locale } = useI18n();
    const Device = visitor.device && visitor.device in deviceIcon ? deviceIcon[visitor.device as keyof typeof deviceIcon] : null;
    const presence = visitor.online
        ? { tone: 'success' as const, label: t('visitor.online') }
        : visitor.left_at
          ? { tone: 'neutral' as const, label: t('visitor.left', { time: dhakaTime(visitor.left_at, locale) }) }
          : { tone: 'neutral' as const, label: t('visitor.offline') };
    const name = visitor.name ? langProps(visitor.name) : null;
    const wa = visitor.phone ? visitor.phone.replace(/\D/g, '') : null;

    return (
        <section aria-label={t('visitor.title')} className="flex flex-col gap-4">
            <h2 className="t-admin-overline text-fg-secondary">{t('visitor.title')}</h2>
            <div className="flex flex-wrap items-center gap-2">
                <StatusChip tone={presence.tone} label={presence.label} />
                <span className="t-admin-caption text-fg-secondary">{visitor.returning ? t('visitor.returning', { n: visitor.visits }) : t('visitor.new')}</span>
            </div>
            {visitor.typing && (
                <p role="status" className="t-admin-caption-strong text-fg-brand">
                    {t('visitor.typing')}
                </p>
            )}

            <dl className="flex flex-col gap-1.5">
                {visitor.name || visitor.phone_masked ? (
                    <>
                        {visitor.name && name && (
                            <dd lang={name.lang} className={`t-admin-body-strong text-fg-primary ${name.className}`}>
                                {visitor.name}
                            </dd>
                        )}
                        {visitor.phone_masked && <dd className="t-admin-body tabular text-fg-primary">{visitor.phone ?? visitor.phone_masked}</dd>}
                    </>
                ) : (
                    <dd className="t-admin-caption text-fg-secondary">{t('visitor.anonymous')}</dd>
                )}
                <dd className="flex flex-wrap items-center gap-x-3 gap-y-1 t-admin-caption text-fg-secondary">
                    {Device && (
                        <span className="inline-flex items-center gap-1">
                            <Device size={14} aria-hidden />
                            {t(`visitor.device.${visitor.device}` as MessageKey)}
                        </span>
                    )}
                    <span>{t(visitor.locale === 'en' ? 'visitor.locale.en' : 'visitor.locale.bn')}</span>
                </dd>
            </dl>

            {visitor.customer && (
                <div className="flex items-center justify-between gap-2 rounded-md bg-warning-subtle px-3 py-2">
                    <span className="t-admin-caption text-fg-primary">{t('visitor.matches')}</span>
                    <Link to={`/customers/${visitor.customer.id}`} className="shrink-0 t-admin-caption-strong text-fg-brand hover:underline">
                        {t('visitor.openCustomer')}
                    </Link>
                </div>
            )}

            {visitor.phone && wa && (
                <div className="flex flex-col gap-2">
                    <div className="flex gap-2">
                        <a href={`tel:${visitor.phone}`} className={`${buttonClass('outline', 'sm')} gap-1.5`}>
                            <PhoneIcon size={16} aria-hidden />
                            {t('visitor.call')}
                        </a>
                        <a href={`https://wa.me/${wa}`} target="_blank" rel="noreferrer noopener" className={`${buttonClass('outline', 'sm')} gap-1.5`}>
                            <WhatsappLogoIcon size={16} aria-hidden />
                            {t('visitor.whatsapp')}
                        </a>
                    </div>
                    <p className="t-admin-caption text-fg-tertiary">{t('visitor.contactNote')}</p>
                </div>
            )}

            {visitor.left_message_at && <p className="t-admin-caption text-fg-secondary">{t('visitor.leftMessage', { time: dhakaDayTime(visitor.left_message_at, locale) })}</p>}

            <dl className="flex flex-col gap-2 rounded-md bg-subtle px-3 py-2.5">
                <dt className="t-admin-overline text-fg-secondary">{t('visitor.now')}</dt>
                <Row label={t('visitor.page')} value={visitor.online ? visitor.current_page : null} />
                <Row label={t('visitor.source')} value={visitor.source} />
                <Row label={t('visitor.startedOn')} value={visitor.started_on.path} />
            </dl>

            <section className="flex flex-col gap-2">
                <h3 className="t-admin-overline text-fg-secondary">{t('visitor.pages')}</h3>
                {visitor.pages.length === 0 ? (
                    <p className="t-admin-caption text-fg-tertiary">{t('visitor.noPages')}</p>
                ) : (
                    <ol className="flex flex-col gap-1">
                        {[...visitor.pages].reverse().map((p, i) => (
                            <li key={`${p.path}-${p.at}-${i}`} className="flex items-baseline justify-between gap-2 t-admin-caption">
                                <span className="min-w-0 truncate font-mono text-fg-primary">{p.path}</span>
                                <span className="shrink-0 tabular text-fg-tertiary">{dhakaTime(p.at, locale)}</span>
                            </li>
                        ))}
                    </ol>
                )}
            </section>
        </section>
    );
}

function Row({ label, value }: { label: string; value: string | null }) {
    return (
        <div className="flex items-baseline justify-between gap-3">
            <dt className="shrink-0 t-admin-caption text-fg-secondary">{label}</dt>
            <dd className="min-w-0 truncate font-mono t-admin-caption text-fg-primary">{value ?? '—'}</dd>
        </div>
    );
}
