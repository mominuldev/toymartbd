import type { LayoutBase } from '../api';
import { newUuid } from './document';
import type { EditorBlock } from './types';

/*
 * Work that has not reached the server, kept in this browser. Every open page ("tab") has its own
 * draft copy, so tabs never touch each other's; the copies of closed tabs are offered again. Work
 * that no longer fits the saved draft is set aside, each time under a key of its own.
 */

/** One piece of unsent work. */
export interface Backup {
    blocks: EditorBlock[];
    lockVersion: number;
    at: string;
    /** Where it is stored; missing when the browser refused and only this page has it. */
    key?: string;
}

/** Whose work: one person, one layout. */
export type BackupOwner = { userId: number; base: LayoutBase };

/** This page load. A duplicated tab gets another one, which sessionStorage could not promise. */
export const TAB = newUuid();
const TAB_LOCK = 'tm-layout-tab:';
const STORED = /^tm-layout-(draft|aside):\d+:[^:]+:([^:]+)$/;
/** Copies of one layout that are kept. */
export const KEPT = 5;
const KEPT_DAYS = 30;

let announced = false;

/**
 * The other pages that are open now. Each holds a Web Lock for as long as it lives, which a crash
 * ends too. Browsers offer that on https and localhost only; elsewhere no other tab is known.
 */
export async function openTabs(): Promise<ReadonlySet<string>> {
    const locks = (navigator as { locks?: LockManager }).locks;
    if (!locks) return new Set();
    if (!announced) {
        announced = true;
        locks.request(TAB_LOCK + TAB, () => new Promise<never>(() => undefined)).catch(() => {
            announced = false;
        });
    }
    try {
        const { held = [] } = await locks.query();
        return new Set(held.flatMap(({ name }) => (name?.startsWith(TAB_LOCK) ? [name.slice(TAB_LOCK.length)] : [])).filter((tab) => tab !== TAB));
    } catch {
        return new Set();
    }
}

const prefix = (slot: 'draft' | 'aside', { userId, base }: BackupOwner) => `tm-layout-${slot}:${userId}:${base}:`;
const ownKey = (owner: BackupOwner) => prefix('draft', owner) + TAB;

function isBlock(value: unknown): value is EditorBlock {
    if (typeof value !== 'object' || value === null) return false;
    const b = value as Record<string, unknown>;
    return typeof b.uuid === 'string' && typeof b.type === 'string' && typeof b.content === 'object' && b.content !== null;
}

function read(key: string): Backup | null {
    try {
        const found = JSON.parse(localStorage.getItem(key) ?? 'null') as Partial<Backup> | null;
        if (!found || typeof found.lockVersion !== 'number' || typeof found.at !== 'string' || !Array.isArray(found.blocks) || !found.blocks.every(isBlock)) return null;
        return { blocks: found.blocks, lockVersion: found.lockVersion, at: found.at, key };
    } catch {
        return null;
    }
}

function write(key: string, { blocks, lockVersion, at }: Backup): boolean {
    try {
        localStorage.setItem(key, JSON.stringify({ blocks, lockVersion, at }));
        return true;
    } catch {
        return false; // full or blocked
    }
}

function keys(): string[] {
    try {
        return Array.from({ length: localStorage.length }, (_, index) => localStorage.key(index) ?? '');
    } catch {
        return [];
    }
}

const newestFirst = (a: Backup, b: Backup) => Date.parse(b.at) - Date.parse(a.at);

/** All there is to offer, newest first: work set aside, and the copies of this page and of closed tabs. */
export function readBackups(owner: BackupOwner, open: ReadonlySet<string>): Backup[] {
    const closed = prefix('draft', owner);
    const aside = prefix('aside', owner);
    return keys()
        .filter((key) => key.startsWith(aside) || (key.startsWith(closed) && !open.has(key.slice(closed.length))))
        .flatMap((key) => read(key) ?? [])
        .sort(newestFirst);
}

/** The copy that follows the work on this page; null when all is saved. */
export function keepDraft(owner: BackupOwner, backup: Backup | null): boolean {
    if (backup) return write(ownKey(owner), backup);
    dropBackup({ key: ownKey(owner) });
    return true;
}

/** A copy of work in progress, not one set aside. */
export const isDraft = ({ key }: Backup) => key?.startsWith('tm-layout-draft:') ?? false;
export const isOwnDraft = (owner: BackupOwner, backup: Backup) => backup.key === ownKey(owner);

/** Keeps work until the person decides, beside what was set aside before. */
export function setAside(owner: BackupOwner, backup: Backup): Backup {
    const key = prefix('aside', owner) + newUuid();
    return write(key, backup) ? { ...backup, key } : { ...backup, key: undefined };
}

export function dropBackup({ key }: Pick<Backup, 'key'>): void {
    try {
        if (key) localStorage.removeItem(key);
    } catch {
        // Blocked storage holds nothing to drop.
    }
}

/** Forgets what is too old or unreadable, and all but the newest few of this layout. Only for the tab that edits. */
export function pruneBackups(owner: BackupOwner, open: ReadonlySet<string>, now = Date.now()): void {
    for (const key of keys()) {
        const tab = STORED.exec(key);
        if (!tab || tab[2] === TAB || open.has(tab[2]!)) continue;
        const backup = read(key);
        if (!backup || !(now - Date.parse(backup.at) < KEPT_DAYS * 86_400_000)) dropBackup({ key });
    }
    readBackups(owner, open)
        .filter((backup) => !isOwnDraft(owner, backup))
        .slice(KEPT)
        .forEach(dropBackup);
}
