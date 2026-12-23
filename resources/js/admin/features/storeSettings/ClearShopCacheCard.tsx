import { ArrowsClockwiseIcon, InfoIcon } from '@phosphor-icons/react';
import { Button } from '@/components/ui/Button';
import { useI18n } from '@/i18n/I18nProvider';
import { BrandingCard, CardNote } from './brandingParts';
import { useClearCache } from './useClearCache';

/** The topbar's Clear cache with an explanation. Not part of the form: it acts at once and saves nothing. */
export function ClearShopCacheCard({ className }: { className?: string }) {
    const { t } = useI18n();
    const { clear, pending } = useClearCache();

    return (
        <BrandingCard icon={ArrowsClockwiseIcon} tone="info" title={t('clearCache.title')} description={t('clearCache.description')} className={className}>
            <Button type="button" variant="outline" onClick={clear} disabled={pending} aria-busy={pending} className="self-start max-lg:h-11">
                <ArrowsClockwiseIcon aria-hidden className="size-4" />
                {t(pending ? 'clearCache.clearing' : 'clearCache.button')}
            </Button>
            <CardNote icon={InfoIcon}>{t('clearCache.note')}</CardNote>
        </BrandingCard>
    );
}
