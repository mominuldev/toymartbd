import { useState } from 'react';
import { CheckCircleIcon, XCircleIcon } from '@phosphor-icons/react';
import { ApiError } from '@/lib/api';
import { useI18n } from '@/i18n/I18nProvider';
import { Button } from '@/components/ui/Button';
import { useSmsBalance } from './api';

/**
 * "Test connection" for the REVE account: one authenticated, read-only call (the balance), so
 * it checks the saved URL and keys without sending an SMS or spending credit. Shares the balance
 * query, so a test also refreshes the Balance card above.
 */
export function ConnectionTest({ dirty }: { dirty: boolean }) {
    const { t } = useI18n();
    const balance = useSmsBalance(true);
    const [testing, setTesting] = useState(false);
    const [outcome, setOutcome] = useState<{ ok: boolean; title: string; detail: string } | null>(null);

    // The result of THIS click, kept in state: a background refresh of the card never rewrites it.
    const run = async () => {
        setTesting(true);
        setOutcome(null);
        const { data, error } = await balance.refetch();
        setTesting(false);
        const failed = t('messaging.connection.failed');
        if (error) {
            const detail = error instanceof ApiError && error.status === 429 ? t('messaging.balance.tooMany') : error instanceof ApiError ? error.problem.title : t('error.title');
            setOutcome({ ok: false, title: failed, detail });
        } else if (data?.status === 'available') {
            setOutcome({ ok: true, title: t('messaging.connection.ok'), detail: t('messaging.connection.okHint') });
        } else if (data?.status === 'not_configured') {
            setOutcome({ ok: false, title: failed, detail: t('messaging.balance.notConfiguredHint') });
        } else {
            setOutcome({ ok: false, title: failed, detail: data?.error ?? t('error.title') });
        }
    };

    return (
        <div className="flex flex-col gap-2 border-t border-line-default pt-3.5">
            <div className="flex flex-wrap items-center gap-3">
                <Button variant="outline" onClick={() => void run()} disabled={testing}>
                    {testing ? t('messaging.connection.testing') : t('messaging.connection.test')}
                </Button>
                <span className="t-admin-caption text-fg-secondary">{dirty ? t('messaging.test.unsaved') : t('messaging.connection.hint')}</span>
            </div>
            <div aria-live="polite">
                {outcome && (
                    <div className="flex flex-col gap-0.5">
                        <p className="flex items-center gap-1.5 t-admin-body-strong text-fg-primary">
                            {outcome.ok ? (
                                <CheckCircleIcon size={16} aria-hidden className="shrink-0 text-feedback-success" />
                            ) : (
                                <XCircleIcon size={16} aria-hidden className="shrink-0 text-feedback-danger" />
                            )}
                            {outcome.title}
                        </p>
                        <p className="t-admin-caption text-fg-secondary">{outcome.detail}</p>
                    </div>
                )}
            </div>
        </div>
    );
}
