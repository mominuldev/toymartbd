import { Switch as UiSwitch } from '@/components/ui/Switch';

/**
 * The settings-row switch (Store settings B · 38 rows): the admin Switch, nudged `mt-0.5` to
 * sit level with a two-line row's title (AUDIT F-9 — one implementation, this alignment kept).
 */
export function Switch({ checked, label, onChange }: { checked: boolean; label: string; onChange: (value: boolean) => void }) {
    return <UiSwitch className="mt-0.5" checked={checked} label={label} onChange={onChange} />;
}
