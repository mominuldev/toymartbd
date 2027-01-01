import type { ReactElement } from 'react';
import { QueryClientProvider } from '@tanstack/react-query';
import { render } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { ToastProvider } from '@/components/ui/Toast';
import { I18nProvider, type Locale } from '@/i18n/I18nProvider';
import { createQueryClient } from '@/lib/queryClient';

/** One component inside the app's providers, without the app's routes around it. */
export function renderPanel(ui: ReactElement, { locale = 'en' }: { locale?: Locale } = {}) {
    const client = createQueryClient();
    client.setDefaultOptions({ queries: { ...client.getDefaultOptions().queries, retry: false } });
    return render(ui, {
        wrapper: ({ children }) => (
            <QueryClientProvider client={client}>
                <I18nProvider initialLocale={locale}>
                    <ToastProvider>
                        <MemoryRouter>{children}</MemoryRouter>
                    </ToastProvider>
                </I18nProvider>
            </QueryClientProvider>
        ),
    });
}
