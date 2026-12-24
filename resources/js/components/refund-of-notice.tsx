import { Link, type InertiaFormProps } from '@inertiajs/react';
import { Undo2, X } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { categoryTypeFor, type EntryType } from '@/components/transaction-type-picker';
import { formatCurrency } from '@/lib/formatCurrency';

/** The purchase a refund gives money back on, as the server summarises it. */
export interface RefundPurchase {
  id: string;
  description: string;
  amount: number;
  currency: string;
  date: string;
  account_id: string;
  category_id: string | null;
  /** How much is left to refund, leaving out the refund being edited. */
  left: number;
}

/** Shown on a refund form linked to a purchase: what it refunds, and a way to unlink it. */
export function RefundOfNotice({ purchase, onUnlink, error }: { purchase: RefundPurchase; onUnlink: () => void; error?: string }) {
  return (
    <div className="rounded-xl border border-sky-500/20 bg-sky-500/5 p-3">
      <div className="flex items-start gap-3">
        <Undo2 className="mt-0.5 h-4 w-4 shrink-0 text-sky-600 dark:text-sky-400" />
        <div className="min-w-0 flex-1 text-xs">
          <p className="text-muted-foreground">Refund of</p>
          <Link href={`/transactions/${purchase.id}`} className="block truncate font-medium text-foreground hover:underline">
            {purchase.description}
          </Link>
          <p className="text-muted-foreground tabular-nums">
            {formatCurrency(purchase.amount, purchase.currency)} on {purchase.date} ·{' '}
            {purchase.left > 0 ? `${formatCurrency(purchase.left, purchase.currency)} left to refund` : 'nothing left to refund'}
          </p>
        </div>
        <button
          type="button"
          onClick={onUnlink}
          className="rounded-md p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
          aria-label="Unlink from this purchase"
          title="Unlink from this purchase"
        >
          <X className="h-3.5 w-3.5" />
        </button>
      </div>
      <InputError message={error} className="mt-2" />
    </div>
  );
}

interface RefundFormFields {
  type: string;
  category_id: string;
  refund_of_id: string;
  is_split: boolean;
  splits: unknown[];
}

/**
 * The refund-to-purchase link on the transaction forms: switching type
 * (keeping the link for when it's a refund again), unlinking, the accounts a
 * linked refund can go to, and the notice to show above the fields.
 */
export function useRefundLink<T extends RefundFormFields, A extends { currency: string }>(
  purchase: RefundPurchase | null,
  accounts: A[],
  data: T,
  setData: InertiaFormProps<T>['setData'],
  error?: string,
) {
  const [refundOf, setRefundOf] = useState<RefundPurchase | null>(purchase);

  // Switching between income and spending invalidates the category (the lists
  // differ); expense and refund share spending categories. A refund isn't split.
  const setType = (type: EntryType) => {
    if (type === data.type) return;
    setData((prev) => ({
      ...prev,
      type,
      category_id: categoryTypeFor(type) === categoryTypeFor(prev.type) ? prev.category_id : '',
      // The link only means something on a refund; switching back restores it.
      refund_of_id: type === 'refund' ? (refundOf?.id ?? '') : '',
      ...(type === 'refund' || type === 'neutral' ? { is_split: false, splits: [] } : {}),
    }));
  };

  // A linked refund goes to an account in the purchase's currency.
  const linked = refundOf !== null && data.type === 'refund';
  const accountOptions = linked ? accounts.filter((a) => a.currency === refundOf.currency) : accounts;

  const notice = linked ? (
    <RefundOfNotice
      purchase={refundOf}
      onUnlink={() => {
        setRefundOf(null);
        setData((prev) => ({ ...prev, refund_of_id: '' }));
      }}
      error={error ?? (accountOptions.length === 0 ? `You have no active ${refundOf.currency} account to put this refund in.` : undefined)}
    />
  ) : null;

  return { setType, accountOptions, notice };
}
