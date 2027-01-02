import { useEffect, useRef, useState } from 'react';
import { Link, useLocation, useNavigate, useParams, useSearchParams } from 'react-router';
import {
    ArrowDownIcon,
    ArrowLineLeftIcon,
    ArrowLineRightIcon,
    ArrowUpIcon,
    CaretDownIcon,
    CaretRightIcon,
    EyeSlashIcon,
    FolderIcon,
    PackageIcon,
    PlusIcon,
    SlidersHorizontalIcon,
    TagIcon,
} from '@phosphor-icons/react';
import { ApiError } from '@/lib/api';
import { useI18n } from '@/i18n/I18nProvider';
import { can, useMe } from '@/lib/auth';
import { StatusChip } from '@/components/ui/StatusChip';
import { Button, buttonClass } from '@/components/ui/Button';
import { IconButton, iconButtonClass } from '@/components/ui/IconButton';
import { EmptyState } from '@/components/ui/EmptyState';
import { ContentHeader } from '@/components/shell/ContentHeader';
import { QueryError } from '@/components/ui/QueryError';
import { useToast } from '@/components/ui/Toast';
import { CategoryPanel } from './CategoryPanel';
import { categoryGlyph } from './categoryIcons';
import { MAX_DEPTH, flatten, heightOf, useCategoryTree, useMoveCategory, type Category, type MoveInput } from './api';

type Action = 'up' | 'down' | 'indent' | 'outdent';

/** Where each tree button would move a node, or null when the move is not possible. */
function moveFor(action: Action, siblings: Category[], index: number, parent: Category | null, grandSiblings: Category[] | null, depth: number): Omit<MoveInput, 'id'> | null {
    const node = siblings[index]!;
    const parentId = parent?.id ?? null;

    switch (action) {
        case 'up':
            return index > 0 ? { parent_id: parentId, position: index - 1 } : null;
        case 'down':
            return index < siblings.length - 1 ? { parent_id: parentId, position: index + 1 } : null;
        case 'indent': {
            const above = siblings[index - 1];
            if (!above || depth + 1 + heightOf(node) > MAX_DEPTH) return null;
            return { parent_id: above.id, position: (above.children ?? []).length };
        }
        case 'outdent': {
            if (!parent || !grandSiblings) return null;
            return { parent_id: parent.parent_id, position: grandSiblings.findIndex((c) => c.id === parent.id) + 1 };
        }
    }
}

/** The category's picture, else its icon, else a folder. Decorative: the name is beside it. */
function CategoryTile({ node }: { node: Category }) {
    const [Glyph, weight] = categoryGlyph(node.icon) ?? [FolderIcon];
    return (
        <span aria-hidden className={`grid size-9 shrink-0 place-items-center overflow-hidden rounded-sm border border-line-default bg-subtle text-fg-secondary ${node.is_active ? '' : 'opacity-50'}`}>
            {node.image_url ? <img src={node.image_url} alt="" loading="lazy" className="size-full object-cover" /> : <Glyph size={18} weight={weight} />}
        </span>
    );
}

/**
 * Category tree (P4-CAT-08, 06-admin-feature-checklist §Catalog). Reorder, indent and
 * outdent with buttons on every row — fully keyboard operable; focus stays on the
 * button that was pressed after the tree reloads. The server re-checks every move
 * (cycles, three-level limit, archived parents).
 */
export function CategoriesPage() {
    const { t } = useI18n();
    const { data: me } = useMe();
    const { notify } = useToast();
    const tree = useCategoryTree();
    const move = useMoveCategory();
    const [collapsed, setCollapsed] = useState<Set<number>>(new Set());
    const [announcement, setAnnouncement] = useState('');
    const refocus = useRef<string | null>(null);
    const container = useRef<HTMLDivElement>(null);
    const editable = can(me, 'catalog.update');
    const navigate = useNavigate();
    const params = useParams();
    const { pathname } = useLocation();
    const [search] = useSearchParams();
    // The URL is the selection: /categories/:id edits, /categories/new creates (?parent= prefills).
    const creating = pathname.endsWith('/categories/new');
    const selectedId = params.categoryId && /^\d+$/.test(params.categoryId) ? Number(params.categoryId) : null;
    const parentParam = search.get('parent');
    const newParent = creating && parentParam && /^\d+$/.test(parentParam) ? Number(parentParam) : null;
    const panelOpen = creating || selectedId !== null;
    const lastOpened = useRef<number | null>(null);

    // Closing the panel returns focus to the row it was opened from.
    const closePanel = () => {
        lastOpened.current = selectedId ?? newParent;
        navigate('/products/categories');
    };
    useEffect(() => {
        if (panelOpen || lastOpened.current === null) return;
        container.current?.querySelector<HTMLAnchorElement>(`[data-focus-key="${lastOpened.current}:link"]`)?.focus();
        lastOpened.current = null;
    }, [panelOpen]);

    useEffect(() => {
        if (!refocus.current || !container.current) return;
        const target = container.current.querySelector<HTMLButtonElement>(`[data-focus-key="${refocus.current}"]`);
        if (target && !target.disabled) target.focus();
        else container.current.querySelector<HTMLAnchorElement>(`[data-focus-key="${refocus.current.split(':')[0]}:link"]`)?.focus();
        refocus.current = null;
    }, [tree.data]);

    const runMove = (node: Category, action: Action, target: Omit<MoveInput, 'id'>) => {
        move.mutate(
            { id: node.id, ...target },
            {
                onSuccess: () => {
                    refocus.current = `${node.id}:${action}`;
                    if (target.parent_id !== null) setCollapsed((prev) => { const next = new Set(prev); next.delete(target.parent_id!); return next; });
                    setAnnouncement(t('categories.moved', { name: node.name }));
                },
                onError: (error) => notify(error instanceof ApiError ? (error.problem.detail ?? error.problem.title) : t('error.title'), 'danger'),
            },
        );
    };

    const toggle = (id: number) =>
        setCollapsed((prev) => {
            const next = new Set(prev);
            if (next.has(id)) next.delete(id);
            else next.add(id);
            return next;
        });

    const renderLevel = (siblings: Category[], parent: Category | null, grandSiblings: Category[] | null, depth: number) => (
        // A guide line runs down from the middle of the parent's caret, so each branch reads as one group.
        <ul className={`flex flex-col gap-0.5 ${depth === 0 ? '' : 'ms-5 border-s border-line-default ps-2'}`}>
            {siblings.map((node, index) => {
                const children = node.children ?? [];
                const open = !collapsed.has(node.id);
                const selected = node.id === selectedId;
                const products = t('catalog.productCount', { count: node.products_count });
                const actions: { action: Action; icon: typeof ArrowUpIcon; label: string }[] = [
                    { action: 'up', icon: ArrowUpIcon, label: t('categories.moveUp', { name: node.name }) },
                    { action: 'down', icon: ArrowDownIcon, label: t('categories.moveDown', { name: node.name }) },
                    { action: 'outdent', icon: ArrowLineLeftIcon, label: t('categories.outdent', { name: node.name }) },
                    { action: 'indent', icon: ArrowLineRightIcon, label: t('categories.indent', { name: node.name }) },
                ];

                return (
                    <li key={node.id} className="flex flex-col gap-0.5">
                        {/* Figma Categories 212:7132 tree row, restyled on the owner's request (2027-01-02):
                            picture tile, name over its details, product count at the end. The move buttons
                            lie over the row's end on hover and focus, and sit under the open row, so they
                            never squeeze the name. */}
                        <div className={`group relative flex flex-col rounded-sm transition-colors duration-150 ease-standard ${selected ? 'bg-brand-subtle' : 'hover:bg-subtle'}`}>
                            <div className="flex min-h-13 items-center gap-2.5 px-1 py-1.5">
                                {children.length > 0 ? (
                                    <IconButton
                                        size="sm"
                                        aria-expanded={open}
                                        aria-label={t(open ? 'categories.collapse' : 'categories.expand', { name: node.name })}
                                        onClick={() => toggle(node.id)}
                                        className="-me-1.5"
                                    >
                                        {open ? <CaretDownIcon size={14} aria-hidden /> : <CaretRightIcon size={14} aria-hidden />}
                                    </IconButton>
                                ) : (
                                    <span className="-me-1.5 inline-block size-8 shrink-0" aria-hidden />
                                )}
                                <CategoryTile node={node} />
                                <div className="flex min-w-0 flex-1 flex-col">
                                    <div className="flex min-w-0 items-center gap-1.5">
                                        <Link
                                            data-focus-key={`${node.id}:link`}
                                            to={`/products/categories/${node.id}`}
                                            aria-current={selected ? 'page' : undefined}
                                            title={node.name}
                                            className={`min-w-0 truncate ${depth === 0 ? 't-admin-body-strong' : 't-admin-body'} ${node.is_active ? 'text-fg-primary' : 'text-fg-secondary'} hover:underline`}
                                        >
                                            {node.name}
                                        </Link>
                                        {node.is_active && !node.show_in_menu && (
                                            <span className="shrink-0 text-fg-tertiary" title={t('categories.hiddenFromMenu')}>
                                                <EyeSlashIcon size={14} aria-hidden />
                                                <span className="sr-only">{t('categories.hiddenFromMenu')}</span>
                                            </span>
                                        )}
                                    </div>
                                    {(node.name_bn || children.length > 0) && (
                                        <div className="flex min-w-0 items-center gap-1.5 t-admin-caption text-fg-tertiary">
                                            {node.name_bn && (
                                                <span lang="bn" className="min-w-0 truncate">
                                                    {node.name_bn}
                                                </span>
                                            )}
                                            {node.name_bn && children.length > 0 && <span aria-hidden>·</span>}
                                            {children.length > 0 && <span className="shrink-0 tabular">{t('categories.childCount', { count: children.length })}</span>}
                                        </div>
                                    )}
                                </div>
                                {!node.is_active && <StatusChip tone="neutral" label={t('common.archived')} />}
                                {/* This category's own products; the link opens exactly those. */}
                                <Link
                                    to={`/products?category=${node.id}`}
                                    aria-label={`${node.name} — ${products}`}
                                    title={products}
                                    className={`me-1 inline-flex h-6 min-w-11 shrink-0 items-center justify-center gap-1 rounded-xs border border-line-default bg-surface px-1.5 t-admin-caption-strong tabular hover:text-fg-brand ${node.products_count === 0 ? 'text-fg-tertiary' : 'text-fg-primary'}`}
                                >
                                    <PackageIcon size={14} aria-hidden />
                                    {node.products_count}
                                </Link>
                            </div>
                            {editable && (
                                <div
                                    className={`items-center ${
                                        selected
                                            ? 'mx-2 flex border-t border-line-default py-1'
                                            : 'absolute inset-y-0 end-0 hidden rounded-sm bg-subtle px-1 group-focus-within:flex group-hover:flex'
                                    }`}
                                >
                                    {can(me, 'catalog.create') && (
                                        <Link
                                            to={`/products/categories/new?parent=${node.id}`}
                                            aria-label={t('categories.addChild', { name: node.name })}
                                            title={t('categories.addChild', { name: node.name })}
                                            aria-disabled={depth + 1 > MAX_DEPTH || undefined}
                                            onClick={(event) => depth + 1 > MAX_DEPTH && event.preventDefault()}
                                            className={`${iconButtonClass('ghost', 'sm')} aria-disabled:cursor-not-allowed aria-disabled:text-fg-disabled`}
                                        >
                                            <PlusIcon size={14} aria-hidden />
                                        </Link>
                                    )}
                                    {actions.map(({ action, icon: Icon, label }) => {
                                        const target = moveFor(action, siblings, index, parent, grandSiblings, depth);
                                        return (
                                            <IconButton
                                                key={action}
                                                size="sm"
                                                data-focus-key={`${node.id}:${action}`}
                                                aria-label={label}
                                                title={label}
                                                disabled={target === null || move.isPending}
                                                onClick={() => target && runMove(node, action, target)}
                                            >
                                                <Icon size={14} aria-hidden />
                                            </IconButton>
                                        );
                                    })}
                                </div>
                            )}
                        </div>
                        {children.length > 0 && open && renderLevel(children, node, siblings, depth + 1)}
                    </li>
                );
            })}
        </ul>
    );

    const all = flatten(tree.data ?? []).map(({ node }) => node);
    const branches = all.filter((node) => (node.children ?? []).length > 0).map((node) => node.id);
    const allCollapsed = branches.every((id) => collapsed.has(id));

    return (
        <section className="flex flex-col gap-6">
            <ContentHeader
                breadcrumb={[{ label: t('catalog.crumb') }, { label: t('nav.products'), to: '/products' }, { label: t('categories.title') }]}
                title={t('categories.title')}
                subtitle={t('categories.subtitle')}
                actions={
                    <>
                        <Link to="/products/brands" className={buttonClass('outline')}>
                            <TagIcon size={16} aria-hidden />
                            {t('brands.title')}
                        </Link>
                        <Link to="/products/attributes" className={buttonClass('outline')}>
                            <SlidersHorizontalIcon size={16} aria-hidden />
                            {t('attributes.title')}
                        </Link>
                        {can(me, 'catalog.create') && (
                            <Link to="/products/categories/new" className={buttonClass('primary')}>
                                <PlusIcon size={16} aria-hidden />
                                {t('categories.new')}
                            </Link>
                        )}
                    </>
                }
            />

            <p className="sr-only" aria-live="polite">
                {announcement}
            </p>

            {tree.isError ? (
                <QueryError error={tree.error} onRetry={() => void tree.refetch()} />
            ) : tree.isPending ? (
                <p className="t-admin-body text-fg-tertiary" aria-busy="true">
                    {t('common.loading')}
                </p>
            ) : tree.data.length === 0 && !panelOpen ? (
                <EmptyState
                    title={t('categories.empty')}
                    body={t('categories.emptyBody')}
                    actions={
                        can(me, 'catalog.create') && (
                            <Link to="/products/categories/new" className={buttonClass('primary')}>
                                <PlusIcon size={16} aria-hidden />
                                {t('categories.new')}
                            </Link>
                        )
                    }
                />
            ) : (
                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,24rem)_minmax(0,1fr)] xl:grid-cols-[minmax(0,28rem)_minmax(0,1fr)]">
                    <div ref={container} role="region" aria-label={t('categories.treeLabel')} className="flex min-w-0 flex-col rounded-md border border-line-default bg-surface shadow-e1">
                        <div className="flex items-start justify-between gap-3 border-b border-line-default px-5 py-4">
                            <div className="flex min-w-0 flex-col gap-0.5">
                                <h2 className="t-admin-section text-fg-primary">{t('categories.treeLabel')}</h2>
                                <p className="t-admin-caption text-fg-tertiary">{t('categories.treeCount', { top: tree.data.length, total: all.length })}</p>
                                {editable && <p className="t-admin-caption text-fg-tertiary">{t('categories.treeHint')}</p>}
                            </div>
                            {branches.length > 0 && (
                                <Button variant="outline" size="sm" onClick={() => setCollapsed(new Set(allCollapsed ? [] : branches))}>
                                    {t(allCollapsed ? 'categories.expandAll' : 'categories.collapseAll')}
                                </Button>
                            )}
                        </div>
                        <div className="p-2">{renderLevel(tree.data, null, null, 0)}</div>
                    </div>
                    {/* The panel stacks under the tree below 1024 (Figma has no narrow Categories frame). */}
                    {panelOpen ? (
                        <CategoryPanel key={creating ? `new-${newParent ?? ''}` : selectedId} id={creating ? null : selectedId} parentId={newParent} tree={tree.data} onClose={closePanel} />
                    ) : (
                        <EmptyState reason="noDataYet" title={t('categories.pickTitle')} body={t('categories.pickBody')} className="hidden lg:flex" />
                    )}
                </div>
            )}
        </section>
    );
}
