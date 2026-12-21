import { useEffect, useId, useRef, useState } from 'react';
import {
    ArrowClockwiseIcon,
    CheckCircleIcon,
    CursorClickIcon,
    EyeIcon,
    GearIcon,
    PercentIcon,
    SparkleIcon,
    TargetIcon,
    UploadSimpleIcon,
    WarningCircleIcon,
    XIcon,
} from '@phosphor-icons/react';
import { ApiError } from '@/lib/api';
import { formatCount } from '@/lib/money';
import { useI18n } from '@/i18n/I18nProvider';
import { can, useMe } from '@/lib/auth';
import { IntegrationLogo } from '@/features/integrations/logos/IntegrationLogo';
import { Button } from '@/components/ui/Button';
import { dataTable } from '@/components/ui/DataTable';
import { Field, controlHeight, monoInputClass } from '@/components/ui/Field';
import { IconButton } from '@/components/ui/IconButton';
import { KpiCard } from '@/components/ui/KpiCard';
import { QueryError } from '@/components/ui/QueryError';
import { StatusChip } from '@/components/ui/StatusChip';
import { useToast } from '@/components/ui/Toast';
import {
    useSearchConsolePerformance,
    useSearchConsoleSettings,
    useSubmitSitemapSearchConsole,
    useTestSearchConsole,
    useUpdateSearchConsoleSettings,
    type SearchConsoleSettings,
} from './api';

type TabView = 'queries' | 'pages';

export function SearchConsoleCard() {
    const { t } = useI18n();
    const { notify } = useToast();
    const me = useMe();
    const canManage = can(me.data, 'seo.manage');

    const [tab, setTab] = useState<TabView>('queries');
    const [drawerOpen, setDrawerOpen] = useState(false);

    const settingsQuery = useSearchConsoleSettings();
    const performanceQuery = useSearchConsolePerformance(28);
    const updateSettings = useUpdateSearchConsoleSettings();
    const submitSitemap = useSubmitSitemapSearchConsole();

    const is404 = settingsQuery.error instanceof ApiError && settingsQuery.error.status === 404;
    const settings = settingsQuery.data ?? (is404 ? {
        enabled: false,
        property_url: null,
        verification_code: null,
        has_credentials: false,
        client_email_hint: null,
        demo_mode: false,
        is_connected: false,
    } : undefined);
    const isConnected = !!settings?.enabled && !!settings?.has_credentials;
    const isDemo = !!settings?.demo_mode;
    const hasData = isConnected || isDemo;

    const handleEnableDemo = () => {
        updateSettings.mutate(
            { demo_mode: true, enabled: true },
            {
                onSuccess: () => {
                    notify(t('seo.console.saved'), 'success');
                    void performanceQuery.refetch();
                },
                onError: (err) => {
                    notify(err.message, 'danger');
                },
            },
        );
    };

    const handleSubmitSitemap = () => {
        submitSitemap.mutate(undefined, {
            onSuccess: (res) => {
                notify(res.message || t('seo.console.sitemapSubmitted'), 'success');
            },
            onError: (err) => {
                notify(err.message, 'danger');
            },
        });
    };

    if (settingsQuery.isLoading) {
        return (
            <div className="flex flex-col gap-4 rounded-md border border-line-default bg-surface p-6 shadow-e1">
                <div className="flex items-center gap-3">
                    <IntegrationLogo code="search_console" className="size-8" />
                    <div className="flex flex-col gap-1">
                        <div className="h-5 w-48 animate-pulse rounded bg-subtle" />
                        <div className="h-4 w-72 animate-pulse rounded bg-subtle" />
                    </div>
                </div>
            </div>
        );
    }

    if (settingsQuery.isError && !is404) {
        return (
            <div className="rounded-md border border-line-default bg-surface p-6 shadow-e1">
                <QueryError error={settingsQuery.error} onRetry={() => void settingsQuery.refetch()} />
            </div>
        );
    }

    // Unconnected state (neither live nor demo)
    if (!hasData) {
        return (
            <>
                <div className="flex flex-col items-center gap-4 rounded-md border border-line-default bg-surface p-8 text-center shadow-e1 sm:p-10">
                    <div className="grid size-14 place-items-center rounded-md bg-subtle shadow-e1">
                        <IntegrationLogo code="search_console" className="size-9" />
                    </div>
                    <div className="flex max-w-md flex-col gap-1.5">
                        <h2 className="t-admin-title text-fg-primary">{t('seo.console.title')}</h2>
                        <p className="t-admin-body text-fg-secondary">{t('seo.console.body')}</p>
                    </div>
                    <div className="mt-2 flex flex-wrap items-center justify-center gap-3">
                        <Button variant="primary" onClick={() => setDrawerOpen(true)} disabled={!canManage}>
                            <GearIcon size={16} aria-hidden />
                            {t('seo.console.connectNow')}
                        </Button>
                        <Button
                            variant="outline"
                            onClick={handleEnableDemo}
                            disabled={updateSettings.isPending || !canManage}
                        >
                            <SparkleIcon size={16} aria-hidden />
                            {t('seo.console.enableDemo')}
                        </Button>
                    </div>
                </div>

                {settings && (
                    <SearchConsoleSettingsDrawer
                        open={drawerOpen}
                        settings={settings}
                        canManage={canManage}
                        onClose={() => setDrawerOpen(false)}
                    />
                )}
            </>
        );
    }

    // Connected or Demo state
    const perf = performanceQuery.data;
    const summary = perf?.summary;

    return (
        <>
            <div className="flex flex-col gap-5 rounded-md border border-line-default bg-surface p-5 shadow-e1">
                {/* Header row */}
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line-default pb-4">
                    <div className="flex items-center gap-3">
                        <div className="grid size-10 place-items-center rounded-sm bg-subtle">
                            <IntegrationLogo code="search_console" className="size-6" />
                        </div>
                        <div className="flex flex-col gap-0.5">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="t-admin-section text-fg-primary">{t('seo.console.heading')}</h2>
                                {isDemo ? (
                                    <StatusChip label={t('seo.console.demo')} tone="info" />
                                ) : (
                                    <StatusChip label={t('seo.console.connected')} tone="success" />
                                )}
                            </div>
                            <div className="flex flex-wrap items-center gap-2 t-admin-caption text-fg-secondary">
                                {settings?.property_url && (
                                    <span className="t-admin-mono text-fg-secondary">{settings.property_url}</span>
                                )}
                                {perf?.period && (
                                    <span>· {t('seo.console.period', { days: perf.period.days })}</span>
                                )}
                            </div>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={handleSubmitSitemap}
                            disabled={submitSitemap.isPending || !canManage}
                            title={t('seo.console.submitSitemap')}
                        >
                            <UploadSimpleIcon size={16} aria-hidden />
                            <span className="max-sm:hidden">{t('seo.console.submitSitemap')}</span>
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setDrawerOpen(true)}
                            disabled={!canManage}
                            title={t('seo.console.settings.btn')}
                        >
                            <GearIcon size={16} aria-hidden />
                            <span className="max-sm:hidden">{t('seo.console.settings.btn')}</span>
                        </Button>
                        <IconButton
                            aria-label={t('seo.console.refresh')}
                            variant="ghost"
                            onClick={() => void performanceQuery.refetch()}
                            disabled={performanceQuery.isFetching}
                        >
                            <ArrowClockwiseIcon
                                size={16}
                                className={performanceQuery.isFetching ? 'animate-spin' : ''}
                                aria-hidden
                            />
                        </IconButton>
                    </div>
                </div>

                {/* Demo notice banner */}
                {(isDemo || perf?.is_demo) && (
                    <div className="flex items-center justify-between gap-3 rounded-sm border border-line-brand/40 bg-brand-subtle px-3.5 py-2.5 text-xs text-fg-primary">
                        <div className="flex items-center gap-2">
                            <SparkleIcon size={16} className="shrink-0 text-fg-brand" aria-hidden />
                            <span>{t('seo.console.field.demoModeHint')}</span>
                        </div>
                        {canManage && (
                            <button
                                type="button"
                                onClick={() => setDrawerOpen(true)}
                                className="shrink-0 font-medium text-fg-brand hover:underline"
                            >
                                {t('seo.console.settings.btn')} →
                            </button>
                        )}
                    </div>
                )}

                {performanceQuery.isError ? (
                    <QueryError
                        error={performanceQuery.error}
                        onRetry={() => void performanceQuery.refetch()}
                    />
                ) : performanceQuery.isLoading ? (
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        {[1, 2, 3, 4].map((i) => (
                            <div key={i} className="h-24 animate-pulse rounded-md bg-subtle" />
                        ))}
                    </div>
                ) : summary ? (
                    <>
                        {/* 4 KPI cards */}
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <KpiCard
                                label={t('seo.console.kpi.clicks')}
                                value={
                                    <span className="t-admin-metric font-semibold">
                                        {formatCount(summary.clicks)}
                                    </span>
                                }
                                hint={
                                    summary.clicks_change !== 0
                                        ? `${summary.clicks_change > 0 ? '+' : ''}${summary.clicks_change}% vs prev period`
                                        : t('seo.console.period', { days: perf?.period.days ?? 28 })
                                }
                                icon={CursorClickIcon}
                                tone="brand"
                            />
                            <KpiCard
                                label={t('seo.console.kpi.impressions')}
                                value={
                                    <span className="t-admin-metric font-semibold">
                                        {formatCount(summary.impressions)}
                                    </span>
                                }
                                hint={
                                    summary.impressions_change !== 0
                                        ? `${summary.impressions_change > 0 ? '+' : ''}${summary.impressions_change}% vs prev period`
                                        : t('seo.console.period', { days: perf?.period.days ?? 28 })
                                }
                                icon={EyeIcon}
                                tone="info"
                            />
                            <KpiCard
                                label={t('seo.console.kpi.ctr')}
                                value={
                                    <span className="t-admin-metric font-semibold">
                                        {(summary.ctr * 100).toFixed(1)}%
                                    </span>
                                }
                                hint={t('seo.console.period', { days: perf?.period.days ?? 28 })}
                                icon={PercentIcon}
                                tone="neutral"
                            />
                            <KpiCard
                                label={t('seo.console.kpi.position')}
                                value={
                                    <span className="t-admin-metric font-semibold">
                                        {summary.position.toFixed(1)}
                                    </span>
                                }
                                hint={t('seo.console.period', { days: perf?.period.days ?? 28 })}
                                icon={TargetIcon}
                                tone="warning"
                            />
                        </div>

                        {/* Tabs: Queries & Pages */}
                        <div className="mt-2 flex flex-col gap-3">
                            <div className="flex border-b border-line-default">
                                <button
                                    type="button"
                                    onClick={() => setTab('queries')}
                                    className={`relative -mb-px flex items-center gap-2 border-b-2 px-4 py-2.5 t-admin-body-strong transition-colors ${
                                        tab === 'queries'
                                            ? 'border-line-brand text-fg-brand'
                                            : 'border-transparent text-fg-secondary hover:text-fg-primary'
                                    }`}
                                >
                                    {t('seo.console.tab.queries')}
                                    <span className="rounded-full bg-subtle px-1.5 py-0.5 t-admin-caption text-fg-secondary">
                                        {perf?.top_queries?.length ?? 0}
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setTab('pages')}
                                    className={`relative -mb-px flex items-center gap-2 border-b-2 px-4 py-2.5 t-admin-body-strong transition-colors ${
                                        tab === 'pages'
                                            ? 'border-line-brand text-fg-brand'
                                            : 'border-transparent text-fg-secondary hover:text-fg-primary'
                                    }`}
                                >
                                    {t('seo.console.tab.pages')}
                                    <span className="rounded-full bg-subtle px-1.5 py-0.5 t-admin-caption text-fg-secondary">
                                        {perf?.top_pages?.length ?? 0}
                                    </span>
                                </button>
                            </div>

                            {/* Table */}
                            <div className="overflow-x-auto rounded-sm border border-line-default">
                                <table className={dataTable.table}>
                                    <thead className={dataTable.head}>
                                        <tr>
                                            <th className={dataTable.th}>
                                                {tab === 'queries'
                                                    ? t('seo.console.col.query')
                                                    : t('seo.console.col.page')}
                                            </th>
                                            <th className={`${dataTable.th} text-end`}>
                                                {t('seo.console.col.clicks')}
                                            </th>
                                            <th className={`${dataTable.th} text-end`}>
                                                {t('seo.console.col.impressions')}
                                            </th>
                                            <th className={`${dataTable.th} text-end`}>
                                                {t('seo.console.col.ctr')}
                                            </th>
                                            <th className={`${dataTable.th} text-end`}>
                                                {t('seo.console.col.position')}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {tab === 'queries' ? (
                                            perf?.top_queries && perf.top_queries.length > 0 ? (
                                                perf.top_queries.map((row, idx) => (
                                                    <tr key={row.query ?? idx} className={dataTable.row}>
                                                        <td className={`${dataTable.td} font-medium text-fg-primary`}>
                                                            {row.query}
                                                        </td>
                                                        <td className={`${dataTable.td} tabular-nums text-end font-semibold text-fg-primary`}>
                                                            {formatCount(row.clicks)}
                                                        </td>
                                                        <td className={`${dataTable.td} tabular-nums text-end text-fg-secondary`}>
                                                            {formatCount(row.impressions)}
                                                        </td>
                                                        <td className={`${dataTable.td} tabular-nums text-end text-fg-secondary`}>
                                                            {(row.ctr * 100).toFixed(1)}%
                                                        </td>
                                                        <td className={`${dataTable.td} tabular-nums text-end text-fg-secondary`}>
                                                            {row.position.toFixed(1)}
                                                        </td>
                                                    </tr>
                                                ))
                                            ) : (
                                                <tr>
                                                    <td colSpan={5} className="p-6 text-center t-admin-caption text-fg-secondary">
                                                        {t('seo.console.noQueries')}
                                                    </td>
                                                </tr>
                                            )
                                        ) : perf?.top_pages && perf.top_pages.length > 0 ? (
                                            perf.top_pages.map((row, idx) => (
                                                <tr key={row.page ?? idx} className={dataTable.row}>
                                                    <td className={`${dataTable.td} truncate font-mono text-xs text-fg-primary`} title={row.page}>
                                                        {row.page}
                                                    </td>
                                                    <td className={`${dataTable.td} tabular-nums text-end font-semibold text-fg-primary`}>
                                                        {formatCount(row.clicks)}
                                                    </td>
                                                    <td className={`${dataTable.td} tabular-nums text-end text-fg-secondary`}>
                                                        {formatCount(row.impressions)}
                                                    </td>
                                                    <td className={`${dataTable.td} tabular-nums text-end text-fg-secondary`}>
                                                        {(row.ctr * 100).toFixed(1)}%
                                                    </td>
                                                    <td className={`${dataTable.td} tabular-nums text-end text-fg-secondary`}>
                                                        {row.position.toFixed(1)}
                                                    </td>
                                                </tr>
                                            ))
                                        ) : (
                                            <tr>
                                                <td colSpan={5} className="p-6 text-center t-admin-caption text-fg-secondary">
                                                    {t('seo.console.noPages')}
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </>
                ) : null}
            </div>

            {settings && (
                <SearchConsoleSettingsDrawer
                    open={drawerOpen}
                    settings={settings}
                    canManage={canManage}
                    onClose={() => setDrawerOpen(false)}
                />
            )}
        </>
    );
}

// ---------------------------------------------------------------------------
// Settings Drawer Component
// ---------------------------------------------------------------------------

type DrawerProps = {
    open: boolean;
    settings: SearchConsoleSettings;
    canManage: boolean;
    onClose: () => void;
};

function SearchConsoleSettingsDrawer({ open, settings, canManage, onClose }: DrawerProps) {
    const { t } = useI18n();
    const { notify } = useToast();
    const ref = useRef<HTMLDialogElement>(null);
    const titleId = useId();

    const [propertyUrl, setPropertyUrl] = useState(settings.property_url ?? '');
    const [verificationCode, setVerificationCode] = useState(settings.verification_code ?? '');
    const [serviceAccountJson, setServiceAccountJson] = useState('');
    const [demoMode, setDemoMode] = useState(settings.demo_mode);
    const [enabled, setEnabled] = useState(settings.enabled);
    const [testResult, setTestResult] = useState<{ success: boolean; message: string } | null>(null);

    const updateMutation = useUpdateSearchConsoleSettings();
    const testMutation = useTestSearchConsole();

    // Sync form state when settings change
    useEffect(() => {
        setPropertyUrl(settings.property_url ?? '');
        setVerificationCode(settings.verification_code ?? '');
        setDemoMode(settings.demo_mode);
        setEnabled(settings.enabled);
        setTestResult(null);
    }, [settings]);

    // Handle native modal open/close
    useEffect(() => {
        const dialog = ref.current;
        if (!dialog) return;
        if (open && !dialog.open) {
            if (typeof dialog.showModal === 'function') dialog.showModal();
            else dialog.setAttribute('open', '');
        }
        if (!open && dialog.open) {
            if (typeof dialog.close === 'function') dialog.close();
            else dialog.removeAttribute('open');
        }
    }, [open]);

    const handleSave = (e: React.FormEvent) => {
        e.preventDefault();
        updateMutation.mutate(
            {
                enabled,
                property_url: propertyUrl.trim() || null,
                verification_code: verificationCode.trim() || null,
                service_account_json: serviceAccountJson.trim() ? serviceAccountJson.trim() : null,
                demo_mode: demoMode,
            },
            {
                onSuccess: () => {
                    notify(t('seo.console.saved'), 'success');
                    setServiceAccountJson('');
                    onClose();
                },
                onError: (err) => {
                    const message = err instanceof ApiError ? err.message : t('seo.console.errorDefault');
                    notify(message, 'danger');
                },
            },
        );
    };

    const handleTest = () => {
        setTestResult(null);
        testMutation.mutate(undefined, {
            onSuccess: (res) => {
                setTestResult(res);
            },
            onError: (err) => {
                setTestResult({
                    success: false,
                    message: err.message,
                });
            },
        });
    };

    return (
        <dialog
            ref={ref}
            aria-labelledby={titleId}
            onClose={onClose}
            onCancel={onClose}
            className="m-0 ms-auto h-dvh max-h-dvh w-full max-w-128 overflow-hidden rounded-s-lg bg-surface p-0 text-fg-primary shadow-e4 backdrop:bg-overlay max-md:max-w-none max-md:rounded-none"
        >
            <div className="flex h-full flex-col">
                {/* Drawer header */}
                <div className="flex shrink-0 items-center gap-3 border-b border-line-default py-4 ps-5 pe-4">
                    <div className="grid size-9 shrink-0 place-items-center rounded-sm bg-subtle">
                        <IntegrationLogo code="search_console" className="size-5" />
                    </div>
                    <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                        <h2 id={titleId} className="truncate t-admin-title text-fg-primary">
                            {t('seo.console.settings.title')}
                        </h2>
                        <p className="line-clamp-1 t-admin-caption text-fg-secondary">
                            {t('seo.console.settings.desc')}
                        </p>
                    </div>
                    <IconButton aria-label={t('common.close')} variant="ghost" onClick={onClose}>
                        <XIcon size={16} aria-hidden />
                    </IconButton>
                </div>

                {/* Drawer body form */}
                <form id="gsc-settings-form" onSubmit={handleSave} className="flex-1 overflow-y-auto p-5">
                    <div className="flex flex-col gap-5">
                        {/* Status / Active switches */}
                        <div className="flex flex-col gap-3 rounded-md bg-subtle p-3.5">
                            <label className="flex items-center justify-between gap-3 cursor-pointer">
                                <div>
                                    <span className="t-admin-body-strong text-fg-primary">
                                        {t('common.active')}
                                    </span>
                                    <p className="t-admin-caption text-fg-secondary">
                                        {t('seo.console.field.activeHint')}
                                    </p>
                                </div>
                                <input
                                    type="checkbox"
                                    checked={enabled}
                                    onChange={(e) => setEnabled(e.target.checked)}
                                    disabled={!canManage}
                                    className="size-4.5 rounded text-brand-default focus:ring-brand-default"
                                />
                            </label>

                            <hr className="border-line-default" />

                            <label className="flex items-center justify-between gap-3 cursor-pointer">
                                <div>
                                    <span className="t-admin-body-strong text-fg-primary">
                                        {t('seo.console.field.demoMode')}
                                    </span>
                                    <p className="t-admin-caption text-fg-secondary">
                                        {t('seo.console.field.demoModeHint')}
                                    </p>
                                </div>
                                <input
                                    type="checkbox"
                                    checked={demoMode}
                                    onChange={(e) => setDemoMode(e.target.checked)}
                                    disabled={!canManage}
                                    className="size-4.5 rounded text-brand-default focus:ring-brand-default"
                                />
                            </label>
                        </div>

                        {/* Property URL */}
                        <Field
                            label={t('seo.console.field.propertyUrl')}
                            hint={t('seo.console.field.propertyUrlHint')}
                        >
                            {({ id, describedBy }) => (
                                <input
                                    id={id}
                                    aria-describedby={describedBy}
                                    type="text"
                                    value={propertyUrl}
                                    onChange={(e) => setPropertyUrl(e.target.value)}
                                    placeholder={t('seo.console.field.propertyUrlPlaceholder')}
                                    disabled={!canManage}
                                    className={`${controlHeight.md} ${monoInputClass}`}
                                />
                            )}
                        </Field>

                        {/* Verification code */}
                        <Field
                            label={t('seo.console.field.verificationCode')}
                            hint={t('seo.console.field.verificationCodeHint')}
                        >
                            {({ id, describedBy }) => (
                                <input
                                    id={id}
                                    aria-describedby={describedBy}
                                    type="text"
                                    value={verificationCode}
                                    onChange={(e) => setVerificationCode(e.target.value)}
                                    placeholder={t('seo.console.field.verificationCodePlaceholder')}
                                    disabled={!canManage}
                                    className={`${controlHeight.md} ${monoInputClass}`}
                                />
                            )}
                        </Field>

                        {/* Service Account JSON */}
                        <Field
                            label={t('seo.console.field.serviceAccount')}
                            hint={t('seo.console.field.serviceAccountHint')}
                        >
                            {({ id, describedBy }) => (
                                <div className="flex flex-col gap-2">
                                    {settings.has_credentials && (
                                        <div className="flex items-center gap-2 rounded-sm border border-line-default bg-subtle p-2.5 text-xs text-fg-secondary">
                                            <CheckCircleIcon size={16} className="text-feedback-success" aria-hidden />
                                            <span>
                                                {t('seo.console.credentialsActive')}
                                                {settings.client_email_hint ? ` (${settings.client_email_hint})` : ''}
                                            </span>
                                        </div>
                                    )}
                                    <textarea
                                        id={id}
                                        aria-describedby={describedBy}
                                        rows={5}
                                        value={serviceAccountJson}
                                        onChange={(e) => setServiceAccountJson(e.target.value)}
                                        placeholder={
                                            settings.has_credentials
                                                ? t('seo.console.replaceCredentials')
                                                : t('seo.console.field.serviceAccountPlaceholder')
                                        }
                                        disabled={!canManage}
                                        className={`py-2 ${monoInputClass} text-xs`}
                                    />
                                </div>
                            )}
                        </Field>

                        {/* Test Connection Button & Result */}
                        <div className="flex flex-col gap-2 pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={handleTest}
                                disabled={testMutation.isPending || (!settings.has_credentials && !serviceAccountJson.trim())}
                            >
                                <ArrowClockwiseIcon
                                    size={16}
                                    className={testMutation.isPending ? 'animate-spin' : ''}
                                    aria-hidden
                                />
                                {testMutation.isPending
                                    ? t('seo.console.test.testing')
                                    : t('seo.console.test.btn')}
                            </Button>

                            {testResult && (
                                <div
                                    className={`flex items-start gap-2 rounded-sm border p-3 text-xs ${
                                        testResult.success
                                            ? 'border-feedback-success/30 bg-feedback-success/10 text-fg-primary'
                                            : 'border-feedback-danger/30 bg-feedback-danger/10 text-fg-primary'
                                    }`}
                                >
                                    {testResult.success ? (
                                        <CheckCircleIcon size={16} className="shrink-0 text-feedback-success" aria-hidden />
                                    ) : (
                                        <WarningCircleIcon size={16} className="shrink-0 text-feedback-danger" aria-hidden />
                                    )}
                                    <span className="flex-1">{testResult.message}</span>
                                </div>
                            )}
                        </div>
                    </div>
                </form>

                {/* Drawer footer */}
                <div className="flex shrink-0 items-center justify-end gap-3 border-t border-line-default bg-subtle p-4">
                    <Button variant="ghost" onClick={onClose} disabled={updateMutation.isPending}>
                        {t('common.cancel')}
                    </Button>
                    <Button
                        type="submit"
                        form="gsc-settings-form"
                        variant="primary"
                        disabled={updateMutation.isPending || !canManage}
                    >
                        {updateMutation.isPending ? t('common.saving') : t('common.save')}
                    </Button>
                </div>
            </div>
        </dialog>
    );
}
