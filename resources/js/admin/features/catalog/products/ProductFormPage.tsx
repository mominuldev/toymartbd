import { useCallback, useEffect, useId, useMemo, useRef, useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { useForm, useWatch, type FieldPath } from 'react-hook-form';
import { ArrowLeftIcon, ArrowSquareOutIcon, ArrowUUpLeftIcon, CaretDownIcon, ChartLineUpIcon, CheckIcon, CopyIcon, EyeIcon, PrinterIcon, WarningCircleIcon } from '@phosphor-icons/react';
import { storeProductRequestSchema, updateProductRequestSchema } from '@toymart/api-types/zod';
import { fromDhakaInput, toDhakaInput } from '@/lib/dhaka';
import { ApiError } from '@/lib/api';
import { useI18n } from '@/i18n/I18nProvider';
import { can, useMe } from '@/lib/auth';
import { Button, buttonClass } from '@/components/ui/Button';
import { Field, controlHeight, inputClass, monoInputClass } from '@/components/ui/Field';
import { FormActions } from '@/components/ui/FormActions';
import { Input } from '@/components/ui/Input';
import { Select } from '@/components/ui/Select';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { QueryError } from '@/components/ui/QueryError';
import { useToast } from '@/components/ui/Toast';
import { useAttributes } from '../attributes/api';
import { flatten, useCategoryTree } from '../categories/api';
import { genders, productStatuses, useArchiveProduct, useBrandOptions, useDuplicateProduct, useGenerateBarcodes, useMarginPreview, useProduct, useSaveProduct, type GeneratedBarcode, type Margin, type Product } from './api';
import {
    combinations,
    emptyRow,
    formatMoney,
    placeErrors,
    seedVariantRows,
    simpleFromVariants,
    toForm,
    toMatrix,
    toPayload,
    toRelations,
    type FieldError,
    type FormValues,
    type MatrixState,
    type PlacedErrors,
    type RelationRow,
} from './document';
import { ProductStatusChip, TAKA } from './parts';
import { Switch, SwitchInput } from '@/components/ui/Switch';
import { OPEN_SECTION_EVENT, ProductSection } from './ProductSection';
import { VariantMatrixEditor, type StockMode } from './VariantMatrixEditor';
import { GenerateBarcodesButton } from './GenerateBarcodesButton';
import { RelationsEditor } from './RelationsEditor';
import { ImagesPanel, attachPendingImages } from './ImagesPanel';
import { attachVideoToProduct, type Media } from '@/features/media';
import { SeoPanel } from './SeoPanel';
import { DescriptionEditor } from './DescriptionEditor';
import { WriteWithAiDialog, productFieldsFromCopy, type CopyTexts } from '@/features/ai/copy';
import { CertificateFile, StockByBranchCard } from './RailCards';
import { cleanSlug, type Section, sectionLabel, channels, notGeneral, anchor, statusOption, genderOption, URL_PREFIX, AGE_STEPS, noErrors, formatDhakaDateTime, formatDhakaDate, STICKY_OFFSET, SCROLL_KEYS, smoothScroll } from './productFormModel';
import { inputProps, MoneyField } from './ProductFormFields';
import { imageEditCount, imageEditPayload, imageKeys, noImageEdits, patchVideo, uploadVideo, type ImageEdits } from '@/features/catalog/media/api';

/**
 * Product create / edit (B4, Figma "B · 12 Product edit" 241:37883; 768 · 230:22079).
 * One long form, as in Figma: the 744 form column (General, Media, Pricing, URL) beside the
 * 376 rail (Status & visibility, Compliance, Recommendations), then the full-width variant
 * matrix. The tab strip jumps to a section and is URL addressable (`?tab=variants`). The
 * document is saved in one PUT; the generated Zod schema checks its shape first, and both
 * its issues and the server's 422 land on the owning field, grid row or relation.
 */
export function ProductFormPage() {
    const params = useParams();
    const id = params.productId ? Number(params.productId) : null;
    const product = useProduct(id);

    if (id !== null && product.isError) {
        return <QueryError error={product.error} onRetry={() => void product.refetch()} />;
    }
    if (id !== null && !product.data) {
        return <p aria-busy="true" className="sr-only" />;
    }

    return <ProductForm key={product.data ? `${product.data.id}:${product.data.updated_at}` : 'new'} id={id} product={product.data} />;
}

function ProductForm({ id, product }: { id: number | null; product?: Product }) {
    const { t, locale } = useI18n();
    const bn = locale === 'bn';
    const { data: me } = useMe();
    const { notify } = useToast();
    const navigate = useNavigate();
    const [search, setSearch] = useSearchParams();
    const formId = useId();

    const client = useQueryClient();
    const [imageEdits, setImageEdits] = useState<ImageEdits>(noImageEdits);
    // The edits stay on screen until the gallery has been read again, so no old tile flashes by.
    const save = useSaveProduct(id, async (saved) => {
        if (imageEditCount(imageEdits) > 0) await client.refetchQueries({ queryKey: imageKeys.list(saved.id) });
    });
    const archive = useArchiveProduct(id ?? 0);
    const duplicate = useDuplicateProduct(id ?? 0);
    const attributes = useAttributes();
    const categories = useCategoryTree();
    const brands = useBrandOptions();

    const editable = can(me, id === null ? 'catalog.create' : 'catalog.update');
    const canCost = can(me, 'catalog.view_cost');
    // Setting the first prices is part of creating; changing them later needs update_price.
    const canPrice = id === null || can(me, 'catalog.update_price');
    // Stock: opening stock on create (inventory.adjust), read-only afterwards (inventory.view).
    const simpleStock = toForm(product).simple_stock;
    const stockMode: StockMode = id === null ? (can(me, 'inventory.adjust') ? 'opening' : 'hidden') : can(me, 'inventory.view') ? 'readonly' : 'hidden';
    const canArchive = id !== null && product !== undefined && can(me, 'catalog.archive') && product.status !== 'archived';

    const initialMatrix = useMemo(() => toMatrix(product), [product]);
    const initialRelations = useMemo(() => toRelations(product), [product]);
    const [matrix, setMatrix] = useState<MatrixState>(initialMatrix);
    const [relations, setRelations] = useState<RelationRow[]>(initialRelations);
    const [pendingImages, setPendingImages] = useState<Media[]>([]);
    const [pendingVideo, setPendingVideo] = useState<File | Media | null>(null);
    const [placed, setPlaced] = useState<PlacedErrors>(noErrors);
    const [confirming, setConfirming] = useState(false);
    const [leaving, setLeaving] = useState(false);
    const [aiOpen, setAiOpen] = useState(false);
    const [moreOpen, setMoreOpen] = useState(false);
    const addAnother = useRef(false);

    const form = useForm<FormValues>({ defaultValues: toForm(product) });
    const { register, formState, setError, clearErrors, setValue, control, reset, getValues, resetField } = form;
    const type = useWatch({ control, name: 'type' });
    const primaryId = useWatch({ control, name: 'primary_category_id' });
    const ageMin = useWatch({ control, name: 'age_min_months' });
    const ageMax = useWatch({ control, name: 'age_max_months' });
    const featured = useWatch({ control, name: 'is_featured' });
    const publishAt = useWatch({ control, name: 'published_at' });
    const statusNow = useWatch({ control, name: 'status' });
    const salesChannels = useWatch({ control, name: 'sales_channels' });
    const vatRate = useWatch({ control, name: 'vat_rate' });
    const simpleValues = useWatch({ control, name: 'simple' });
    const slug = useWatch({ control, name: 'slug' });
    const videoLink = useWatch({ control, name: 'video_url' });
    const expiresOn = useWatch({ control, name: 'bsti_expires_on' });
    const description = useWatch({ control, name: 'description' });
    const descriptionBn = useWatch({ control, name: 'description_bn' });

    const variantAttributes = useMemo(() => (attributes.data ?? []).filter((a) => a.is_variant_defining), [attributes.data]);
    const combos = useMemo(() => combinations(matrix.options, variantAttributes), [matrix.options, variantAttributes]);
    const flatCategories = useMemo(() => flatten(categories.data ?? []), [categories.data]);

    const stockRows = product?.stock_by_location;
    // Figma 241:37900: every section has its tab; Inventory only once there is stock to show (edit).
    const sections: Section[] = ['general', 'media', 'pricing', 'variants', ...(stockRows ? (['inventory'] as const) : []), 'seo', 'related'];

    // Margins come from the API (rule 1): one preview row per simple product / matrix row.
    const marginRows = useMemo(
        () =>
            type === 'simple'
                ? [{ price: simpleValues.price, cost_price: simpleValues.cost_price }]
                : combos.map((combo) => {
                      const row = matrix.rows[combo.key] ?? emptyRow(combo.valueIds);
                      return { price: row.price, cost_price: row.cost_price };
                  }),
        [type, simpleValues.price, simpleValues.cost_price, combos, matrix.rows],
    );
    const marginPreview = useMarginPreview(marginRows, vatRate, canCost);
    const savedMargins = useMemo(() => new Map((product?.variants ?? []).map((v) => [v.id, v.margin ?? null])), [product]);
    const simpleMargin: Margin | null = marginPreview.data ? (marginPreview.data[0] ?? null) : (product?.margin ?? null);
    const matrixMargins = useMemo(() => {
        const out: Record<string, Margin | null> = {};
        combos.forEach((combo, index) => {
            const saved = matrix.rows[combo.key]?.id;
            out[combo.key] = marginPreview.data ? (marginPreview.data[index] ?? null) : saved ? (savedMargins.get(saved) ?? null) : null;
        });
        return out;
    }, [combos, matrix.rows, marginPreview.data, savedMargins]);
    const requestedRaw = search.get('tab');
    const requested = (requestedRaw === 'images' ? 'media' : requestedRaw) as Section | null;
    const [active, setActive] = useState<Section>(requested && sections.includes(requested) ? requested : 'general');
    /**
     * After a jump (a tab click, `?tab=`, an error) the scroll-spy waits for the reader to
     * scroll on their own. The rail sits beside the form column, so a rail section (Inventory,
     * Related) shares the viewport's top band with a form section that comes earlier in tab
     * order — without this hold the spy would take the tab straight back.
     */
    const spyHeld = useRef(false);

    const goTab = useCallback(
        (next: Section) => {
            setActive(next);
            spyHeld.current = true;
            setSearch(
                (current) => {
                    const params = new URLSearchParams(current);
                    if (next === 'general') params.delete('tab');
                    else params.set('tab', next);
                    return params;
                },
                { replace: true },
            );
            const target = document.getElementById(anchor(next));
            target?.dispatchEvent(new Event(OPEN_SECTION_EVENT));
            target?.scrollIntoView?.({ behavior: smoothScroll(), block: 'start' });
        },
        [setSearch],
    );

    // Open on the section the URL names.
    useEffect(() => {
        if (requested && requested !== 'general') {
            spyHeld.current = true;
            const target = document.getElementById(anchor(requested));
            target?.dispatchEvent(new Event(OPEN_SECTION_EVENT));
            target?.scrollIntoView?.({ block: 'start' });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps -- runs once per mount by design
    }, []);

    // Scroll-spy: the first section (in tab order) in the top third of the viewport, below the
    // sticky topbar and tab strip, is the active tab — once the reader scrolls by hand.
    const sectionKey = sections.join();
    useEffect(() => {
        if (typeof IntersectionObserver === 'undefined') return;
        const visible = new Map<string, boolean>();
        const pick = () => {
            if (spyHeld.current) return;
            const first = sections.find((s) => visible.get(anchor(s)));
            if (first) setActive(first);
        };
        const observer = new IntersectionObserver(
            (entries) => {
                for (const entry of entries) visible.set(entry.target.id, entry.isIntersecting);
                pick();
            },
            { rootMargin: `-${STICKY_OFFSET}px 0px -65% 0px` },
        );
        for (const s of sections) {
            const el = document.getElementById(anchor(s));
            if (el) observer.observe(el);
        }
        // Wheel, touch and the scroll keys are the reader's own scrolling: release the hold.
        const release = (event: Event) => {
            if (event instanceof KeyboardEvent && !SCROLL_KEYS.has(event.key)) return;
            if (!spyHeld.current) return;
            spyHeld.current = false;
            pick();
        };
        window.addEventListener('wheel', release, { passive: true });
        window.addEventListener('touchmove', release, { passive: true });
        window.addEventListener('keydown', release);
        return () => {
            observer.disconnect();
            window.removeEventListener('wheel', release);
            window.removeEventListener('touchmove', release);
            window.removeEventListener('keydown', release);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps -- keyed on a content key; helpers are rebuilt from deps already listed
    }, [sectionKey]);

    // Unsaved state per section, for the dots and the save bar.
    const dirtyFields = formState.dirtyFields;
    const matrixDirty = JSON.stringify(matrix) !== JSON.stringify(initialMatrix);
    const relationsDirty = JSON.stringify(relations) !== JSON.stringify(initialRelations);
    const generalKeys = Object.keys(dirtyFields).filter((k) => !notGeneral.has(k));
    const simpleKeys = Object.values(dirtyFields.simple ?? {}).filter(Boolean).length + (dirtyFields.vat_rate ? 1 : 0);
    const seoKeys = Object.values(dirtyFields.seo ?? {}).filter(Boolean).length;
    const dirtySections: Record<Section, boolean> = {
        general: generalKeys.length > 0,
        media: Boolean(dirtyFields.video_url) || imageEditCount(imageEdits) > 0,
        pricing: simpleKeys > 0,
        variants: matrixDirty,
        inventory: false,
        seo: seoKeys > 0,
        related: relationsDirty,
    };
    const dirtyCount = Object.values(dirtySections).filter(Boolean).length;
    const changeCount = generalKeys.length + simpleKeys + seoKeys + (dirtyFields.video_url ? 1 : 0) + imageEditCount(imageEdits) + (matrixDirty ? 1 : 0) + (relationsDirty ? 1 : 0);

    const errorSections: Record<Section, boolean> = {
        general: Object.keys(formState.errors).some((k) => !notGeneral.has(k)) || placed.other.length > 0,
        media: Boolean(formState.errors.video_url),
        pricing: Boolean(formState.errors.simple ?? formState.errors.vat_rate),
        variants: placed.matrix.length > 0 || Object.keys(placed.rows).length > 0,
        inventory: false,
        seo: Boolean(formState.errors.seo),
        related: Object.keys(placed.relations).length > 0,
    };

    const place = useCallback(
        (errors: FieldError[]) => {
            const next = placeErrors(errors, getValues('type'), combos, relations);
            for (const { field, message } of next.form) setError(field as FieldPath<FormValues>, { message });
            setPlaced(next);
            const owner = (field: string) => (field.startsWith('simple.') || field === 'vat_rate' ? 'pricing' : field.startsWith('seo.') ? 'seo' : field === 'video_url' ? 'media' : 'general');
            const first = (['general', 'media', 'pricing', 'variants', 'seo', 'related'] as Section[]).find((name) =>
                name === 'general'
                    ? next.form.some((f) => owner(f.field) === 'general') || next.other.length > 0
                    : name === 'media' || name === 'pricing' || name === 'seo'
                      ? next.form.some((f) => owner(f.field) === name)
                      : name === 'variants'
                        ? next.matrix.length > 0 || Object.keys(next.rows).length > 0
                        : Object.keys(next.relations).length > 0,
            );
            if (first && sections.includes(first)) goTab(first);
            // Errors in the "More details" fields open it.
            if (next.form.some((f) => ['short_description', 'short_description_bn', 'gender', 'is_educational'].includes(f.field))) setMoreOpen(true);
        },
        // eslint-disable-next-line react-hooks/exhaustive-deps -- keyed on a content key; helpers are rebuilt from deps already listed
        [combos, relations, getValues, setError, goTab, sectionKey],
    );

    /**
     * The matrix decides the type (Figma has no type select): any option makes the product
     * variable, none makes it simple — on a new product and, since 2026-11-16 (owner decision),
     * on a saved one too. Turning simple → variable seeds the new rows from the simple item (the
     * first row keeps its SKU, barcode and stock); variable → simple brings the default variant
     * back as the simple item. The server keeps those same variants (VariantMatrix).
     */
    const keptLabel = product?.type === 'variable' && type === 'simple' ? (simpleFromVariants(product, matrix.rows)?.label ?? null) : null;
    const conversionNotice =
        type === 'variable' ? t('products.matrix.toVariable') : keptLabel ? t('products.matrix.toSimple', { variant: keptLabel }) : t('products.matrix.toSimpleNoName');

    const changeMatrix = (next: MatrixState) => {
        const current = getValues('type');
        const nextType = next.options.length > 0 ? 'variable' : 'simple';
        // Converting a saved simple product: every row added before saving starts from its price.
        const converting = nextType === 'variable' && product?.type === 'simple';
        if (current === nextType && !converting) {
            setMatrix(next);
            return;
        }
        if (nextType === 'variable') {
            const kept = product?.type === 'simple' ? (product.variants.find((v) => v.is_default) ?? product.variants[0]) : undefined;
            setMatrix(seedVariantRows(next, combinations(next.options, variantAttributes), getValues('simple'), kept ? { id: kept.id, stock: kept.stock ?? null } : undefined));
        } else {
            setMatrix(next);
            const back = product?.type === 'variable' ? simpleFromVariants(product, matrix.rows) : null;
            if (back) {
                setValue('simple', back.fields, { shouldDirty: true });
                setValue('simple_stock', back.stock);
            }
        }
        if (current !== nextType) setValue('type', nextType, { shouldDirty: true });
    };

    // In-store barcodes (owner request 2026-11-16) for saved variants whose barcode is empty on
    // screen. The codes land in the form as saved values, so other unsaved edits stay as they are.
    const generateBarcodes = useGenerateBarcodes(id ?? 0);
    const canGenerateBarcodes = id !== null && can(me, 'catalog.update');
    const simpleVariantId = product?.type === 'simple' ? (product.variants.find((v) => v.is_default) ?? product.variants[0])?.id : undefined;
    const matrixRows = combos.map((combo) => matrix.rows[combo.key] ?? emptyRow(combo.valueIds));
    const barcodeMissing =
        type === 'variable'
            ? matrixRows.flatMap((row) => (row.id !== null && row.status === 'active' && row.barcode.trim() === '' ? [row.id] : []))
            : simpleVariantId !== undefined && simpleValues.barcode.trim() === ''
              ? [simpleVariantId]
              : [];
    const barcodeUnsaved = type === 'variable' ? matrixRows.filter((row) => row.id === null && row.barcode.trim() === '').length : 0;
    const applyBarcodes = (generated: GeneratedBarcode[]) => {
        const codes = new Map(generated.map((g) => [g.id, g.barcode]));
        setMatrix((current) => ({
            ...current,
            rows: Object.fromEntries(Object.entries(current.rows).map(([key, row]) => [key, row.id !== null && codes.has(row.id) && row.barcode.trim() === '' ? { ...row, barcode: codes.get(row.id) ?? '' } : row])),
        }));
        const simpleCode = simpleVariantId !== undefined ? codes.get(simpleVariantId) : undefined;
        if (simpleCode && getValues('simple.barcode').trim() === '') resetField('simple.barcode', { defaultValue: simpleCode });
    };
    const generateMissing = async (variantIds: number[]) => {
        const generated = await generateBarcodes.mutateAsync(variantIds);
        applyBarcodes(generated);
        notify(t('products.barcodes.generated', { count: generated.length }));
    };
    /** Write with AI → "Use these texts": fill the fields and mark them dirty. Save product saves; the slug never changes. */
    const applyAiTexts = (texts: CopyTexts) => {
        for (const [path, value] of productFieldsFromCopy(texts)) setValue(path, value, { shouldDirty: true });
        notify(t('aiCopy.used'));
    };
    const onGenerateBarcodes = () => void generateMissing(barcodeMissing).catch((error: unknown) => notify(error instanceof ApiError ? (error.problem.detail ?? error.problem.title) : t('error.title'), 'danger'));
    const barcodeButton = canGenerateBarcodes && (
        <GenerateBarcodesButton
            missing={barcodeMissing.length}
            unsaved={barcodeUnsaved}
            pending={generateBarcodes.isPending}
            disabled={save.isPending}
            onGenerate={onGenerateBarcodes}
            single={type === 'simple'}
        />
    );

    const discard = () => {
        reset(toForm(product));
        setMatrix(initialMatrix);
        setRelations(initialRelations);
        setImageEdits(noImageEdits);
        setPlaced(noErrors);
    };

    const submit = () => {
        clearErrors();
        setPlaced(noErrors);
        const values = getValues();

        // The JSON-LD override must be a JSON object; say so on the field, in words.
        const override = values.seo.schema_override.trim();
        if (override !== '') {
            let parsedOverride: unknown = null;
            try {
                parsedOverride = JSON.parse(override);
            } catch {
                parsedOverride = null;
            }
            if (parsedOverride === null || typeof parsedOverride !== 'object' || Array.isArray(parsedOverride)) {
                setError('seo.schema_override', { message: t('products.seo.schemaInvalid') });
                goTab('seo');
                return;
            }
        }

        // Enter and ⌘S save without leaving the field, so its blur clean-up has not run.
        const payload = {
            ...toPayload({ ...values, slug: cleanSlug(values.slug) }, { canCost, canOpeningStock: stockMode === 'opening', combos, matrix, relations, product }),
            ...imageEditPayload(imageEdits),
        };
        const another = addAnother.current;
        addAnother.current = false;

        // Shape check with the schema generated from the API's FormRequest (rule 27).
        const schema = id === null ? storeProductRequestSchema : updateProductRequestSchema;
        const parsed = schema.safeParse(payload);
        if (!parsed.success) {
            place(parsed.error.issues.map((issue) => ({ field: issue.path.join('.'), message: issue.path[0] === 'slug' && issue.code === 'invalid_format' ? t('products.slug.invalid') : issue.message })));
            return;
        }

        save.mutate(payload, {
            onSuccess: async (saved) => {
                setImageEdits(noImageEdits);
                notify(t(id === null ? 'products.created' : 'products.saved'));
                if (id === null && pendingImages.length > 0) {
                    const failed = await attachPendingImages(saved.id, pendingImages);
                    setPendingImages([]);
                    if (failed > 0) notify(t('products.images.attachFailed', { count: failed }), 'danger');
                }
                if (id === null && pendingVideo !== null) {
                    await (pendingVideo instanceof File ? uploadVideo(saved.id, pendingVideo) : attachVideoToProduct(saved.id, pendingVideo.id))
                        .then(({ video_file }) => patchVideo(client, saved.id, { video_file }))
                        .catch(() => notify(t('products.images.videoFailed'), 'danger'));
                    setPendingVideo(null);
                }
                if (another) {
                    if (id === null) {
                        // Same route, same form instance: start a fresh document.
                        reset(toForm());
                        setMatrix(toMatrix());
                        setRelations([]);
                        goTab('general');
                    } else {
                        navigate('/products/new');
                    }
                } else if (id === null) {
                    navigate(`/products/${saved.id}${active === 'general' ? '' : `?tab=${active}`}`, { replace: true });
                }
            },
            onError: (error) => {
                if (error instanceof ApiError && error.status === 422) {
                    place(error.problem.errors ?? []);
                } else {
                    notify(error instanceof ApiError ? (error.problem.detail ?? error.problem.title) : t('error.title'), 'danger');
                }
            },
        });
    };

    // ⌘S / Ctrl+S saves from anywhere in the form (A7 FormActions).
    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 's') {
                event.preventDefault();
                if (editable && !save.isPending) submit();
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    });

    /** The Category select is the product's only category in the form; it is also the primary one. */
    const choosePrimary = (value: string) => {
        setValue('category_ids', value === '' ? [] : [Number(value)], { shouldDirty: true });
        setValue('primary_category_id', value, { shouldDirty: true });
    };

    const errorOf = (field: FieldPath<FormValues>): string | undefined => {
        const parts = field.split('.');
        let node: unknown = formState.errors;
        for (const part of parts) node = (node as Record<string, unknown> | undefined)?.[part];
        return (node as { message?: string } | undefined)?.message;
    };

    const primaryCategory = flatCategories.find((c) => String(c.node.id) === primaryId)?.node;
    const defaultSku = product?.variants.find((v) => v.is_default)?.sku;
    const categoryName = (node: { name: string; name_bn: string | null }) => (bn ? (node.name_bn ?? node.name) : node.name);

    const ageLabel = (months: number) => {
        if (months < 24 && months % 12 !== 0) return t('products.age.months', { count: months });
        if (months % 12 === 0) return t('products.age.years', { count: months / 12 });
        return t('products.age.yearsMonths', { years: Math.floor(months / 12), months: months % 12 });
    };
    const ageOptions = (current: string) => {
        const steps = new Set(AGE_STEPS);
        if (current !== '' && Number.isInteger(Number(current))) steps.add(Number(current));
        return [...steps].sort((a, b) => a - b);
    };

    const publishIso = fromDhakaInput(publishAt);
    const scheduled = publishIso !== null && Date.parse(publishIso) > Date.now();
    const savedScheduled = product?.status === 'active' && !product.is_live && product.published_at !== null && Date.parse(product.published_at) > Date.now();
    const publishedSince = product?.published_at ? formatDhakaDateTime(product.published_at, locale).split(',')[0] : null;

    // SlugField: a live product's URL change needs the redirect acknowledgement (the server enforces it too).
    const slugChanged = Boolean(product?.is_live) && slug.trim() !== '' && slug.trim() !== product?.slug;
    const slugOk = !slugChanged && product !== undefined && slug.trim() === product.slug && product.seo.checklist.items.some((i) => i.key === 'slug' && i.status === 'pass');

    const bstiHint = product?.compliance.expired && expiresOn === product.compliance.bsti_expires_on
        ? t('products.bsti.expired', { date: formatDhakaDate(expiresOn, locale) })
        : expiresOn
          ? t('products.bsti.expires', { date: formatDhakaDate(expiresOn, locale) })
          : undefined;

    const vatField = (
        <Field label={t('products.field.vat')} hint={t('products.field.vatHint')} error={errorOf('vat_rate')}>
            {(ids) => <Input {...inputProps(ids)} suffix="%" inputMode="decimal" autoComplete="off" className="[&_input]:tabular-nums" {...register('vat_rate')} />}
        </Field>
    );
    const descError = errorOf('description') ?? errorOf('description_bn');

    return (
        <section className="flex flex-col gap-6 pb-4">
            {/* ContentHeader 187:530 (241:37888) */}
            <div className="flex flex-wrap items-center gap-4">
                <div className="flex min-w-0 flex-1 flex-col gap-1">
                    <nav aria-label={t('products.breadcrumb')} className="t-admin-caption text-fg-tertiary max-lg:hidden">
                        <span>{t('catalog.crumb')}</span>
                        <span aria-hidden> / </span>
                        <Link to="/products" className="hover:underline">
                            {t('catalog.tab.products')}
                        </Link>
                        {product && <span aria-hidden> / </span>}
                        {product && <span>{product.name}</span>}
                    </nav>
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="t-admin-page-title text-fg-primary">{product ? product.name : t('products.new')}</h1>
                        {product && <ProductStatusChip status={product.status} />}
                    </div>
                    {product && (
                        <p className="t-admin-body text-fg-secondary max-lg:hidden">
                            {[defaultSku, primaryCategory ? categoryName(primaryCategory) : null, t('products.updatedAt', { date: formatDhakaDateTime(product.updated_at, locale) })]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                    )}
                </div>
                <Link
                    to="/products"
                    className={buttonClass('outline')}
                    onClick={(event) => {
                        // A new tab (⌘/Ctrl/Shift-click) leaves this page and its edits alone.
                        if (dirtyCount === 0 || event.metaKey || event.ctrlKey || event.shiftKey) return;
                        event.preventDefault();
                        setLeaving(true);
                    }}
                >
                    <ArrowLeftIcon size={16} aria-hidden />
                    {t('products.back')}
                </Link>
                {product &&
                    (product.is_live ? (
                        <a href={product.storefront_url} target="_blank" rel="noopener" className={buttonClass('outline')} title={dirtyCount > 0 ? t('products.preview.saved') : undefined}>
                            <EyeIcon size={16} aria-hidden />
                            {t('products.preview')}
                            <span className="sr-only"> {t('products.preview.newTab')}</span>
                        </a>
                    ) : (
                        // The shop has no page for it yet (404): say why instead of opening one. Focusable, so the reason is reachable.
                        <Button variant="outline" aria-disabled title={t('products.preview.notLive')} className="text-fg-disabled" onClick={() => notify(t('products.preview.notLive'))}>
                            <EyeIcon size={16} aria-hidden />
                            {t('products.preview')}
                        </Button>
                    ))}
                {product && (
                    // Print labels is its own page with this product chosen. With unsaved edits it
                    // opens in a new tab, so leaving never throws the edits away; it prints saved data.
                    <Link
                        to={`/products/labels?ids=${product.id}`}
                        className={buttonClass('outline')}
                        {...(dirtyCount > 0 ? { target: '_blank', rel: 'noopener', title: t('labelsPage.newTab') } : {})}
                    >
                        <PrinterIcon size={16} aria-hidden />
                        {t('products.labels.open')}
                    </Link>
                )}
                {product && can(me, 'catalog.create') && (
                    <Button
                        variant="outline"
                        disabled={duplicate.isPending}
                        onClick={() =>
                            duplicate.mutate(undefined, {
                                onSuccess: (copy) => {
                                    notify(t('products.duplicated'));
                                    navigate(`/products/${copy.id}`);
                                },
                                onError: (error) => notify(error instanceof ApiError ? error.problem.title : t('error.title'), 'danger'),
                            })
                        }
                    >
                        <CopyIcon size={16} aria-hidden />
                        {t('products.duplicate')}
                    </Button>
                )}
            </div>

            {/* Section tabs (AdminTab 185:125) with the unsaved / error dot after the label (241:37900).
                Below 1024: a scrolling chip strip (230:22079); ≥ 1024: underline tabs on a baseline. */}
            {/* Sticky under the topbar (behaviour only), so the active tab stays in view; the canvas
                band behind it spans the content gutter so cards scroll out of sight beneath it. */}
            <div className="sticky top-15 z-10 -mx-4 bg-canvas px-4 max-lg:-my-2 max-lg:py-2 md:-mx-5 md:px-5 xl:-mx-6 xl:px-6">
            <nav aria-label={t('products.tabs')} className="-mx-1 flex gap-2 overflow-x-auto overflow-y-hidden scrollbar-none px-1 lg:gap-0.5 lg:border-b lg:border-line-default">
                {sections.map((name) => {
                    const current = active === name;
                    const dot = errorSections[name] ? 'bg-danger' : dirtySections[name] ? 'bg-brand' : null;
                    return (
                        <span key={name} className="flex shrink-0 items-center gap-0.5 lg:items-start">
                            <a
                                href={`#${anchor(name)}`}
                                aria-current={current ? 'location' : undefined}
                                onClick={(event) => {
                                    event.preventDefault();
                                    goTab(name);
                                }}
                                className={`flex h-8 items-center rounded-sm border px-3 whitespace-nowrap lg:-mb-px lg:h-10 lg:rounded-none lg:border-0 lg:border-b-2 ${
                                    current
                                        ? 'border-brand bg-brand-subtle t-admin-button text-fg-primary lg:bg-transparent'
                                        : 'border-line-default t-admin-body text-fg-secondary hover:text-fg-primary lg:border-transparent'
                                }`}
                            >
                                {t(sectionLabel[name])}
                                {errorSections[name] ? <span className="sr-only"> {t('products.tabHasErrors')}</span> : dirtySections[name] ? <span className="sr-only"> {t('products.tabUnsaved')}</span> : null}
                            </a>
                            {dot && <span aria-hidden className={`size-1.5 shrink-0 rounded-full ${dot}`} />}
                        </span>
                    );
                })}
            </nav>
            </div>

            <form
                id={formId}
                noValidate
                onSubmit={(event) => {
                    event.preventDefault();
                    submit();
                }}
                className="flex flex-col gap-6"
            >
                {placed.other.length > 0 && (
                    <div role="alert" className="flex flex-col gap-1 rounded-md border border-line-danger bg-danger-subtle p-4">
                        {placed.other.map((message) => (
                            <p key={message} className="flex items-center gap-1.5 t-admin-body text-fg-primary">
                                <WarningCircleIcon size={16} weight="fill" aria-hidden className="shrink-0 text-feedback-danger" />
                                {message}
                            </p>
                        ))}
                    </div>
                )}

                <fieldset disabled={!editable || save.isPending} className="contents">
                    {/* Columns: form 744 + rail 376 at 1440 (288 at 1024); the rail drops below the form under 1024. */}
                    <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_--spacing(72)] xl:grid-cols-[minmax(0,1fr)_--spacing(94)]">
                        <div className="flex min-w-0 flex-col gap-6">
                            {/* General (241:37913) */}
                            <ProductSection id={anchor('general')} title={t('products.section.general')} description={t('products.section.generalHint')} defaultOpen forceOpen={errorSections.general}>
                                <div className="grid gap-4 lg:grid-cols-2">
                                    <Field label={t('products.field.name')} hint={t('products.field.nameHint')} error={errorOf('name')} required>
                                        {(ids) => <input {...inputProps(ids)} className={`${controlHeight.md} ${inputClass}`} {...register('name')} />}
                                    </Field>
                                    <Field label={t('products.field.nameBn')} hint={t('products.field.nameBnHint')} error={errorOf('name_bn')}>
                                        {(ids) => <input {...inputProps(ids)} lang="bn" className={`${controlHeight.md} ${inputClass}`} {...register('name_bn')} />}
                                    </Field>
                                </div>

                                {/* Description — "desc" 241:37921: RichTextToolbar 201:1570 over the editor; HTML, sanitised by the API. */}
                                <DescriptionEditor
                                    value={{ en: description, bn: descriptionBn }}
                                    onChange={(lang, html) => setValue(lang === 'en' ? 'description' : 'description_bn', html, { shouldDirty: true })}
                                    error={descError}
                                    invalid={{ en: Boolean(errorOf('description')), bn: Boolean(errorOf('description_bn')) }}
                                    disabled={!editable || save.isPending}
                                    onAiWrite={id !== null && editable ? () => setAiOpen(true) : undefined}
                                />
                                {aiOpen && id !== null && <WriteWithAiDialog productId={id} onClose={() => setAiOpen(false)} onUse={applyAiTexts} />}

                                {/* Category · Brand · Age (241:37927) */}
                                <div className="grid gap-4 lg:grid-cols-3">
                                    <Field label={t('products.field.category')} error={errorOf('primary_category_id') ?? errorOf('category_ids')}>
                                        {(ids) => (
                                            <Select key={`${flatCategories.length}`} {...inputProps(ids)} value={primaryId} onChange={(e) => choosePrimary(e.target.value)}>
                                                <option value="">{t('products.field.choose')}</option>
                                                {flatCategories.map(({ node, depth }) => (
                                                    <option key={node.id} value={node.id}>
                                                        {`${'  '.repeat(depth)}${categoryName(node)}`}
                                                    </option>
                                                ))}
                                            </Select>
                                        )}
                                    </Field>
                                    <Field label={t('products.field.brand')} error={errorOf('brand_id')}>
                                        {(ids) => (
                                            <Select key={brands.data?.length ?? 0} {...inputProps(ids)} {...register('brand_id')}>
                                                <option value="">{t('products.field.noBrand')}</option>
                                                {product?.brand && !(brands.data ?? []).some((b) => b.id === product.brand?.id) && <option value={product.brand.id}>{product.brand.name}</option>}
                                                {(brands.data ?? []).map((brand) => (
                                                    <option key={brand.id} value={brand.id}>
                                                        {bn ? (brand.name_bn ?? brand.name) : brand.name}
                                                    </option>
                                                ))}
                                            </Select>
                                        )}
                                    </Field>
                                    <fieldset className="flex min-w-0 flex-col gap-1.5">
                                        <legend className="mb-1.5 t-admin-body-strong text-fg-primary">{t('products.field.age')}</legend>
                                        <div className="flex items-center gap-1.5">
                                            <Select aria-label={t('products.field.ageMin')} aria-invalid={errorOf('age_min_months') ? true : undefined} className="min-w-0 flex-1" {...register('age_min_months')}>
                                                <option value="">{t('products.age.any')}</option>
                                                {ageOptions(ageMin).map((m) => (
                                                    <option key={m} value={m}>
                                                        {ageLabel(m)}
                                                    </option>
                                                ))}
                                            </Select>
                                            <span aria-hidden className="t-admin-body text-fg-secondary">
                                                –
                                            </span>
                                            <Select aria-label={t('products.field.ageMax')} aria-invalid={errorOf('age_max_months') ? true : undefined} className="min-w-0 flex-1" {...register('age_max_months')}>
                                                <option value="">{t('products.age.any')}</option>
                                                {ageOptions(ageMax).map((m) => (
                                                    <option key={m} value={m}>
                                                        {ageLabel(m)}
                                                    </option>
                                                ))}
                                            </Select>
                                        </div>
                                        {(errorOf('age_min_months') ?? errorOf('age_max_months')) && (
                                            <p className="flex items-start gap-1 t-admin-caption text-fg-primary">
                                                <WarningCircleIcon size={14} aria-hidden className="mt-px shrink-0 text-feedback-danger" />
                                                {errorOf('age_min_months') ?? errorOf('age_max_months')}
                                            </p>
                                        )}
                                    </fieldset>
                                </div>

                                {/* Fields the API has but the Figma frame does not show, kept one click away. */}
                                <details open={moreOpen} onToggle={(e) => setMoreOpen((e.target as HTMLDetailsElement).open)} className="group flex flex-col">
                                    <summary className="flex w-fit cursor-pointer list-none items-center gap-1.5 t-admin-body-strong text-fg-primary [&::-webkit-details-marker]:hidden">
                                        <CaretDownIcon size={16} aria-hidden className="-rotate-90 transition-transform duration-150 ease-standard group-open:rotate-0" />
                                        {t('products.moreDetails')}
                                    </summary>
                                    <div className="mt-3.5 flex flex-col gap-3.5">
                                        <div className="grid gap-4 lg:grid-cols-2">
                                            <Field label={t('products.field.shortDescription')} hint={t('products.field.shortDescriptionHint')} error={errorOf('short_description')}>
                                                {(ids) => <textarea {...inputProps(ids)} rows={2} className={`${inputClass} py-2`} {...register('short_description')} />}
                                            </Field>
                                            <Field label={t('products.field.shortDescriptionBn')} error={errorOf('short_description_bn')}>
                                                {(ids) => <textarea {...inputProps(ids)} rows={2} lang="bn" className={`${inputClass} py-2`} {...register('short_description_bn')} />}
                                            </Field>
                                        </div>
                                        <div className="grid items-end gap-4 lg:grid-cols-2">
                                            <Field label={t('products.field.gender')} error={errorOf('gender')}>
                                                {(ids) => (
                                                    <Select {...inputProps(ids)} {...register('gender')}>
                                                        <option value="">{t('products.gender.none')}</option>
                                                        {genders.map((g) => (
                                                            <option key={g} value={g}>
                                                                {t(genderOption[g])}
                                                            </option>
                                                        ))}
                                                    </Select>
                                                )}
                                            </Field>
                                            <label className="flex h-10 items-center gap-3 t-admin-body text-fg-primary">
                                                <SwitchInput {...register('is_educational')} />
                                                {t('products.field.educational')}
                                            </label>
                                        </div>
                                    </div>
                                </details>
                            </ProductSection>

                            {/* Media — ImageUploader 201:1035 */}
                            <div id={anchor('media')} className="scroll-mt-32">
                                <ImagesPanel
                                    product={product}
                                    disabled={!editable || save.isPending}
                                    edits={imageEdits}
                                    onEditsChange={setImageEdits}
                                    pending={pendingImages}
                                    onPendingChange={id === null ? setPendingImages : undefined}
                                    onPendingVideo={id === null ? setPendingVideo : undefined}
                                    video={{
                                        file: imageEdits.video ? { name: imageEdits.video.filename, url: imageEdits.video.public_url } : imageEdits.videoRemoved ? null : product ? (product.video_file ?? null) : pendingVideo && (pendingVideo instanceof File ? { name: pendingVideo.name, url: null } : { name: pendingVideo.filename, url: pendingVideo.public_url }),
                                        stored: Boolean(product?.video_file),
                                        link: videoLink,
                                        position: product?.video_position ?? null,
                                        linkError: errorOf('video_url'),
                                        onLinkChange: (link) => {
                                            clearErrors('video_url');
                                            setValue('video_url', link, { shouldDirty: true });
                                        },
                                    }}
                                />
                            </div>

                            {/* Pricing (FormSection 241:37938) — a simple product's one variant. */}
                            {type === 'variable' && (
                                /* A variable product prices each variant in the matrix; its VAT rate is the product's. */
                                <ProductSection id={anchor('pricing')} title={t('products.section.pricing')} description={t('products.section.pricingVariableHint')} forceOpen={errorSections.pricing}>
                                    <div className="grid gap-4 lg:grid-cols-2">{vatField}</div>
                                </ProductSection>
                            )}
                            {type === 'simple' && (
                                <ProductSection id={anchor('pricing')} title={t('products.section.pricing')} description={t('products.section.pricingHint')} forceOpen={errorSections.pricing}>
                                    {!canPrice && <p className="rounded-sm bg-subtle px-3 py-2 t-admin-caption text-fg-secondary">{t('products.pricing.locked')}</p>}
                                    <div className="grid gap-4 lg:grid-cols-2">
                                        <MoneyField label={t('products.field.price')} hint={t('products.field.priceHint')} field="price" readOnly={!canPrice} form={form} error={errorOf('simple.price')} required />
                                        <MoneyField label={t('products.field.compareAt')} hint={t('products.field.compareAtHint')} field="compare_at_price" readOnly={!canPrice} form={form} error={errorOf('simple.compare_at_price')} />
                                        {canCost && <MoneyField label={t('products.field.costPrice')} hint={t('products.field.costHint')} field="cost_price" form={form} error={errorOf('simple.cost_price')} />}
                                        {vatField}
                                        <MoneyField label={t('products.field.wholesale')} field="wholesale_price" readOnly={!canPrice} form={form} error={errorOf('simple.wholesale_price')} />
                                        <Field label={t('products.field.sku')} hint={t('products.field.skuHint')} error={errorOf('simple.sku')}>
                                            {(ids) => <input {...inputProps(ids)} spellCheck={false} className={`${controlHeight.md} ${monoInputClass}`} {...register('simple.sku')} />}
                                        </Field>
                                        <div className="flex flex-col gap-2">
                                            <Field label={t('products.field.barcode')} error={errorOf('simple.barcode')}>
                                                {(ids) => <input {...inputProps(ids)} spellCheck={false} className={`${controlHeight.md} ${monoInputClass}`} {...register('simple.barcode')} />}
                                            </Field>
                                            {barcodeButton && barcodeMissing.length > 0 && barcodeButton}
                                        </div>
                                        <Field label={t('products.field.weight')} error={errorOf('simple.weight_grams')}>
                                            {(ids) => <input {...inputProps(ids)} inputMode="numeric" className={`${controlHeight.md} ${inputClass} text-end tabular`} {...register('simple.weight_grams')} />}
                                        </Field>
                                        {stockMode === 'opening' && (
                                            <Field label={t('products.field.openingStock')} hint={t('products.field.openingStockHint')} error={errorOf('simple.opening_stock')}>
                                                {(ids) => <input {...inputProps(ids)} inputMode="numeric" className={`${controlHeight.md} ${inputClass} text-end tabular`} {...register('simple.opening_stock')} />}
                                            </Field>
                                        )}
                                        {stockMode === 'readonly' && (
                                            <div className="flex flex-col gap-1.5">
                                                <span className="t-admin-body-strong text-fg-primary">{t('products.field.stock')}</span>
                                                <p className="flex h-10 items-center gap-1 t-admin-num tabular text-fg-primary">
                                                    {simpleStock ? t('products.stock.summary', { available: simpleStock.available, onHand: simpleStock.on_hand, reserved: simpleStock.reserved }) : '—'}
                                                    <ArrowSquareOutIcon size={12} aria-hidden className="text-fg-tertiary" />
                                                </p>
                                                {simpleStock && simpleStock.incoming > 0 && <p className="t-admin-caption text-fg-secondary">{t('products.stock.incoming', { incoming: simpleStock.incoming })}</p>}
                                                <p className="t-admin-caption text-fg-secondary">{t('products.stock.readOnly')}</p>
                                            </div>
                                        )}
                                    </div>
                                    {/* Margin line (241:37938) — the API's numbers, catalog.view_cost only. */}
                                    {canCost && (
                                        <p className="flex items-center gap-2 rounded-sm bg-subtle px-3.5 py-2.5 t-admin-body text-fg-primary" aria-live="polite">
                                            <ChartLineUpIcon size={16} aria-hidden className="shrink-0 text-fg-secondary" />
                                            {simpleMargin ? t('products.margin.line', { percent: simpleMargin.percent, profit: `${TAKA}${formatMoney(simpleMargin.profit)}` }) : t('products.margin.none')}
                                        </p>
                                    )}
                                </ProductSection>
                            )}

                            {/* Variants — VariantMatrixEditor 201:1201 (241:38029), on every product. Owner decision 2026-11-16: in the main
                                column after Pricing and before Search & social (Figma has it full width below the columns).
                                A simple product shows it empty with "Add option"; on a new product the first option makes it variable. */}
                            {/* The type changes on save (simple ⇄ variable): say what happens to the existing variant and stock. */}
                            {product && product.type !== type && (
                                <p role="status" className="flex items-start gap-3 rounded-sm border border-feedback-warning bg-subtle p-4 t-admin-body text-fg-primary">
                                    <WarningCircleIcon size={20} aria-hidden className="shrink-0 text-feedback-warning" />
                                    <span>{conversionNotice}</span>
                                </p>
                            )}
                            {attributes.isError ? (
                                <QueryError error={attributes.error} onRetry={() => void attributes.refetch()} />
                            ) : (
                                <VariantMatrixEditor
                                    id={anchor('variants')}
                                    attributes={variantAttributes}
                                    value={matrix}
                                    combos={combos}
                                    onChange={changeMatrix}
                                    errors={placed.rows}
                                    matrixErrors={placed.matrix}
                                    canCost={canCost}
                                    canPrice={canPrice}
                                    stockMode={stockMode}
                                    margins={canCost ? matrixMargins : undefined}
                                    disabled={!editable || save.isPending}
                                    simple={type === 'simple' ? 'new' : undefined}
                                    aside={type === 'variable' ? barcodeButton : undefined}
                                />
                            )}

                            {/* Search & social — SeoPanel 198:1123 (241:37939). */}
                            <SeoPanel
                                id={anchor('seo')}
                                form={form}
                                product={product}
                                price={type === 'simple' && simpleValues.price.trim() !== '' ? formatMoney(simpleValues.price.trim()) : null}
                                errorOf={(field) => errorOf(field)}
                            />

                        </div>

                        {/* Rail (241:37941) */}
                        <aside className="flex min-w-0 flex-col gap-6">
                            <ProductSection title={t('products.section.status')} forceOpen={Boolean(errorOf('status') ?? errorOf('published_at'))}>
                                <div role="group" aria-label={t('products.channels')} className="flex flex-col gap-3.5">
                                    {channels.map(({ key, label }) => (
                                        <div key={key} className="flex items-center gap-2">
                                            <span className="min-w-0 flex-1 t-admin-body text-fg-primary">{t(label)}</span>
                                            <Switch
                                                checked={salesChannels[key]}
                                                label={t(label)}
                                                disabled={!editable || save.isPending}
                                                onChange={(next) => setValue(`sales_channels.${key}`, next, { shouldDirty: true })}
                                            />
                                        </div>
                                    ))}
                                </div>
                                <div className="flex items-center gap-2">
                                    <span id={`${formId}-featured`} className="min-w-0 flex-1 t-admin-body text-fg-primary">
                                        {t('products.field.featured')}
                                    </span>
                                    <Switch checked={featured} label={t('products.field.featured')} disabled={!editable || save.isPending} onChange={(next) => setValue('is_featured', next, { shouldDirty: true })} />
                                </div>
                                <Field label={t('products.field.publish')} error={errorOf('status')}>
                                    {(ids) => (
                                        <Select {...inputProps(ids)} {...register('status')}>
                                            {productStatuses.map((value) => (
                                                <option key={value} value={value}>
                                                    {value === 'active' && publishedSince && product?.status === 'active' ? t(savedScheduled ? 'products.status.scheduledFor' : 'products.status.activeSince', { date: publishedSince }) : t(statusOption[value])}
                                                </option>
                                            ))}
                                        </Select>
                                    )}
                                </Field>
                                <Field
                                    label={t('products.field.publishedAt')}
                                    hint={t(publishAt === '' ? 'products.field.publishedAtEmpty' : scheduled ? (statusNow === 'active' ? 'products.field.publishedAtScheduled' : 'products.field.publishedAtDraft') : 'products.field.publishedAtHint')}
                                    error={errorOf('published_at')}
                                >
                                    {(ids) => (
                                        <Input
                                            {...inputProps(ids)}
                                            type="datetime-local"
                                            className="tabular-nums"
                                            {...register('published_at', {
                                                // A product that has a date keeps one: emptied, it goes back to the saved date.
                                                onBlur: () => getValues('published_at') === '' && setValue('published_at', toDhakaInput(product?.published_at), { shouldDirty: true }),
                                            })}
                                        />
                                    )}
                                </Field>
                            </ProductSection>

                            {/* URL — SlugField 198:1086 (241:37940). Owner decision 2026-11-16: in the rail, in its own card,
                                after Status (Figma has it in the main column under Search & social). */}
                            <ProductSection title={t('products.section.url')} forceOpen={Boolean(errorOf('slug'))}>
                            <div className="flex flex-col gap-2">
                                <Field label={t('products.field.slugShort')} hint={slugChanged ? undefined : t(product ? 'products.field.slugHintSaved' : 'products.field.slugHint')} error={errorOf('slug')}>
                                    {(ids) => (
                                        <span className="flex h-10 items-stretch overflow-hidden rounded-sm border border-line-default bg-surface focus-within:border-line-focus not-focus-within:has-aria-invalid:border-line-danger">
                                            <input {...inputProps(ids)} spellCheck={false} autoCapitalize="none" className="min-w-0 flex-1 bg-transparent px-3 t-admin-mono text-fg-primary outline-none focus-visible:shadow-none" {...register('slug', { onBlur: () => setValue('slug', cleanSlug(getValues('slug')), { shouldDirty: true }) })} />
                                            {slugOk && (
                                                <span className="flex items-center pe-3">
                                                    <CheckIcon size={16} aria-label={t('products.slug.ok')} className="text-feedback-success" />
                                                </span>
                                            )}
                                        </span>
                                    )}
                                </Field>
                                {/* The full address, under the field: the rail is too narrow for the prefix inline. */}
                                <p className="t-admin-mono-sm break-all text-fg-tertiary">
                                    {URL_PREFIX}
                                    <span className="text-fg-secondary">{slug.trim() || (product?.slug ?? t('products.slug.auto'))}</span>
                                </p>
                                {slugChanged && product && (
                                    <div className="flex items-start gap-3 rounded-sm border border-feedback-warning bg-subtle p-4">
                                        <ArrowUUpLeftIcon size={20} aria-hidden className="shrink-0 text-feedback-warning" />
                                        <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                                            <p className="t-admin-body-strong text-fg-primary">{t('products.slug.redirectTitle')}</p>
                                            <p className="t-admin-mono-sm break-all whitespace-pre-wrap text-fg-secondary">
                                                {`${URL_PREFIX}${product.slug}  →  ${URL_PREFIX}${slug.trim()}`}
                                            </p>
                                            <p className="t-admin-caption text-fg-secondary">
                                                {publishedSince ? t('products.slug.redirectBodySince', { date: publishedSince }) : t('products.slug.redirectBody')}
                                            </p>
                                            <label className="flex min-h-11 items-center gap-3 t-admin-body text-fg-primary">
                                                <input type="checkbox" className="size-5 accent-brand" {...register('acknowledge_slug_redirect')} />
                                                {t('products.slug.redirectAck')}
                                            </label>
                                        </div>
                                    </div>
                                )}
                            </div>
                            </ProductSection>

                            <ProductSection
                                title={t('products.section.compliance')}
                                description={t('products.section.complianceHint')}
                                forceOpen={Boolean(errorOf('safety_note') ?? errorOf('safety_note_bn') ?? errorOf('warranty_months') ?? errorOf('bsti_certificate_no') ?? errorOf('bsti_expires_on'))}
                            >
                                <Field label={t('products.field.bstiNo')} hint={bstiHint} error={errorOf('bsti_certificate_no')}>
                                    {(ids) => <input {...inputProps(ids)} spellCheck={false} autoCapitalize="characters" className={`${controlHeight.md} ${inputClass}`} {...register('bsti_certificate_no')} />}
                                </Field>
                                <Field label={t('products.field.bstiExpires')} error={errorOf('bsti_expires_on')}>
                                    {(ids) => <input {...inputProps(ids)} type="date" className={`${controlHeight.md} ${inputClass} tabular`} {...register('bsti_expires_on')} />}
                                </Field>
                                <CertificateFile productId={id} compliance={product?.compliance} disabled={!editable || save.isPending} />
                                <Field label={t('products.field.safetyNote')} error={errorOf('safety_note')}>
                                    {(ids) => <input {...inputProps(ids)} className={`${controlHeight.md} ${inputClass}`} {...register('safety_note')} />}
                                </Field>
                                <Field label={t('products.field.safetyNoteBn')} error={errorOf('safety_note_bn')}>
                                    {(ids) => <input {...inputProps(ids)} lang="bn" className={`${controlHeight.md} ${inputClass}`} {...register('safety_note_bn')} />}
                                </Field>
                                <Field label={t('products.field.warranty')} hint={t('products.field.warrantyHint')} error={errorOf('warranty_months')}>
                                    {(ids) => <input {...inputProps(ids)} inputMode="numeric" className={`${controlHeight.md} ${inputClass} tabular`} {...register('warranty_months')} />}
                                </Field>
                            </ProductSection>

                            {stockRows && <StockByBranchCard id={anchor('inventory')} rows={stockRows} />}

                            <RelationsEditor id={anchor('related')} productId={id} value={relations} onChange={setRelations} errors={placed.relations} disabled={!editable || save.isPending} />
                        </aside>
                    </div>

                </fieldset>

                {/* Below 1024 the destructive action leaves the save bar and sits after the form (Figma 230:22079). */}
                {canArchive && (
                    <Button variant="danger" onClick={() => setConfirming(true)} className="w-full lg:hidden">
                        {t('products.archive')}
                    </Button>
                )}

                {/* FormActions 198:1085 (241:38030) — sticky save bar. Destructive action far left (≥ 1024), then the save status. */}
                <FormActions
                    start={
                        <>
                            {canArchive && (
                                <span className="hidden items-center gap-3 lg:flex">
                                    <Button variant="danger" onClick={() => setConfirming(true)}>
                                        {t('products.archive')}
                                    </Button>
                                    <span aria-hidden className="h-6 w-px bg-line-default" />
                                </span>
                            )}
                            <p className="flex min-w-0 items-center gap-2" aria-live="polite">
                                {dirtyCount > 0 && <span aria-hidden className="size-2.5 shrink-0 rounded-full bg-brand" />}
                                <span className="t-admin-body text-fg-primary">
                                    {dirtyCount === 0
                                        ? t('products.noChanges')
                                        : changeCount === 1
                                          ? t('products.unsavedOne')
                                          : dirtyCount === 1
                                            ? t('products.unsavedOneTab', { changes: changeCount })
                                            : t('products.unsaved', { changes: changeCount, count: dirtyCount })}
                                </span>
                                <span className="hidden t-admin-caption text-fg-tertiary md:inline">{t('products.saveShortcut')}</span>
                            </p>
                        </>
                    }
                >
                    {dirtyCount > 0 && editable && (
                        <Button variant="ghost" onClick={discard}>
                            {t('products.discard')}
                        </Button>
                    )}
                    {editable && (
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={save.isPending}
                            className="max-lg:hidden"
                            onClick={() => {
                                addAnother.current = true;
                            }}
                        >
                            {t('products.saveAndAdd')}
                        </Button>
                    )}
                    {editable && (
                        <Button type="submit" disabled={save.isPending}>
                            {save.isPending ? t('common.saving') : id === null ? t('products.create') : t('products.saveChanges')}
                        </Button>
                    )}
                </FormActions>
            </form>

            <ConfirmDialog
                open={leaving}
                title={t('products.leave.title')}
                body={t('products.leave.body')}
                confirmLabel={t('products.leave.discard')}
                cancelLabel={t('products.leave.stay')}
                onClose={() => setLeaving(false)}
                onConfirm={() => navigate('/products')}
            />

            {product && (
                <ConfirmDialog
                    open={confirming}
                    title={t('products.archiveTitle', { name: product.name })}
                    body={t('products.archiveBody')}
                    confirmLabel={t('products.archive')}
                    confirmText={product.name}
                    typePrompt={t('products.archivePrompt', { name: product.name })}
                    pending={archive.isPending}
                    onClose={() => setConfirming(false)}
                    onConfirm={() =>
                        archive.mutate(undefined, {
                            onSuccess: () => {
                                setConfirming(false);
                                notify(t('products.archived'));
                                navigate('/products', { replace: true });
                            },
                        })
                    }
                />
            )}
        </section>
    );
}

