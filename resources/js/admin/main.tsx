import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { QueryClientProvider } from '@tanstack/react-query';
import { RouterProvider } from 'react-router/dom';
import { router } from './app/router';
import { I18nProvider, loadLocale, storedLocale } from './i18n/I18nProvider';
import { createQueryClient } from './lib/queryClient';
import { ToastProvider } from './components/ui/Toast';
import { initSentry, reportReactError } from './lib/sentry';
import '../../css/admin.css';

// Error reporting (P10): a no-op unless the server rendered a Sentry DSN for the admin.
void initSentry();

const queryClient = createQueryClient();

const el = document.getElementById('admin-root');
if (!el) throw new Error('#admin-root is missing from resources/views/admin.blade.php');

function mount(root: HTMLElement): void {
    createRoot(root, { onUncaughtError: reportReactError, onCaughtError: reportReactError }).render(
        <StrictMode>
            <QueryClientProvider client={queryClient}>
                <I18nProvider>
                    <ToastProvider>
                        <RouterProvider router={router} />
                    </ToastProvider>
                </I18nProvider>
            </QueryClientProvider>
        </StrictMode>,
    );
}

// Bangla is its own chunk (AUDIT F-3): load the stored locale's catalog before the first render,
// so a Bangla session never flashes English. If the chunk fails, the provider retries and shows
// English meanwhile.
loadLocale(storedLocale()).then(
    () => mount(el),
    () => mount(el),
);
