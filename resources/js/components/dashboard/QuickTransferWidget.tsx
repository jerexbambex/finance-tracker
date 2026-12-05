import { useForm } from '@inertiajs/react';
import { ArrowLeftRight, Plus, Settings2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';

import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { currencySymbol, formatCurrency } from '@/lib/formatCurrency';
import { cn } from '@/lib/utils';

import { type DashboardAccount } from './types';
import { EmptyState, Widget, WidgetAction } from './widget';

const today = () => new Date().toLocaleDateString('en-CA');

/**
 * Move money between the user's own accounts without leaving the dashboard.
 * Only same-currency destinations are offered: the backend rejects
 * cross-currency transfers because it doesn't model FX rates.
 */
export function QuickTransferWidget({
    accounts,
}: {
    accounts: DashboardAccount[];
}) {
    const [fromId, setFromId] = useState(accounts[0]?.id ?? '');
    const from = accounts.find((a) => a.id === fromId);
    const destinations = accounts.filter(
        (a) => a.id !== fromId && a.currency === from?.currency,
    );

    const form = useForm({
        from_account_id: fromId,
        to_account_id: destinations[0]?.id ?? '',
        amount: '',
        transfer_date: today(),
        return_to: 'dashboard',
    });

    const selectFrom = (id: string) => {
        setFromId(id);
        const source = accounts.find((a) => a.id === id);
        const firstDest = accounts.find(
            (a) => a.id !== id && a.currency === source?.currency,
        );
        form.setData((d) => ({
            ...d,
            from_account_id: id,
            to_account_id: firstDest?.id ?? '',
        }));
        form.clearErrors();
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, transfer_date: today() }));
        form.post('/transfers', {
            preserveScroll: true,
            onSuccess: () => form.reset('amount'),
        });
    };

    const amount = parseFloat(form.data.amount) || 0;
    const overdraw = from ? amount > from.balance : false;
    const canSubmit =
        !!form.data.to_account_id && amount > 0 && !form.processing;

    return (
        <Widget
            icon={ArrowLeftRight}
            title="Quick Transfer"
            action={
                <WidgetAction href="/transfers/create" icon={Settings2}>
                    Advanced
                </WidgetAction>
            }
        >
            {accounts.length < 2 ? (
                <EmptyState
                    action={
                        <WidgetAction href="/accounts/create" icon={Plus}>
                            Add account
                        </WidgetAction>
                    }
                >
                    Add a second account to move money between them.
                </EmptyState>
            ) : (
                <form onSubmit={submit} className="flex flex-1 flex-col">
                    <p className="text-[11px] font-medium tracking-[0.06em] text-muted-foreground/80 uppercase">
                        To account ({destinations.length})
                    </p>
                    <div className="mt-2 flex [scrollbar-width:none] gap-1.5 overflow-x-auto pb-1">
                        {destinations.length === 0 ? (
                            <p className="py-1.5 text-xs text-muted-foreground">
                                No other {from?.currency} account to transfer
                                into.
                            </p>
                        ) : (
                            destinations.map((a) => (
                                <button
                                    key={a.id}
                                    type="button"
                                    onClick={() =>
                                        form.setData('to_account_id', a.id)
                                    }
                                    aria-pressed={
                                        form.data.to_account_id === a.id
                                    }
                                    className={cn(
                                        'flex h-8 shrink-0 items-center gap-1.5 rounded-full border px-2.5 text-sm font-medium transition-colors',
                                        form.data.to_account_id === a.id
                                            ? 'border-primary bg-primary/10 text-foreground'
                                            : 'border-border text-muted-foreground hover:bg-muted hover:text-foreground',
                                    )}
                                >
                                    <span className="flex h-5 w-5 items-center justify-center rounded-full bg-muted text-[10px] font-semibold text-foreground">
                                        {a.name.slice(0, 1).toUpperCase()}
                                    </span>
                                    {a.name}
                                </button>
                            ))
                        )}
                    </div>

                    <div className="mt-3 overflow-hidden rounded-xl border border-border">
                        <Select value={fromId} onValueChange={selectFrom}>
                            <SelectTrigger
                                aria-label="From account"
                                className="h-10 w-full rounded-none border-0 border-b border-border px-3 text-sm shadow-none focus:ring-0"
                            >
                                <span className="mr-1 text-muted-foreground">
                                    From
                                </span>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {accounts.map((a) => (
                                    <SelectItem key={a.id} value={a.id}>
                                        {a.name} · {a.currency}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <label className="block px-3 pt-3 text-center">
                            <span className="text-[11px] font-medium tracking-[0.06em] text-muted-foreground uppercase">
                                Enter amount
                            </span>
                            <span className="mt-1 flex items-center justify-center gap-1 text-3xl font-semibold tracking-tight">
                                <span className="text-muted-foreground">
                                    {currencySymbol(from?.currency ?? '')}
                                </span>
                                <input
                                    type="number"
                                    inputMode="decimal"
                                    min="0.01"
                                    step="0.01"
                                    placeholder="0.00"
                                    value={form.data.amount}
                                    onChange={(e) =>
                                        form.setData('amount', e.target.value)
                                    }
                                    className="w-36 [appearance:textfield] bg-transparent text-center tabular-nums outline-none placeholder:text-muted-foreground/50 [&::-webkit-inner-spin-button]:appearance-none"
                                />
                            </span>
                        </label>
                        <p
                            className={cn(
                                'mx-2 mt-3 mb-2 rounded-lg bg-muted py-1.5 text-center text-xs text-muted-foreground',
                                overdraw &&
                                    'bg-orange-50 text-orange-700 dark:bg-orange-500/15 dark:text-orange-400',
                            )}
                        >
                            {overdraw
                                ? 'More than the balance of '
                                : 'Available: '}
                            <span className="font-semibold text-foreground">
                                {from
                                    ? formatCurrency(
                                          from.balance,
                                          from.currency,
                                      )
                                    : '—'}
                            </span>
                        </p>
                    </div>

                    {Object.values(form.errors)[0] && (
                        <p className="mt-2 text-xs text-rose-600 dark:text-rose-400">
                            {Object.values(form.errors)[0]}
                        </p>
                    )}

                    <div className="mt-auto pt-4">
                        <button
                            type="submit"
                            disabled={!canSubmit}
                            className="flex h-9 w-full items-center justify-center gap-1.5 rounded-lg bg-primary text-sm font-medium text-primary-foreground transition-opacity hover:opacity-90 disabled:bg-muted disabled:text-muted-foreground"
                        >
                            <ArrowLeftRight className="h-4 w-4" />
                            {form.processing ? 'Transferring…' : 'Transfer'}
                        </button>
                    </div>
                </form>
            )}
        </Widget>
    );
}
