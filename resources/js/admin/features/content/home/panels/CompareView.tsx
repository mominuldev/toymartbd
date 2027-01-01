import type { ReactNode } from 'react';
import { useQueries } from '@tanstack/react-query';
import { useI18n } from '@/i18n/I18nProvider';
import { api } from '@/lib/api';
import { StatusChip, type StatusTone } from '@/components/ui/StatusChip';
import type { Product } from '@/features/catalog/products/api';
import type { BlockType } from '../api';
import { typeLabel } from '../content';
import type { Comparison, ComparisonChange, ComparisonRef } from '../editor/types';
import { useBrandSelectOptions, useCategoryOptions } from '../pickers';
import { pathLabel, referenceOf, valueText, wordDiff, type Reference } from './words';

export const countChanges = (result: Comparison): number => result.added.length + result.removed.length + result.moved.length + result.changed.length;

/** "Product rail · Best sellers", or the type alone. */
export function useSectionName() {
    const { t } = useI18n();
    return (ref: Pick<ComparisonRef, 'label'> & { type: BlockType | null }): string => {
        const type = ref.type ? t(typeLabel(ref.type)) : '';
        return [type, ref.label].filter(Boolean).join(' · ') || t('builder.wholePage');
    };
}

function ProductNames({ ids }: { ids: number[] }) {
    const { locale } = useI18n();
    const found = useQueries({ queries: ids.map((id) => ({ queryKey: ['products', 'one', id], queryFn: (): Promise<Product> => api(`/products/${id}`), staleTime: 5 * 60 * 1000 })) });
    return <>{ids.map((id, i) => { const product = found[i]?.data; return product ? (locale === 'bn' && product.name_bn) || product.name : `#${id}`; }).join(', ')}</>;
}

function OptionNames({ ids, options }: { ids: number[]; options: ReadonlyArray<{ value: number; label: string }> }) {
    return <>{ids.map((id) => options.find((o) => o.value === id)?.label.replace(/^(?:— )+/, '') ?? `#${id}`).join(', ')}</>;
}
const CategoryNames = ({ ids }: { ids: number[] }) => <OptionNames ids={ids} options={useCategoryOptions()} />;
const BrandNames = ({ ids }: { ids: number[] }) => <OptionNames ids={ids} options={useBrandSelectOptions()} />;

/** Ids as the names behind them; an image has none, so it keeps its library number. */
function Names({ kind, ids }: Reference) {
    const { t } = useI18n();
    if (kind === 'product') return <ProductNames ids={ids} />;
    if (kind === 'category') return <CategoryNames ids={ids} />;
    if (kind === 'brand') return <BrandNames ids={ids} />;
    return <>{ids.map((id) => t('builder.compare.image', { id })).join(', ')}</>;
}

/** One side of a change. `skip` leaves out the words only the other side has. */
function Side({ type, change, side, heading }: { type: BlockType; change: ComparisonChange; side: 'from' | 'to'; heading: string }) {
    const { t, locale } = useI18n();
    const value = change[side];
    const reference = referenceOf(change.path, value);
    const text = valueText(type, change.path, value, t, locale);
    const copy = (v: unknown) => typeof v === 'string';
    let body: ReactNode;
    if (reference) body = <Names {...reference} />;
    else if (text === '') body = <span className="text-fg-tertiary">{t('builder.compare.empty')}</span>;
    else if (copy(change.from) && copy(change.to)) {
        body = wordDiff(valueText(type, change.path, change.from, t, locale), valueText(type, change.path, change.to, t, locale))
            .filter((piece) => piece.kind !== (side === 'from' ? 'in' : 'out'))
            .map((piece, index) =>
                piece.kind === 'same' ? (
                    piece.text
                ) : side === 'from' ? (
                    <del key={index} className="rounded-3xs bg-danger-subtle">
                        {piece.text}
                    </del>
                ) : (
                    <ins key={index} className="rounded-3xs bg-success-subtle">
                        {piece.text}
                    </ins>
                ),
            );
    } else body = text;
    return (
        <div className="min-w-0 rounded-xs bg-subtle px-3 py-2">
            <p className="t-admin-caption text-fg-tertiary">{heading}</p>
            <div lang={change.path.endsWith('_bn') ? 'bn' : undefined} className="t-admin-body wrap-anywhere whitespace-pre-line text-fg-primary">
                {body}
            </div>
        </div>
    );
}

function Entry({ tone, chip, name, children }: { tone: StatusTone; chip: string; name: string; children?: ReactNode }) {
    return (
        <li className="flex flex-col gap-2 py-3">
            <div className="flex flex-wrap items-center gap-2">
                <StatusChip tone={tone} label={chip} />
                <p className="min-w-0 t-admin-body-strong text-fg-primary">{name}</p>
            </div>
            {children}
        </li>
    );
}

/**
 * What differs between two states of a layout, older on the left. `compact` (the publish dialog)
 * names the changed fields only.
 */
export function CompareView({ result, from, to, compact = false }: { result: Comparison; from: string; to: string; compact?: boolean }) {
    const { t } = useI18n();
    const nameOf = useSectionName();
    if (countChanges(result) === 0) return <p className="t-admin-body text-fg-secondary">{t('builder.compare.same')}</p>;
    return (
        <ul className="flex flex-col divide-y divide-line-default">
            {result.changed.map((section) => (
                <Entry key={`c${section.uuid}`} tone="info" chip={t('builder.compare.changed')} name={nameOf(section)}>
                    {compact ? (
                        <p className="t-admin-caption text-fg-secondary">{section.changes.map((change) => pathLabel(section.type, change.path, t)).join(', ')}</p>
                    ) : (
                        <ul className="flex flex-col gap-3">
                            {section.changes.map((change) => (
                                <li key={change.path} className="flex flex-col gap-1.5">
                                    <p className="t-admin-caption-strong text-fg-secondary">{pathLabel(section.type, change.path, t)}</p>
                                    <div className="grid gap-2 md:grid-cols-2">
                                        <Side type={section.type} change={change} side="from" heading={from} />
                                        <Side type={section.type} change={change} side="to" heading={to} />
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Entry>
            ))}
            {result.added.map((section) => (
                <Entry key={`a${section.uuid}`} tone="success" chip={t('builder.compare.added')} name={nameOf(section)} />
            ))}
            {result.removed.map((section) => (
                <Entry key={`r${section.uuid}`} tone="danger" chip={t('builder.compare.removed')} name={nameOf(section)} />
            ))}
            {result.moved.map((section) => (
                <Entry key={`m${section.uuid}`} tone="neutral" chip={t('builder.compare.moved')} name={nameOf(section)}>
                    <p className="t-admin-caption text-fg-secondary">{t('builder.compare.places', { from: section.from, to: section.to })}</p>
                </Entry>
            ))}
        </ul>
    );
}
