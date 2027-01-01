import type { BlockType, CmsBlock } from '../api';
import type { EditorBlock, EditorBlockPatch, EditorProblem } from './types';
import { isSetting, relativePath } from './problems';

/*
 * The page in the browser: an ordered list of sections. Everything here is pure and returns the
 * same array when nothing changed, so history and autosave can tell a real edit by identity.
 */

type Bag = Record<string, unknown>;
const isBag = (value: unknown): value is Bag => typeof value === 'object' && value !== null && !Array.isArray(value);

/** A v4 UUID. `crypto.randomUUID` needs a secure context; a local `http://…test` admin has none. */
export function newUuid(): string {
    if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6]! & 0x0f) | 0x40;
    bytes[8] = (bytes[8]! & 0x3f) | 0x80;
    const hex = [...bytes].map((b) => b.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

/** The server's section without what only the server knows (id, position, updated_at). */
export function toEditorBlock(block: CmsBlock): EditorBlock {
    return {
        uuid: block.uuid,
        type: block.type,
        label: block.label,
        content: isBag(block.content) ? block.content : {}, // PHP writes an empty object as []
        is_enabled: block.is_enabled,
        show_en: block.show_en,
        show_bn: block.show_bn,
        show_mobile: block.show_mobile,
        show_desktop: block.show_desktop,
        starts_at: block.starts_at,
        ends_at: block.ends_at,
    };
}

/** In page order, whatever order the response has. */
export const toEditorBlocks = (blocks: readonly CmsBlock[]): EditorBlock[] => [...blocks].sort((a, b) => a.position - b.position).map(toEditorBlock);

export function newBlock(type: BlockType, defaults: Record<string, unknown> | undefined): EditorBlock {
    return {
        uuid: newUuid(),
        type,
        label: null,
        content: structuredClone(defaults ?? {}),
        is_enabled: true,
        show_en: true,
        show_bn: true,
        show_mobile: true,
        show_desktop: true,
        starts_at: null,
        ends_at: null,
    };
}

export function insertAt(blocks: EditorBlock[], block: EditorBlock, to: number): EditorBlock[] {
    const at = Math.min(blocks.length, Math.max(0, to));
    return [...blocks.slice(0, at), block, ...blocks.slice(at)];
}

/** `to` is the gap to drop into, counted before the section is taken out; the length is the end. */
export function moveTo(blocks: EditorBlock[], uuid: string, to: number): EditorBlock[] {
    const from = blocks.findIndex((b) => b.uuid === uuid);
    if (from < 0) return blocks;
    const target = Math.min(blocks.length - 1, Math.max(0, to > from ? to - 1 : to));
    if (target === from) return blocks;
    const rest = blocks.filter((b) => b.uuid !== uuid);
    return [...rest.slice(0, target), blocks[from]!, ...rest.slice(target)];
}

/** Puts the sections in the given order. One the list does not name keeps its place at the end. */
export function reorder(blocks: EditorBlock[], uuids: readonly string[]): EditorBlock[] {
    const rank = new Map(uuids.map((uuid, index) => [uuid, index]));
    const next = [...blocks].sort((a, b) => (rank.get(a.uuid) ?? uuids.length) - (rank.get(b.uuid) ?? uuids.length));
    return next.every((block, index) => block === blocks[index]) ? blocks : next;
}

export function removeBlock(blocks: EditorBlock[], uuid: string): EditorBlock[] {
    return blocks.some((b) => b.uuid === uuid) ? blocks.filter((b) => b.uuid !== uuid) : blocks;
}

/** A copy directly below, under its own identity. */
export function duplicateBlock(blocks: EditorBlock[], uuid: string, copyUuid: string): EditorBlock[] {
    const at = blocks.findIndex((b) => b.uuid === uuid);
    return at < 0 ? blocks : insertAt(blocks, { ...structuredClone(blocks[at]!), uuid: copyUuid }, at + 1);
}

export function patchBlock(blocks: EditorBlock[], uuid: string, patch: EditorBlockPatch): EditorBlock[] {
    const block = blocks.find((b) => b.uuid === uuid);
    if (!block) return blocks;
    const next = { ...block, ...patch };
    return sameValue(block, next) ? blocks : blocks.map((b) => (b === block ? next : b));
}

export function getAt(value: unknown, path: string): unknown {
    if (path === '') return value;
    return path.split('.').reduce<unknown>((at, key) => (typeof at === 'object' && at !== null && Object.hasOwn(at, key) ? (at as Bag)[key] : undefined), value);
}

/** A copy with one value replaced. Everything untouched keeps its identity. */
export function setAt<T>(value: T, path: string, next: unknown): T {
    const [key = '', ...rest] = path.split('.');
    if (Array.isArray(value)) return value.map((item: unknown, index) => (index === Number(key) ? (rest.length ? setAt(item, rest.join('.'), next) : next) : item)) as T;
    const bag = value as Bag;
    return { ...bag, [key]: rest.length ? setAt(bag[key], rest.join('.'), next) : next } as T;
}

/** Equal whatever order the keys arrived in (MySQL sorts JSON keys). A missing key equals `undefined` only. */
export function sameValue(a: unknown, b: unknown): boolean {
    if (Object.is(a, b)) return true;
    if (Array.isArray(a) && Array.isArray(b)) return a.length === b.length && a.every((item, index) => sameValue(item, b[index]));
    if (!isBag(a) || !isBag(b)) return false;
    return [...new Set([...Object.keys(a), ...Object.keys(b)])].every((key) => sameValue(a[key], b[key]));
}

const blank = (value: unknown) => value === undefined || value === null || value === '';

/**
 * True when `server` is what the server makes of `sent`: empty text became null, missing keys got
 * their defaults, times were rewritten in UTC. Recognises our own save after its answer was lost.
 */
export function isSavedFormOf(server: unknown, sent: unknown): boolean {
    if (blank(server)) return blank(sent) || (isBag(sent) && Object.values(sent).every((value) => blank(value) || (Array.isArray(value) && value.length === 0)));
    if (typeof sent === 'string' && typeof server === 'string') return server === sent.trim();
    if (Array.isArray(sent)) return Array.isArray(server) && server.length === sent.length && sent.every((item, index) => isSavedFormOf(server[index], item));
    if (isBag(sent)) return isBag(server) && Object.keys(sent).every((key) => (key === 'starts_at' || key === 'ends_at' ? sameInstant(server[key], sent[key]) : isSavedFormOf(server[key], sent[key])));
    return Object.is(server, sent);
}

function sameInstant(a: unknown, b: unknown): boolean {
    if (blank(a) || blank(b)) return blank(a) && blank(b);
    return Date.parse(String(a)) === Date.parse(String(b));
}

/**
 * The problems that still describe the page after an edit: one whose value changed is being
 * fixed, and one of a removed section is gone. The next save or check has the last word.
 */
export function problemsAfterEdit(problems: EditorProblem[], before: readonly EditorBlock[], after: readonly EditorBlock[]): EditorProblem[] {
    if (problems.length === 0 || before === after) return problems;
    const old = new Map(before.map((b) => [b.uuid, b]));
    const now = new Map(after.map((b) => [b.uuid, b]));
    const next = problems.filter(({ uuid, path }) => {
        if (uuid === null) return true;
        const was = old.get(uuid);
        const is = now.get(uuid);
        if (!is) return false;
        if (!was || was === is) return true;
        if (path === null) return false;
        return sameValue(valueAt(was, path), valueAt(is, path));
    });
    return next.length === problems.length ? problems : next;
}

/** The value a problem's path names: a content field, or one of the section's own settings. */
function valueAt(block: EditorBlock, path: string): unknown {
    return isSetting(path) ? getAt(block, path) : getAt(block.content, relativePath(path));
}

export type DocumentChange = { kind: 'added' | 'removed' | 'changed' | 'hidden' | 'shown'; block: EditorBlock } | { kind: 'order' };

/** What one person changed, for the conflict window. */
export function changesBetween(before: readonly EditorBlock[], after: readonly EditorBlock[]): DocumentChange[] {
    const old = new Map(before.map((b) => [b.uuid, b]));
    const now = new Map(after.map((b) => [b.uuid, b]));
    const changes: DocumentChange[] = [];
    for (const block of after) {
        const was = old.get(block.uuid);
        if (!was) changes.push({ kind: 'added', block });
        else if (!sameValue({ ...was, is_enabled: block.is_enabled }, block)) changes.push({ kind: 'changed', block });
        else if (was.is_enabled !== block.is_enabled) changes.push({ kind: block.is_enabled ? 'shown' : 'hidden', block });
    }
    for (const block of before) if (!now.has(block.uuid)) changes.push({ kind: 'removed', block });
    const kept = (list: readonly EditorBlock[], other: ReadonlyMap<string, EditorBlock>) => list.filter((b) => other.has(b.uuid)).map((b) => b.uuid);
    if (!sameValue(kept(before, now), kept(after, old))) changes.push({ kind: 'order' });
    return changes;
}
