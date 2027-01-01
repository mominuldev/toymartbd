import { useEffect, useId, useRef, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { XIcon } from '@phosphor-icons/react';
import { useI18n } from '@/i18n/I18nProvider';
import { IconButton } from '@/components/ui/IconButton';

const widths = { md: 'w-[min(100%-2rem,35rem)]', lg: 'w-[min(100%-2rem,60rem)]' } as const;

/**
 * The ConfirmDialog surface with a header, a scrolling body and a footer. A native modal: the page
 * behind it is inert, Tab stays inside, Escape closes it, and the focus returns to what opened it.
 */
export function EditorDialog({ title, subtitle, size = 'md', onClose, footer, children }: { title: string; subtitle?: string; size?: keyof typeof widths; onClose: () => void; footer?: ReactNode; children: ReactNode }) {
    const { t } = useI18n();
    const ref = useRef<HTMLDialogElement>(null);
    const heading = useRef<HTMLHeadingElement>(null);
    const titleId = useId();

    useEffect(() => {
        const dialog = ref.current;
        if (!dialog) return;
        const opener = document.activeElement;
        if (!dialog.open) {
            // jsdom has no showModal; the attribute keeps tests meaningful.
            if (typeof dialog.showModal === 'function') dialog.showModal();
            else dialog.setAttribute('open', '');
        }
        heading.current?.focus();
        return () => {
            if (typeof dialog.close === 'function') dialog.close();
            if (opener instanceof HTMLElement && opener.isConnected) opener.focus();
        };
    }, []);

    return createPortal(
        <dialog
            ref={ref}
            aria-labelledby={titleId}
            onCancel={(event) => {
                // A nested confirmation or picker cancels itself; its event bubbles up here in React.
                if (event.target !== ref.current) return;
                event.preventDefault();
                onClose();
            }}
            className={`m-auto max-h-[calc(100dvh-2rem)] flex-col overflow-hidden rounded-lg bg-surface p-0 text-fg-primary shadow-e4 backdrop:bg-overlay open:flex ${widths[size]}`}
        >
            <div className="flex shrink-0 items-start gap-3 border-b border-line-default px-6 py-4">
                <div className="flex min-w-0 flex-1 flex-col gap-1">
                    <h2 ref={heading} id={titleId} tabIndex={-1} className="t-admin-section text-fg-primary outline-none">
                        {title}
                    </h2>
                    {subtitle && <p className="t-admin-caption text-fg-secondary">{subtitle}</p>}
                </div>
                <IconButton size="sm" aria-label={t('homeBuilder.close')} onClick={onClose}>
                    <XIcon size={16} aria-hidden />
                </IconButton>
            </div>
            <div className="min-h-0 flex-1 overflow-y-auto px-6 py-4">{children}</div>
            {footer && <div className="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line-default px-6 py-4">{footer}</div>}
        </dialog>,
        document.body,
    );
}
