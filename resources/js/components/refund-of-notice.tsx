import { Link } from '@inertiajs/react';
import { Undo2, X } from 'lucide-react';

import InputError from '@/components/input-error';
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
