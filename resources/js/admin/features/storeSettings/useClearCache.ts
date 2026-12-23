import { useIsMutating, useMutation } from '@tanstack/react-query';
import { useToast } from '@/components/ui/Toast';
import { useI18n } from '@/i18n/I18nProvider';
import { api, ApiError } from '@/lib/api';

const mutationKey = ['settings', 'clear-cache'] as const;

/**
 * The one "Clear cache" action, behind the topbar button and the Site & branding card. `pending`
 * is shared, so both wait while either runs. It succeeds only once the storefront confirmed.
 */
export function useClearCache(): { clear: () => void; pending: boolean } {
    const { t } = useI18n();
    const { notify } = useToast();
    const pending = useIsMutating({ mutationKey }) > 0;
    const { mutate } = useMutation({
        mutationKey,
        mutationFn: () => api<void>('/settings/storefront-cache/clear', { method: 'POST' }),
        onSuccess: () => notify(t('clearCache.done')),
        onError: (error) => notify(error instanceof ApiError ? (error.problem.detail ?? error.problem.title) : t('error.title'), 'danger'),
    });

    return { clear: () => mutate(), pending };
}
