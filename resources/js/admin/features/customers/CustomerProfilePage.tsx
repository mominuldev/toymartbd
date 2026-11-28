import { Fragment, useEffect, useId, useRef, useState, type FormEvent } from 'react';
import { Link, useParams, useSearchParams } from 'react-router';
import { ArrowClockwiseIcon, PushPinIcon, XCircleIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import { can, useMe } from '@/features/auth/api';
import { Button } from '@/components/ui/Button';
import { EmptyState } from '@/components/ui/EmptyState';
import { QueryError } from '@/components/ui/QueryError';
import { TabButton, TabList } from '@/components/ui/Tabs';
import { useToast } from '@/components/ui/Toast';
import { ApiError } from '@/lib/api';
import { useAddCustomerNote, useCustomer, useCustomerConversations, useCustomerNotes, type CustomerNote } from './api';
import { dhakaDayTime } from './format';
import { CustomerHero } from './CustomerHero';
import { CustomerKpis, AddressesCard, ConversationsCard, NoOrdersCard, RecentOrdersCard } from './CustomerSections';
import { ActivityCard } from './CustomerActivity';
import { ProfileCard, RiskCard, RiskHiddenCard } from './CustomerRail';
import { CustomerLoyaltyCard, CustomerLoyaltyPanel } from '@/features/loyalty';

const tabs = ['overview', 'orders', 'conversations', 'loyalty', 'notes', 'activity'] as const;
type Tab = (typeof tabs)[number];

/**
 * Customer details (Figma B · 55 Customer details · Premium 703:59796; states 706:60309; 390
 * 706:60465). The hero (masked phone with Show for customers.view_pii, quick actions, pinned
 * note), five KPIs, then a main column — tabs over recent orders, the activity timeline and
 * addresses — and a rail with risk (our score and the courier record in separate boxes, rule
 * 24), the loyalty summary (features/loyalty) and the profile. Every figure is the server's (rule 1). Below 1024 the
 * rail's risk card comes straight after the KPIs (the 390 frame's order).
 */
export function CustomerProfilePage() {
    const { t } = useI18n();
    const { data: me } = useMe();
    const id = Number(useParams().customerId);
    const customer = useCustomer(id);
    const [params, setParams] = useSearchParams();
    const canInbox = can(me, 'inbox.view');
    const canLoyalty = can(me, 'loyalty.view');
    const requested = params.get('tab');
    const tab: Tab = tabs.includes(requested as Tab) && (requested !== 'conversations' || canInbox) && (requested !== 'loyalty' || canLoyalty) ? (requested as Tab) : 'overview';
    const setTab = (next: Tab) => setParams(next === 'overview' ? {} : { tab: next }, { replace: true });
    const conversations = useCustomerConversations(id, canInbox);
    const [focusNote, setFocusNote] = useState(0);
    const c = customer.data;

    if (customer.isError) {
        const missing = customer.error instanceof ApiError && customer.error.status === 404;
        return missing ? <EmptyState title={t('customers.profile.notFound')} /> : <ProfileFailed onRetry={() => void customer.refetch()} />;
    }
    if (!c) return <ProfileSkeleton />;

    const crumbs = [{ label: t('nav.group.sell') }, { label: t('customers.crumb'), to: '/customers' }, { label: c.name }];
    const latestConversation = conversations.data?.data[0]?.id ?? null;
    const hasOrders = c.orders.length > 0;

    return (
        <section className="flex flex-col gap-6 max-sm:gap-4">
            <nav aria-label={t('shell.breadcrumb')} className="max-sm:hidden">
                <ol className="flex flex-wrap items-center gap-1 t-admin-caption text-fg-tertiary">
                    {crumbs.map((crumb, index) => (
                        <Fragment key={`${crumb.label}-${index}`}>
                            {index > 0 && (
                                <li aria-hidden className="select-none">
                                    /
                                </li>
                            )}
                            <li>
                                {crumb.to ? (
                                    <Link to={crumb.to} className="hover:text-fg-primary hover:underline">
                                        {crumb.label}
                                    </Link>
                                ) : (
                                    <span aria-current={index === crumbs.length - 1 ? 'page' : undefined}>{crumb.label}</span>
                                )}
                            </li>
                        </Fragment>
                    ))}
                </ol>
            </nav>

            <CustomerHero
                customer={c}
                me={me}
                inboxConversationId={latestConversation}
                onAddNote={() => {
                    setTab('notes');
                    setFocusNote((n) => n + 1);
                }}
                onOpenNotes={() => setTab('notes')}
            />

            <CustomerKpis customer={c} onOrders={() => setTab('orders')} />

            <div className="grid grid-cols-1 items-start gap-6 max-sm:gap-4 lg:grid-cols-[minmax(0,1fr)_25rem] lg:grid-rows-[auto_1fr]">
                {/* Rail, part 1 — risk. Below 1024 it sits before the main column (390 frame 706:60564). */}
                <div className="flex min-w-0 flex-col gap-6 lg:col-start-2 lg:row-start-1">{c.risk ? <RiskCard customer={c} risk={c.risk} me={me} /> : <RiskHiddenCard />}</div>

                <div className="flex min-w-0 flex-col gap-6 max-sm:gap-4 lg:col-start-1 lg:row-span-2 lg:row-start-1">
                    <TabList label={t('customers.tabs')}>
                        <TabButton active={tab === 'overview'} label={t('customerDetail.tab.overview')} onClick={() => setTab('overview')} />
                        <TabButton active={tab === 'orders'} label={t('customers.tab.orders')} count={c.stats.orders_count + c.stats.cancelled_orders_count} onClick={() => setTab('orders')} />
                        {canInbox && (
                            <TabButton active={tab === 'conversations'} label={t('customerDetail.tab.conversations')} count={conversations.data?.meta.counts.all} onClick={() => setTab('conversations')} />
                        )}
                        {canLoyalty && <TabButton active={tab === 'loyalty'} label={t('customerDetail.tab.loyalty')} onClick={() => setTab('loyalty')} />}
                        <TabButton active={tab === 'notes'} label={t('customers.tab.notes')} count={c.notes_count} onClick={() => setTab('notes')} />
                        <TabButton active={tab === 'activity'} label={t('customerDetail.tab.activity')} onClick={() => setTab('activity')} />
                    </TabList>

                    {tab === 'overview' && (
                        <>
                            {hasOrders ? <RecentOrdersCard customer={c} limit={4} me={me} /> : <NoOrdersCard customerId={c.id} me={me} />}
                            <ActivityCard customerId={c.id} canInbox={canInbox} preview={{ limit: 7, onAll: () => setTab('activity') }} />
                            <AddressesCard customer={c} />
                        </>
                    )}
                    {tab === 'orders' && (hasOrders ? <RecentOrdersCard customer={c} me={me} /> : <NoOrdersCard customerId={c.id} me={me} />)}
                    {tab === 'conversations' && canInbox && <ConversationsCard conversations={conversations} />}
                    {tab === 'loyalty' && canLoyalty && <CustomerLoyaltyPanel customerId={c.id} customerName={c.name} />}
                    {tab === 'notes' && <Notes id={c.id} canAdd={can(me, 'customers.update')} focus={focusNote} />}
                    {tab === 'activity' && <ActivityCard customerId={c.id} canInbox={canInbox} />}
                </div>

                {/* Rail, part 2. */}
                <aside aria-label={t('customerDetail.rail')} className="flex min-w-0 flex-col gap-6 max-sm:gap-4 lg:col-start-2 lg:row-start-2">
                    {/* "Loyalty & store credit" (Figma 704:60589 → B · 51): earn only (owner decision 2026-11-28). */}
                    {canLoyalty && <CustomerLoyaltyCard customerId={c.id} />}
                    <ProfileCard customer={c} me={me} />
                </aside>
            </div>
        </section>
    );
}

/** Figma 706:60437 — the profile failed to load: a danger notice with Retry, over a skeleton. */
function ProfileFailed({ onRetry }: { onRetry: () => void }) {
    const { t } = useI18n();
    return (
        <section className="flex flex-col gap-3.5">
            <div role="alert" className="flex items-center gap-3 rounded-sm border border-line-danger bg-danger-subtle px-3.5 py-3">
                <XCircleIcon size={18} aria-hidden className="shrink-0 text-feedback-danger" />
                <p className="min-w-0 flex-1 t-admin-body text-fg-primary">{t('customerDetail.failed')}</p>
                <Button variant="outline" size="sm" onClick={onRetry}>
                    <ArrowClockwiseIcon size={16} aria-hidden />
                    {t('error.retry')}
                </Button>
            </div>
            <Skeleton />
        </section>
    );
}

function ProfileSkeleton() {
    const { t } = useI18n();
    return (
        <section aria-busy="true" aria-label={t('common.loading')} className="flex flex-col gap-6">
            <Skeleton />
        </section>
    );
}

function Skeleton() {
    return (
        <div aria-hidden className="flex flex-col gap-2.5">
            {['w-full', 'w-2/3', 'w-5/6', 'w-1/2'].map((w) => (
                <span key={w} className={`h-3 rounded-xs-plus bg-subtle ${w}`} />
            ))}
        </div>
    );
}

function Notes({ id, canAdd, focus }: { id: number; canAdd: boolean; focus: number }) {
    const { t, locale } = useI18n();
    const notes = useCustomerNotes(id);
    const add = useAddCustomerNote(id);
    const toast = useToast();
    const [body, setBody] = useState('');
    const [pinned, setPinned] = useState(false);
    const ids = useId();
    const field = useRef<HTMLTextAreaElement>(null);
    useEffect(() => {
        if (focus > 0) field.current?.focus();
    }, [focus]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        add.mutate(
            { body, is_pinned: pinned },
            {
                onSuccess: () => {
                    setBody('');
                    setPinned(false);
                    toast.notify(t('customers.notes.saved'));
                },
                onError: (error) => toast.notify(error instanceof ApiError ? (error.fieldError('body') ?? error.problem.title) : t('error.title'), 'danger'),
            },
        );
    };

    return (
        <div className="flex flex-col gap-4">
            {canAdd && (
                <form onSubmit={submit} className="flex flex-col gap-2 rounded-md border border-line-default bg-surface p-4">
                    <label htmlFor={`${ids}-body`} className="t-admin-body-strong text-fg-primary">
                        {t('customers.notes.label')}
                    </label>
                    <textarea
                        ref={field}
                        id={`${ids}-body`}
                        value={body}
                        onChange={(e) => setBody(e.target.value)}
                        maxLength={2000}
                        rows={3}
                        placeholder={t('customers.notes.placeholder')}
                        className="rounded-sm border border-line-default bg-surface p-3 t-admin-body text-fg-primary placeholder:text-fg-tertiary focus:border-line-focus focus:ring-1 focus:ring-line-focus focus:ring-inset"
                    />
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <label className="inline-flex items-center gap-2 t-admin-body text-fg-primary">
                            <input type="checkbox" checked={pinned} onChange={(e) => setPinned(e.target.checked)} className="size-4 accent-brand" />
                            {t('customers.notes.pin')}
                        </label>
                        <Button type="submit" disabled={body.trim() === '' || add.isPending}>
                            {t('customers.notes.save')}
                        </Button>
                    </div>
                    <p className="t-admin-caption text-fg-tertiary">{t('customers.notes.appendOnly')}</p>
                </form>
            )}
            {notes.isError ? (
                <QueryError error={notes.error} onRetry={() => void notes.refetch()} />
            ) : !notes.data ? (
                <p className="t-admin-body text-fg-tertiary">{t('common.loading')}</p>
            ) : notes.data.length === 0 ? (
                <p className="t-admin-body text-fg-tertiary">{t('customers.notes.empty')}</p>
            ) : (
                <ul className="flex flex-col gap-3" aria-label={t('customers.notes.title')}>
                    {notes.data.map((note: CustomerNote) => (
                        <li key={note.id} className="flex flex-col gap-1 rounded-md border border-line-default bg-surface p-4">
                            {note.is_pinned && (
                                <span className="inline-flex items-center gap-1 t-admin-caption-strong text-fg-brand">
                                    <PushPinIcon size={14} aria-hidden />
                                    {t('customers.notes.pinned')}
                                </span>
                            )}
                            <p className="t-admin-body whitespace-pre-line text-fg-primary">{note.body}</p>
                            <p className="t-admin-caption text-fg-secondary">
                                {t('customers.notes.by', { name: note.user_name ?? t('customers.notes.system'), date: note.created_at ? dhakaDayTime(note.created_at, locale) : '' })}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
