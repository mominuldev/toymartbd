import { useI18n } from '@/i18n/I18nProvider';
import { ApiError } from '@/lib/api';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { useToast } from '@/components/ui/Toast';
import { useDeleteBrand, type Brand } from './api';

/** Typed confirmation for deleting a brand for good, shared by the list and the brand page. */
export function DeleteBrandDialog({ brand, onClose, onDeleted }: { brand: Brand; onClose: () => void; onDeleted?: () => void }) {
    const { t } = useI18n();
    const { notify } = useToast();
    const remove = useDeleteBrand();

    return (
        <ConfirmDialog
            open
            title={t('brands.deleteTitle', { name: brand.name })}
            body={t('brands.deleteBody')}
            confirmLabel={t('brands.delete')}
            confirmText={brand.name}
            typePrompt={t('brands.archivePrompt', { name: brand.name })}
            pending={remove.isPending}
            onClose={onClose}
            onConfirm={() =>
                remove.mutate(brand.id, {
                    onSuccess: () => {
                        notify(t('brands.deleted'));
                        onClose();
                        onDeleted?.();
                    },
                    // A refusal is final until its products change: close, and say why.
                    onError: (error) => {
                        notify(error instanceof ApiError ? (error.problem.detail ?? error.problem.title) : t('error.title'), 'danger');
                        onClose();
                    },
                })
            }
        />
    );
}
