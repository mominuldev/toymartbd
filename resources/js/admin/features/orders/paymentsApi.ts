import { useMutation, useQueryClient } from '@tanstack/react-query';
import type { Schema } from '@toymart/api-types';
import type { RecordCodReceiptRequestInput } from '@toymart/api-types/zod';
import { api } from '@/lib/api';
import { orderKeys } from './api';
import { financeKeys } from '@/features/finance/api';

export type CodReceipt = Schema<'ManualCodReceipt'>;

/**
 * Order detail › Payments › Record payment: `POST /finance/orders/{order}/cod-receipts` —
 * booked as cash received, not revenue (rule 10). `idempotencyKey` is minted once per
 * opening of the dialog, so a retry replays the first answer instead of recording twice.
 */
export function useRecordPayment(orderId: number) {
    const client = useQueryClient();
    return useMutation({
        mutationFn: ({ input, idempotencyKey }: { input: RecordCodReceiptRequestInput; idempotencyKey: string }) =>
            api<CodReceipt>(`/finance/orders/${orderId}/cod-receipts`, { method: 'POST', body: JSON.stringify(input), headers: { 'Idempotency-Key': idempotencyKey } }),
        onSuccess: () => {
            void client.invalidateQueries({ queryKey: orderKeys.all });
            void client.invalidateQueries({ queryKey: financeKeys.all });
        },
    });
}
