import { useId } from 'react';
import { useI18n } from '@/i18n/I18nProvider';
import type { StoreBranding } from './brandingApi';

export type GalleryThumbnailPosition = StoreBranding['gallery_thumbnail_position'];

const positions = ['left', 'bottom'] as const satisfies readonly GalleryThumbnailPosition[];

type Props = { value: GalleryThumbnailPosition; onChange: (value: GalleryThumbnailPosition) => void; disabled: boolean; error?: string };

/** The product page's gallery thumbnails: one radio card per position, each with a sketch of the page. */
export function GalleryThumbnailPositionField({ value, onChange, disabled, error }: Props) {
    const { t } = useI18n();
    const id = useId();

    return (
        <fieldset aria-describedby={error ? `${id}-error` : undefined} className="flex min-w-0 flex-col gap-2">
            <legend className="sr-only">{t('storeBranding.gallery.thumbnails')}</legend>
            <div className="grid gap-3 @md:grid-cols-2">
                {positions.map((position) => {
                    const checked = value === position;
                    return (
                        <label
                            key={position}
                            className={`flex min-w-0 flex-col gap-3 rounded-sm p-3 transition-colors duration-150 ease-standard has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-line-focus ${
                                checked ? 'border-(length:--tm-border-width-control) border-line-brand bg-brand-subtle' : 'border border-line-default bg-surface hover:bg-subtle'
                            } ${disabled ? 'cursor-default' : 'cursor-pointer'}`}
                        >
                            <input type="radio" name={`${id}-position`} value={position} checked={checked} disabled={disabled} onChange={() => onChange(position)} className="sr-only" />
                            <span aria-hidden className="grid h-24 grid-cols-2 gap-3 overflow-hidden rounded-xs border border-line-default bg-canvas p-2">
                                <span className={`flex min-w-0 gap-1.5 ${position === 'left' ? 'flex-row-reverse' : 'flex-col'}`}>
                                    <span className="min-h-0 min-w-0 flex-1 rounded-xs bg-tile-sky" />
                                    <span className={`flex shrink-0 gap-1 ${position === 'left' ? 'flex-col' : ''}`}>
                                        {[0, 1, 2].map((i) => (
                                            <span key={i} className={`size-4 rounded-xs ${i === 0 ? 'bg-brand' : 'border border-line-strong bg-surface'}`} />
                                        ))}
                                    </span>
                                </span>
                                <span className="flex flex-col gap-1.5">
                                    <span className="h-2.5 rounded-xs bg-subtle" />
                                    <span className="h-2.5 w-2/3 rounded-xs bg-subtle" />
                                    <span className="mt-auto h-4 rounded-xs bg-subtle" />
                                </span>
                            </span>
                            <span className="flex items-start gap-2.5">
                                <span
                                    className={`mt-0.5 grid size-4.5 shrink-0 place-items-center rounded-full ${checked ? 'bg-brand' : 'border-(length:--tm-border-width-control) border-line-strong bg-surface'}`}
                                >
                                    {checked && <span className="size-1.75 rounded-full bg-surface" />}
                                </span>
                                <span className="flex min-w-0 flex-col gap-0.5">
                                    <span className="t-admin-body-strong text-fg-primary">{t(`storeBranding.gallery.${position}`)}</span>
                                    <span className="t-admin-caption text-fg-secondary">{t(`storeBranding.gallery.${position}.hint`)}</span>
                                </span>
                            </span>
                        </label>
                    );
                })}
            </div>
            {error && (
                <p id={`${id}-error`} className="t-admin-caption text-feedback-danger">
                    {error}
                </p>
            )}
        </fieldset>
    );
}
