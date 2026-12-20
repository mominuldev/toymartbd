import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, it } from 'vitest';

// Conventions ESLint does not check (eslint.config.js runs the React hook rules only): rule 35 copy, rule 26 hex and px.
const root = join(__dirname, '..');

function files(dir: string): string[] {
    return readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);
        if (statSync(path).isDirectory()) return name === 'test' ? [] : files(path);
        return /\.tsx?$/.test(name) && !/\.test\.tsx?$/.test(name) ? [path] : [];
    });
}

const sources = files(root).map((path) => ({ path: relative(root, path), text: readFileSync(path, 'utf8') }));

// Language names are shown in their own language on purpose (LanguageSwitch).
const allowedText = new Set(['EN', 'বাং', 'TM']);

describe('admin source conventions', () => {
    it('has no hardcoded user-facing text in JSX (rule 35, P3-I18N-03)', () => {
        // JSX text only: .tsx files, and segments free of code punctuation (generics,
        // object literals and arrow bodies all contain at least one of these).
        const offenders = sources.filter(({ path }) => path.endsWith('.tsx')).flatMap(({ path, text }) =>
            [...text.matchAll(/>\s*([^<>{}\n]*[A-Za-zঀ-৿][^<>{}\n]*?)\s*</g)]
                .map((m) => m[1]!.trim())
                .filter((s) => s !== '' && !allowedText.has(s) && !/[,:;=()'"`]/.test(s))
                .map((s) => `${path}: "${s}"`),
        );
        expect(offenders).toEqual([]);
    });

    it('has no hardcoded hex colours or px values in class names (rule 26)', () => {
        const offenders = sources.flatMap(({ path, text }) =>
            [...text.matchAll(/(#[0-9a-fA-F]{3,8}\b|\[\d+(?:\.\d+)?px\])/g)]
                .filter((m) => !text.slice(Math.max(0, m.index! - 2), m.index!).includes('&'))
                .map((m) => `${path}: ${m[0]}`),
        );
        expect(offenders).toEqual([]);
    });

    it("invalidates another feature's queries through its key factory, never a literal key (AUDIT F-12)", () => {
        // Root key → the feature folder that owns it and exports its factory (`orderKeys.all` …).
        // A literal in another feature silently stops invalidating once the owner renames its key.
        const owners: Record<string, string> = {
            orders: 'features/orders/',
            products: 'features/catalog/products/',
            inventory: 'features/inventory/',
            inbox: 'features/inbox/',
            integrations: 'features/integrations/',
            finance: 'features/finance/',
        };
        const offenders = sources.flatMap(({ path, text }) =>
            [...text.matchAll(/queryKey: \['([a-z-]+)'\]/g)]
                .filter((m) => owners[m[1]!] !== undefined && !path.startsWith(owners[m[1]!]!))
                .map((m) => `${path}: ${m[0]}`),
        );
        expect(offenders).toEqual([]);
    });
});
