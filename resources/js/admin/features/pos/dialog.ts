import { useEffect, useRef } from 'react';

/** Opens and closes a native <dialog> with `open`, falling back to the attribute where showModal is missing (jsdom). */
export function useDialog(open: boolean, onOpen: () => void) {
    const ref = useRef<HTMLDialogElement>(null);
    useEffect(() => {
        const dialog = ref.current;
        if (!dialog) return;
        if (open && !dialog.open) {
            onOpen();
            if (typeof dialog.showModal === 'function') dialog.showModal();
            else dialog.setAttribute('open', '');
        }
        if (!open && dialog.open) {
            if (typeof dialog.close === 'function') dialog.close();
            else dialog.removeAttribute('open');
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps -- runs on open/close only; values are read when the dialog opens
    }, [open]);
    // Escape always closes. Chrome's close-watcher anti-abuse can swallow the native Escape for a
    // modal opened by a key the page handled (F8 / F9 / F12), which would trap a keyboard cashier.
    useEffect(() => {
        const dialog = ref.current;
        if (!dialog) return;
        const onKey = (event: KeyboardEvent) => {
            if (event.key !== 'Escape' || !dialog.open) return;
            event.preventDefault();
            if (dialog.dispatchEvent(new Event('cancel', { cancelable: true }))) dialog.close();
        };
        dialog.addEventListener('keydown', onKey);
        return () => dialog.removeEventListener('keydown', onKey);
    }, []);
    return ref;
}

/** Closes a dialog, falling back to the attribute where close() is missing (jsdom). */
export function closeDialog(dialog: HTMLDialogElement | null, onClosed: () => void): void {
    if (!dialog) return;
    if (typeof dialog.close === 'function') dialog.close();
    else {
        dialog.removeAttribute('open');
        onClosed();
    }
}
