import { en, type MessageKey } from '@/i18n/messages';
import type { Translate } from './words';

/** The keys that have a `…One` twin, the repo's way of writing a count of one. */
type Counted = { [K in MessageKey]: `${K}One` extends MessageKey ? K : never }[MessageKey] & (`builder.${string}` | `homeBuilder.summary.${string}`);

/** A counted text: `key` for many, `keyOne` for exactly one. */
export function countText(t: Translate, key: Counted, count: number, vars: Record<string, string | number> = {}): string {
    const one: string = `${key}One`;
    return t(count === 1 && one in en ? (one as MessageKey) : key, { ...vars, count });
}
