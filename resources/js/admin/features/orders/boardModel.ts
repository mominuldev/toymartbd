import { useEffect, useState } from 'react';
import type { MessageKey } from '@/i18n/messages';
import type { BoardTab } from './api';

// The order board's constants, URL helpers and column-visibility hook (split out of OrdersPage, AUDIT F-14).

/** Order statuses that can get a courier parcel label (OrderLabelController::PRINTABLE); the server decides. */
export const LABEL_STATUSES = new Set<string>(['confirmed', 'processing', 'ready_to_ship', 'shipped']);

/** Status tabs in Figma 370:66878 order, with On hold and Processing kept so every pre-ship order has a home. */
export const tabs: BoardTab[] = ['all', 'pending', 'verify', 'on_hold', 'confirmed', 'processing', 'ready_to_ship', 'shipped', 'delivered', 'returned', 'cancelled'];
export const ranges = ['all', '1', '7', '30', '90'] as const;
export type Range = (typeof ranges)[number];
/** On hold and Processing are not in the Figma tab row (370:66878): they wait behind the row's ⋯ menu and join the row only while open. */
export const quietTabs = new Set<BoardTab>(['on_hold', 'processing']);
export const preShip = new Set(['pending', 'on_hold', 'confirmed', 'processing', 'ready_to_ship']);
/** Statuses a courier can be booked from (the booking panel and the server have the final say). */
export const bookable = new Set(['confirmed', 'processing', 'ready_to_ship']);

/** Columns the operator may hide (the column picker 370:66905); order, customer, total and status always show. */
export const optionalColumns = ['placed', 'payment', 'risk', 'courier'] as const;
export type OptionalColumn = (typeof optionalColumns)[number];

export const pick = <T extends string>(value: string | null, allowed: readonly T[], fallback: T | ''): T | '' => (allowed.includes(value as T) ? (value as T) : fallback);

export const tabLabel = (tab: BoardTab): MessageKey => `orders.tab.${tab}` as MessageKey;

/** The hidden board columns, per staff member, in this browser only (a convenience, never shared state). */
export function useHiddenColumns(userId: number | undefined): [Set<OptionalColumn>, (column: OptionalColumn) => void] {
    const key = `toymart.admin.orders.columns.${userId ?? 'anon'}`;
    const read = (): Set<OptionalColumn> => {
        try {
            const parsed: unknown = JSON.parse(localStorage.getItem(key) ?? '[]');
            return new Set(Array.isArray(parsed) ? optionalColumns.filter((column) => parsed.includes(column)) : []);
        } catch {
            return new Set();
        }
    };
    const [hidden, setHidden] = useState<Set<OptionalColumn>>(read);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- keyed on a content key; helpers are rebuilt from deps already listed
    useEffect(() => setHidden(read()), [key]);
    const toggle = (column: OptionalColumn) =>
        setHidden((current) => {
            const next = new Set(current);
            if (next.has(column)) next.delete(column);
            else next.add(column);
            try {
                localStorage.setItem(key, JSON.stringify([...next]));
            } catch {
                // Private mode or blocked storage: the choice lasts for this visit only.
            }
            return next;
        });
    return [hidden, toggle];
}
