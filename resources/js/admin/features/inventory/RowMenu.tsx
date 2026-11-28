import { useCallback, useEffect, useId, useLayoutEffect, useRef, useState, type CSSProperties, type KeyboardEvent, type ReactNode } from 'react';
import { Link } from 'react-router';
import { DotsThreeIcon } from '@phosphor-icons/react';
import { IconButton } from '@/components/ui/IconButton';

/** One entry: a label with a one-line hint under it; `suggested` draws the label in the brand tint. */
export type RowMenuItem = { key: string; label: string; hint: string; icon: ReactNode; suggested?: boolean; dividerBefore?: boolean } & (
    | { to: string; onSelect?: never }
    | { onSelect: () => void; to?: never }
);

const itemClass =
    'flex w-full items-center gap-2.5 rounded-xs-plus px-2.5 py-2 text-start outline-none hover:bg-subtle focus-visible:bg-subtle focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-line-focus';

/**
 * The stock row's ⋯ menu (Figma B · 48 "Row menu open" 689:57117, menu 689:57707): a header with
 * the variant's name and "SKU · N available at branch", a divider, then each action with a
 * one-line hint (the suggested transfer first, in the brand tint), a divider, View stock ledger.
 *
 * The shared ActionMenu draws single-line items only, so this keeps its WAI-ARIA menu-button
 * behaviour (Enter / Space / ↓ open on the first item, ↑ on the last; ↑ ↓ Home End move; Escape
 * closes and refocuses the button; Tab closes) and its viewport-fixed placement, which flips up
 * when there is no room below so a clipped table card never cuts it off.
 */
export function RowMenu({ label, title, meta, items }: { label: string; title: string; meta: string; items: RowMenuItem[] }) {
    const [open, setOpen] = useState<false | 'first' | 'last'>(false);
    const [style, setStyle] = useState<CSSProperties>({ position: 'fixed' });
    const menuId = useId();
    const button = useRef<HTMLButtonElement>(null);
    const menu = useRef<HTMLDivElement>(null);

    const close = useCallback((refocus: boolean) => {
        setOpen(false);
        if (refocus) button.current?.focus();
    }, []);

    const place = useCallback(() => {
        if (!button.current || !menu.current) return;
        const box = button.current.getBoundingClientRect();
        const height = menu.current.offsetHeight;
        const below = window.innerHeight - box.bottom;
        const up = below < height + 8 && box.top > below;
        setStyle({
            position: 'fixed',
            insetInlineEnd: document.documentElement.clientWidth - box.right,
            ...(up ? { bottom: window.innerHeight - box.top + 4 } : { top: box.bottom + 4 }),
        });
    }, []);

    useLayoutEffect(() => {
        if (!open || !menu.current) return;
        place();
        const entries = menu.current.querySelectorAll<HTMLElement>('[role="menuitem"]');
        (open === 'last' ? entries[entries.length - 1] : entries[0])?.focus();
    }, [open, place]);

    useEffect(() => {
        if (!open) return;
        const outside = (event: MouseEvent) => {
            const target = event.target as Node;
            if (!menu.current?.contains(target) && !button.current?.contains(target)) setOpen(false);
        };
        document.addEventListener('mousedown', outside);
        window.addEventListener('scroll', place, true);
        window.addEventListener('resize', place);
        return () => {
            document.removeEventListener('mousedown', outside);
            window.removeEventListener('scroll', place, true);
            window.removeEventListener('resize', place);
        };
    }, [open, place]);

    const onButtonKey = (event: KeyboardEvent<HTMLButtonElement>) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            setOpen(event.key === 'ArrowUp' ? 'last' : 'first');
        }
    };

    const onMenuKey = (event: KeyboardEvent<HTMLDivElement>) => {
        const entries = Array.from(menu.current?.querySelectorAll<HTMLElement>('[role="menuitem"]') ?? []);
        const at = entries.indexOf(document.activeElement as HTMLElement);
        const move = (index: number) => {
            event.preventDefault();
            entries[(index + entries.length) % entries.length]?.focus();
        };
        if (event.key === 'ArrowDown') move(at + 1);
        else if (event.key === 'ArrowUp') move(at - 1);
        else if (event.key === 'Home') move(0);
        else if (event.key === 'End') move(entries.length - 1);
        else if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            close(true);
        } else if (event.key === 'Tab') setOpen(false);
    };

    if (items.length === 0) return null;

    // The label is the item's name; the hint is its description, so "Adjust stock" stays "Adjust stock".
    const hintId = (item: RowMenuItem) => `${menuId}-${item.key}-hint`;
    const body = (item: RowMenuItem) => (
        <>
            <span aria-hidden className="shrink-0 text-fg-primary">
                {item.icon}
            </span>
            <span className="flex min-w-0 flex-1 flex-col gap-px">
                <span className={`t-admin-body ${item.suggested ? 'text-fg-brand' : 'text-fg-primary'}`}>{item.label}</span>
                <span id={hintId(item)} aria-hidden className="t-admin-caption text-fg-tertiary">
                    {item.hint}
                </span>
            </span>
        </>
    );

    return (
        <>
            <IconButton
                ref={button}
                variant="ghost"
                size="sm"
                aria-label={label}
                aria-haspopup="menu"
                aria-expanded={Boolean(open)}
                aria-controls={open ? menuId : undefined}
                onClick={() => (open ? close(false) : setOpen('first'))}
                onKeyDown={onButtonKey}
            >
                <DotsThreeIcon size={18} weight="bold" aria-hidden />
            </IconButton>
            {open && (
                <div
                    ref={menu}
                    id={menuId}
                    role="menu"
                    aria-label={label}
                    style={style}
                    onKeyDown={onMenuKey}
                    className="z-50 flex w-75 max-w-[calc(100vw-2rem)] flex-col gap-0.5 rounded-sm-plus border border-line-default bg-surface-raised p-1.5 shadow-e3"
                >
                    <div className="flex flex-col gap-0.5 px-2.5 pt-1.5 pb-2">
                        <p className="t-admin-caption-strong text-fg-primary">{title}</p>
                        <p className="t-admin-caption tabular text-fg-tertiary">{meta}</p>
                    </div>
                    <div aria-hidden className="h-px bg-line-default" />
                    {items.map((item) => (
                        <div key={item.key} className="contents">
                            {item.dividerBefore && <div aria-hidden className="h-px bg-line-default" />}
                            {item.to !== undefined ? (
                                <Link to={item.to} role="menuitem" tabIndex={-1} aria-describedby={hintId(item)} className={itemClass} onClick={() => setOpen(false)}>
                                    {body(item)}
                                </Link>
                            ) : (
                                <button
                                    type="button"
                                    role="menuitem"
                                    tabIndex={-1}
                                    aria-describedby={hintId(item)}
                                    className={itemClass}
                                    onClick={() => {
                                        setOpen(false);
                                        item.onSelect();
                                    }}
                                >
                                    {body(item)}
                                </button>
                            )}
                        </div>
                    ))}
                </div>
            )}
        </>
    );
}
