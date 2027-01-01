import type { ReactNode } from 'react';
import type { Icon } from '@phosphor-icons/react';

const tones = {
    info: { box: 'bg-subtle', icon: 'text-feedback-info' },
    warning: { box: 'bg-warning-subtle', icon: 'text-feedback-warning' },
    danger: { box: 'bg-danger-subtle', icon: 'text-feedback-danger' },
} as const;

/** One line under the editor bar: what the person should know about the draft, and what to do about it. */
export function Band({ icon: Glyph, tone = 'info', children, actions }: { icon: Icon; tone?: keyof typeof tones; children: ReactNode; actions?: ReactNode }) {
    return (
        <div role="status" className={`flex shrink-0 flex-wrap items-center gap-x-3 gap-y-2 border-b border-line-default px-4 py-2 ${tones[tone].box}`}>
            <Glyph size={18} aria-hidden className={`shrink-0 ${tones[tone].icon}`} />
            <p className="min-w-52 flex-1 t-admin-body text-fg-primary">{children}</p>
            {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
        </div>
    );
}
