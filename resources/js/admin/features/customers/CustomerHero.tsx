import { useState, type ComponentType, type ReactNode } from 'react';
import { Link } from 'react-router';
import {
    CalendarBlankIcon,
    ChatCircleTextIcon,
    EnvelopeSimpleIcon,
    EyeIcon,
    EyeSlashIcon,
    InfoIcon,
    LockSimpleIcon,
    MapPinIcon,
    PencilSimpleIcon,
    PhoneIcon,
    PlusIcon,
    PushPinIcon,
    SealCheckIcon,
    StorefrontIcon,
    TranslateIcon,
    WhatsappLogoIcon,
    type IconProps,
} from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import type { MessageKey } from '@/i18n/messages';
import { can, type Me } from '@/features/auth/api';
import { Button, buttonClass } from '@/components/ui/Button';
import { ActionMenu, type ActionMenuItem } from '@/components/ui/ActionMenu';
import { StatusChip } from '@/components/ui/StatusChip';
import { Tag, type TagTone } from '@/components/ui/Tag';
import type { CustomerProfile } from './api';
import { callLink, dhakaDayYear, hiddenEmail, hiddenPhone, initials, localPhone, whatsAppLink } from './format';
import { segmentLabel } from './parts';

/** Free tags cycle the storefront pastels (Figma Tag 185:92: meaning is in the word, never the colour). */
const tagTones: TagTone[] = ['mint', 'peach', 'sky', 'butter', 'pink'];

/** "Mirpur, Dhaka" — the default address's upazila (or area) and district. */
export function customerArea(c: CustomerProfile, locale: string): string | null {
    const a = c.addresses[0];
    if (!a) return null;
    const district = locale === 'bn' && a.district_bn ? a.district_bn : a.district;
    return [a.upazila ?? a.area, district].filter(Boolean).join(', ') || null;
}

/** The phone as this viewer may see it now: the server's mask without customers.view_pii, else hidden until Show. */
export function shownPhone(c: CustomerProfile, revealed: boolean): string {
    if (c.pii_masked) return c.phone;
    return revealed ? localPhone(c.phone) : hiddenPhone(c.phone);
}

/**
 * Customer hero (Figma B · 55 704:60044; 390: 706:60479). Identity with segment and status
 * chips; the phone masked — staff with customers.view_pii press Show, everyone else sees the
 * server's mask and "Hidden for your role" (rule 20); has-account, source, language, customer
 * since and area; tags; quick actions (Call and WhatsApp are plain tel: / wa.me links, only with
 * the full number — otherwise the Inbox); and the pinned note.
 */
export function CustomerHero({
    customer: c,
    me,
    inboxConversationId,
    onAddNote,
    onOpenNotes,
}: {
    customer: CustomerProfile;
    me: Me | null | undefined;
    /** The customer's latest Inbox conversation, for the "Inbox" action when the number is hidden. */
    inboxConversationId: number | null;
    onAddNote: () => void;
    onOpenNotes: () => void;
}) {
    const { t, locale } = useI18n();
    const [revealed, setRevealed] = useState(false);
    const phone = shownPhone(c, revealed);
    const email = c.email === null ? null : c.pii_masked || revealed ? c.email : hiddenEmail(c.email);
    const call = c.pii_masked ? null : callLink(c.phone);
    const whatsApp = c.pii_masked ? null : whatsAppLink(c.phone);
    const area = customerArea(c, locale);
    const canInbox = can(me, 'inbox.view');
    const inboxTo = inboxConversationId === null ? '/inbox' : `/inbox/${inboxConversationId}`;
    const more: ActionMenuItem[] = [
        ...(can(me, 'risk.view') && !c.pii_masked ? [{ key: 'lookup', label: t('customers.profile.lookup'), to: `/risk/lookup?phone=${encodeURIComponent(c.phone)}` }] : []),
        ...(canInbox && !c.pii_masked ? [{ key: 'inbox', label: t('customerDetail.action.inbox'), to: inboxTo }] : []),
        ...(can(me, 'orders.view') ? [{ key: 'orders', label: t('customerDetail.action.allOrders'), to: ordersBoardPath(c) }] : []),
    ];

    return (
        <section aria-labelledby="customer-name" className="flex flex-col gap-4 rounded-md border border-line-default bg-surface px-6 py-5 shadow-e1 max-sm:gap-3 max-sm:p-4">
            <div className="flex flex-wrap items-start gap-4 max-sm:gap-3">
                <span
                    aria-hidden
                    className="grid size-20 shrink-0 place-items-center rounded-full border border-line-default font-display-latin text-3xl/none font-bold text-fg-primary max-sm:size-14 max-sm:text-xl/none"
                >
                    {initials(c.name)}
                </span>

                <div className="flex min-w-0 flex-1 basis-60 flex-col gap-1.5 max-sm:gap-1">
                    <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                        <h1 id="customer-name" className="t-admin-page-title text-fg-primary max-sm:basis-full max-sm:t-admin-card-title">
                            {c.name}
                        </h1>
                        <StatusChip label={t(segmentLabel(c.segment))} showIcon={false} />
                        <StatusChip label={t(c.status === 'blocked' ? 'customerDetail.status.blocked' : 'customerDetail.status.active')} tone={c.status === 'blocked' ? 'danger' : 'success'} />
                    </div>

                    {/* 390 (706:60504): one caption line instead of the contact, meta and tag lines. */}
                    <p className="t-admin-caption tabular text-fg-secondary sm:hidden">{[phone, area].filter(Boolean).join(' · ')}</p>

                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 max-sm:hidden">
                        <span className="inline-flex items-center gap-1.5">
                            <PhoneIcon size={14} aria-hidden className="shrink-0 text-fg-secondary" />
                            <span className="t-admin-body-strong tabular text-fg-primary" data-testid="customer-phone">
                                {phone}
                            </span>
                            {c.pii_masked ? (
                                <span className="inline-flex items-center gap-1 rounded-full bg-subtle px-2 py-0.5 t-admin-caption-strong text-fg-secondary">
                                    <LockSimpleIcon size={12} aria-hidden />
                                    {t('customerDetail.hiddenForRole')}
                                </span>
                            ) : (
                                <button
                                    type="button"
                                    aria-pressed={revealed}
                                    onClick={() => setRevealed((v) => !v)}
                                    className="inline-flex items-center gap-1 rounded-full bg-subtle px-2 py-0.5 t-admin-caption-strong text-fg-secondary hover:text-fg-primary"
                                >
                                    {revealed ? <EyeSlashIcon size={12} aria-hidden /> : <EyeIcon size={12} aria-hidden />}
                                    {t(revealed ? 'customerDetail.hide' : 'customerDetail.show')}
                                </button>
                            )}
                        </span>
                        {email && (
                            <span className="inline-flex items-center gap-1.5 t-admin-body text-fg-secondary">
                                <EnvelopeSimpleIcon size={14} aria-hidden className="shrink-0" />
                                {email}
                            </span>
                        )}
                        <span className="inline-flex items-center gap-1.5 t-admin-body text-fg-secondary">
                            <SealCheckIcon size={14} aria-hidden className={`shrink-0 ${c.has_account ? 'text-feedback-success' : ''}`} />
                            {t(c.has_account ? 'customerDetail.account.yes' : 'customerDetail.account.no')}
                        </span>
                    </div>

                    <ul className="flex flex-wrap items-center gap-2 max-sm:hidden" aria-label={t('customerDetail.metaLabel')}>
                        <Meta icon={StorefrontIcon}>{t(`customerDetail.source.${c.source}` as MessageKey)}</Meta>
                        <Meta icon={TranslateIcon}>
                            {t('customerDetail.prefers')}{' '}
                            <span lang={c.preferred_language} className={c.preferred_language === 'bn' ? 'lang-bn' : undefined}>
                                {t(`customerDetail.languageName.${c.preferred_language}` as MessageKey)}
                            </span>
                        </Meta>
                        {c.created_at && <Meta icon={CalendarBlankIcon}>{t('customerDetail.since', { date: dhakaDayYear(c.created_at, locale) })}</Meta>}
                        {area && <Meta icon={MapPinIcon}>{area}</Meta>}
                    </ul>

                    {(c.tags.length > 0 || c.children_count > 0) && (
                        <div className="flex flex-wrap items-center gap-1.5 max-sm:hidden">
                            {c.tags.map((tag, i) => (
                                <Tag key={tag} label={tag} tone={tagTones[i % tagTones.length]} />
                            ))}
                            {c.children_count > 0 && <Tag label={t(c.children_count === 1 ? 'customers.kids.tagOne' : 'customers.kids.tag', { count: c.children_count })} tone="lavender" />}
                        </div>
                    )}
                </div>

                <div className="flex shrink-0 flex-wrap items-start gap-2 max-sm:w-full max-sm:flex-nowrap">
                    {call && (
                        <a href={call} className={`${buttonClass('outline')} max-sm:flex-1 max-sm:shrink`}>
                            <PhoneIcon size={16} aria-hidden />
                            {t('customerDetail.action.call')}
                        </a>
                    )}
                    {whatsApp && (
                        <a href={whatsApp} target="_blank" rel="noopener noreferrer" className={`${buttonClass('outline')} max-sm:flex-1 max-sm:shrink`}>
                            <WhatsappLogoIcon size={16} aria-hidden />
                            {t('customerDetail.action.whatsApp')}
                        </a>
                    )}
                    {c.pii_masked && canInbox && (
                        <Link to={inboxTo} className={`${buttonClass('outline')} max-sm:flex-1 max-sm:shrink`}>
                            <ChatCircleTextIcon size={16} aria-hidden />
                            {t('customerDetail.action.inbox')}
                        </Link>
                    )}
                    {can(me, 'customers.update') && (
                        <Button variant="outline" onClick={onAddNote} className="max-sm:hidden">
                            <PencilSimpleIcon size={16} aria-hidden />
                            {t('customerDetail.action.addNote')}
                        </Button>
                    )}
                    {can(me, 'orders.create') && (
                        <Link to={`/orders/new?customer_id=${c.id}`} className={`${buttonClass('primary')} max-sm:flex-1 max-sm:shrink`}>
                            <PlusIcon size={16} aria-hidden />
                            <span className="max-sm:hidden">{t('customerDetail.action.newOrder')}</span>
                            <span className="sm:hidden">{t('customerDetail.action.order')}</span>
                        </Link>
                    )}
                    {more.length > 0 && (
                        <span className="max-sm:hidden">
                            <ActionMenu label={t('customerDetail.action.more')} items={more} variant="outline" size="md" />
                        </span>
                    )}
                </div>
            </div>

            {c.pii_masked && (
                <p className="flex items-start gap-2 rounded-sm bg-subtle px-3 py-2.5 t-admin-caption text-fg-secondary">
                    <InfoIcon size={14} aria-hidden className="mt-0.5 shrink-0" />
                    {t(canInbox ? 'customerDetail.piiInbox' : 'customerDetail.pii')}
                </p>
            )}

            {c.pinned_note && (
                <div className="flex items-center gap-2.5 rounded-sm bg-warning-subtle px-3.5 py-2.5 max-sm:items-start max-sm:gap-2 max-sm:px-3">
                    <PushPinIcon size={16} aria-hidden className="shrink-0 text-feedback-warning max-sm:mt-0.5" />
                    <p className="min-w-0 flex-1 t-admin-body whitespace-pre-line text-fg-primary max-sm:t-admin-caption">{c.pinned_note.body}</p>
                    <p className="shrink-0 t-admin-caption tabular text-fg-secondary max-sm:hidden">
                        {t('customers.notes.by', { name: c.pinned_note.user_name ?? t('customers.notes.system'), date: c.pinned_note.created_at ? dhakaDayYear(c.pinned_note.created_at, locale) : '' })}
                    </p>
                    <Button variant="ghost" size="sm" onClick={onOpenNotes} className="max-sm:hidden">
                        {t('customerDetail.notesCount', { count: c.notes_count })}
                    </Button>
                </div>
            )}
        </section>
    );
}

/** The order board searched for this customer: by phone when the viewer may see it, else by name. */
export function ordersBoardPath(c: CustomerProfile): string {
    return `/orders?q=${encodeURIComponent(c.pii_masked ? c.name : localPhone(c.phone))}`;
}

function Meta({ icon: Icon, children }: { icon: ComponentType<IconProps>; children: ReactNode }) {
    return (
        <li className="inline-flex items-center gap-1.5 rounded-full bg-subtle px-2.5 py-1 t-admin-caption text-fg-secondary">
            <Icon size={13} aria-hidden className="shrink-0" />
            <span>{children}</span>
        </li>
    );
}
