import { useState, type FormEvent } from 'react';
import { can, useMe } from '@/features/auth/api';
import { useI18n } from '@/i18n/I18nProvider';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { useToast } from '@/components/ui/Toast';
import { ApiError } from '@/lib/api';
import { useLinkCustomer, type ConversationDetail } from './api';

/**
 * Messenger and Instagram carry no phone number, so staff link the chat to a customer here (by
 * phone), or "Create order from chat" does it. A linked Messenger chat receives that customer's
 * order updates as Messenger utility messages. Needs inbox.reply + customers.view.
 */
export function LinkCustomer({ detail }: { detail: ConversationDetail }) {
    const { t } = useI18n();
    const { notify } = useToast();
    const me = useMe().data;
    const link = useLinkCustomer(detail.id);
    const [phone, setPhone] = useState('');
    const [error, setError] = useState<string | null>(null);

    if (detail.channel !== 'messenger' && detail.channel !== 'instagram') return null;
    if (!can(me, 'inbox.reply') || !can(me, 'customers.view')) return null;

    const fail = (e: unknown) => {
        const message = e instanceof ApiError ? (e.fieldError('phone') ?? e.problem.detail ?? t('inbox.link.failed')) : t('inbox.link.failed');
        setError(message);
        notify(message, 'danger');
    };

    if (detail.customer) {
        return (
            <Button
                variant="ghost"
                size="sm"
                className="self-start"
                disabled={link.isPending}
                onClick={() => link.mutate(null, { onSuccess: () => notify(t('inbox.link.unlinked')), onError: fail })}
            >
                {t('inbox.link.unlink')}
            </Button>
        );
    }

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const value = phone.trim();
        if (value === '') return;
        setError(null);
        link.mutate(value, {
            onSuccess: () => {
                setPhone('');
                notify(t('inbox.link.linked'));
            },
            onError: fail,
        });
    };

    return (
        <form onSubmit={submit}>
            <Field label={t('inbox.link.label')} hint={t('inbox.link.hint')} error={error ?? undefined}>
                {({ id, describedBy, invalid }) => (
                    <div className="flex gap-2">
                        <Input
                            id={id}
                            size="sm"
                            inputMode="tel"
                            autoComplete="off"
                            placeholder={t('inbox.link.placeholder')}
                            value={phone}
                            onChange={(e) => setPhone(e.target.value)}
                            aria-invalid={invalid}
                            aria-describedby={describedBy}
                        />
                        <Button type="submit" size="sm" variant="secondary" disabled={link.isPending || phone.trim() === ''}>
                            {t('inbox.link.submit')}
                        </Button>
                    </div>
                )}
            </Field>
        </form>
    );
}
