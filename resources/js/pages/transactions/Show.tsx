import { Head, Link, router } from '@inertiajs/react';
import {
  ArrowDownLeft,
  ArrowLeft,
  ArrowLeftRight,
  ArrowUpRight,
  Check,
  Copy,
  Download,
  FileText,
  Pencil,
  Printer,
  Receipt,
  Trash2,
  Undo2,
} from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { useConfirm } from '@/hooks/use-confirm';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/formatCurrency';

interface Split {
  id: string;
  category: { id?: string; name: string; color?: string | null };
  amount: number;
  description?: string | null;
}

interface TagItem {
  id: string;
  name: string;
  color?: string | null;
}

interface Media {
  id: string;
  file_name: string;
  mime_type: string;
  size: number;
  original_url: string;
}

interface Transaction {
  id: string;
  type: 'income' | 'expense' | 'refund' | 'transfer' | 'opening' | 'adjustment' | 'neutral' | string;
  transfer_direction?: 'in' | 'out' | null;
  neutral_kind?: 'loan' | 'held' | 'own_transfer' | 'unconfirmed' | null;
  amount: number;
  description: string;
  transaction_date: string;
  created_at?: string;
  notes?: string | null;
  currency?: string;
  account: { id?: string; name: string; type: string; currency: string };
  category?: { id?: string; name: string; color?: string | null } | null;
  splits?: Split[];
  tags?: TagItem[];
  media?: Media[];
  refunds?: { id: string; description: string; amount: number; transaction_date: string }[];
}

/** A refund's purchase, as the server summarises it. */
interface Purchase {
  id: string;
  description: string;
  amount: number;
  currency: string;
  date: string;
  left: number;
}

interface Props {
  transaction: Transaction;
  refundOf: Purchase | null;
  /** On a purchase, how much has been refunded; null on anything else. */
  refunded: number | null;
}

const SPLIT_COLORS = ['#10b981', '#6366f1', '#f59e0b', '#ec4899', '#06b6d4'];

/** Why money is neither income nor spending. */
const NEUTRAL_LABEL: Record<string, string> = {
  loan: 'Loan or repayment',
  held: 'Held for someone',
  own_transfer: 'Own transfer',
  unconfirmed: 'Not confirmed as income',
};

function formatFileSize(bytes: number) {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function longDate(value: string) {
  return new Date(value.slice(0, 10) + 'T00:00:00').toLocaleDateString(undefined, {
    weekday: 'long',
    year: 'numeric',
    month: 'long',
    day: 'numeric',
  });
}

export default function Show({ transaction, refundOf, refunded }: Props) {
  const { confirm, dialog } = useConfirm();
  const [copied, setCopied] = useState(false);
  const [preview, setPreview] = useState<Media | null>(null);

  const currency = transaction.currency || transaction.account.currency || 'USD';
  const isTransfer = transaction.type === 'transfer';
  // Same rule as the account balance (Transaction::signedBalanceDelta).
  const isBalance = ['opening', 'adjustment', 'neutral'].includes(transaction.type);
  const outgoing =
    transaction.type === 'expense' ||
    (isTransfer && transaction.transfer_direction !== 'in') ||
    (isBalance && transaction.transfer_direction === 'out');
  const typeLabel = isTransfer
    ? transaction.transfer_direction === 'in'
      ? 'Transfer in'
      : 'Transfer out'
    : transaction.type === 'opening'
      ? 'Opening balance'
      : transaction.type === 'adjustment'
        ? 'Balance adjustment'
        : transaction.type === 'neutral'
        ? NEUTRAL_LABEL[transaction.neutral_kind ?? ''] ?? 'Not income or spending'
        : transaction.type === 'income'
        ? 'Income'
        : transaction.type === 'refund'
          ? 'Refund'
          : 'Expense';
  const TypeIcon = isTransfer ? ArrowLeftRight : outgoing ? ArrowUpRight : ArrowDownLeft;
  const splits = transaction.splits ?? [];
  const canDuplicate = ['income', 'expense', 'refund'].includes(transaction.type);
  const refunds = transaction.refunds ?? [];
  const leftToRefund = transaction.type === 'expense' ? Math.max(0, Math.round((transaction.amount - (refunded ?? 0)) * 100) / 100) : 0;

  const copyReference = async () => {
    await navigator.clipboard.writeText(transaction.id);
    setCopied(true);
    setTimeout(() => setCopied(false), 2000);
  };

  const handleDelete = async () => {
    const ok = await confirm({
      title: 'Delete this transaction?',
      description: 'It will be permanently removed and the account balance adjusted. This cannot be undone.',
    });
    if (ok) router.delete(`/transactions/${transaction.id}`, { onSuccess: () => router.visit('/transactions') });
  };

  const rows: Array<{ label: string; value: React.ReactNode }> = [
    { label: 'Date', value: longDate(transaction.transaction_date) },
    {
      label: 'Account',
      value: transaction.account.id ? (
        <Link href={`/accounts/${transaction.account.id}`} className="hover:text-primary hover:underline">
          {transaction.account.name}
        </Link>
      ) : (
        transaction.account.name
      ),
    },
    {
      label: 'Category',
      value: splits.length ? (
        `Split across ${splits.length}`
      ) : transaction.category ? (
        <span className="inline-flex items-center gap-1.5">
          <span className="h-2 w-2 rounded-full" style={{ backgroundColor: transaction.category.color || 'var(--color-muted-foreground)' }} />
          {transaction.category.name}
        </span>
      ) : (
        'Uncategorized'
      ),
    },
    { label: 'Type', value: typeLabel },
    { label: 'Currency', value: currency },
    ...(transaction.created_at
      ? [{ label: 'Recorded', value: new Date(transaction.created_at).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) }]
      : []),
    {
      label: 'Reference',
      value: (
        <button type="button" onClick={copyReference} className="inline-flex items-center gap-1.5 hover:text-primary" title="Copy the full ID">
          {transaction.id.slice(0, 8).toUpperCase()}
          {copied ? <Check className="h-3.5 w-3.5 text-emerald-500" /> : <Copy className="h-3.5 w-3.5 text-muted-foreground" />}
        </button>
      ),
    },
  ];

  return (
    <AppLayout
      breadcrumbs={[
        { title: 'Transactions', href: '/transactions' },
        { title: transaction.description, href: `/transactions/${transaction.id}` },
      ]}
    >
      <Head title={transaction.description} />

      <div className="mx-auto w-full max-w-[1100px] flex-1 p-4 sm:p-6 lg:px-8">
        <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
          <Link
            href="/transactions"
            className="inline-flex items-center gap-1.5 py-1 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground"
          >
            <ArrowLeft className="h-4 w-4" />
            Back to Transactions
          </Link>
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="outline" size="sm" className="h-8 gap-1.5 rounded-lg" onClick={() => window.print()}>
              <Printer className="h-4 w-4" />
              Print
            </Button>
            {leftToRefund > 0 && (
              <Button asChild variant="outline" size="sm" className="h-8 gap-1.5 rounded-lg">
                <Link href={`/transactions/create?refund_of=${transaction.id}`}>
                  <Undo2 className="h-4 w-4" />
                  Record refund
                </Link>
              </Button>
            )}
            {canDuplicate && (
              <Button asChild variant="outline" size="sm" className="h-8 gap-1.5 rounded-lg">
                <Link href={`/transactions/create?duplicate_id=${transaction.id}`}>
                  <Copy className="h-4 w-4" />
                  Duplicate
                </Link>
              </Button>
            )}
            {/* Transfers and adjustments can't be edited: the income/expense form would turn them into income or spending. */}
            {transaction.type !== 'adjustment' && !isTransfer && (
              <Button asChild size="sm" className="h-8 gap-1.5 rounded-lg">
                <Link href={`/transactions/${transaction.id}/edit`}>
                  <Pencil className="h-4 w-4" />
                  Edit
                </Link>
              </Button>
            )}
            <Button variant="ghost" size="icon" className="h-8 w-8 text-destructive hover:bg-destructive/10 hover:text-destructive" onClick={handleDelete} aria-label="Delete transaction">
              <Trash2 className="h-4 w-4" />
            </Button>
          </div>
        </div>

        <div className="mt-4 grid gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
          {/* ── Main ─────────────────────────────────────────────────── */}
          <div className="min-w-0 space-y-6">
            <section className="rounded-2xl border border-border bg-card p-5 sm:p-6">
              <div className="flex items-start gap-4">
                <span
                  className={`flex h-12 w-12 shrink-0 items-center justify-center rounded-full ${
                    outgoing ? 'border border-border bg-card text-muted-foreground' : 'bg-emerald-500/10 text-emerald-600'
                  }`}
                >
                  <TypeIcon className="h-5 w-5" />
                </span>
                <div className="min-w-0 flex-1">
                  <h1 className="text-lg font-medium tracking-tight text-foreground">{transaction.description}</h1>
                  <p className="text-sm text-muted-foreground">
                    {typeLabel} · {transaction.account.name}
                  </p>
                </div>
              </div>
              <div className={`mt-6 text-[34px] leading-10 font-medium tracking-tight tabular-nums ${outgoing ? 'text-foreground' : 'text-emerald-600 dark:text-emerald-400'}`}>
                {outgoing ? '-' : '+'}
                {formatCurrency(Math.abs(transaction.amount), currency)}
              </div>
              <p className="mt-1 text-sm text-muted-foreground">{longDate(transaction.transaction_date)}</p>

              {(transaction.tags?.length ?? 0) > 0 && (
                <div className="mt-5 flex flex-wrap gap-1.5">
                  {transaction.tags!.map((tag) => (
                    <span key={tag.id} className="inline-flex items-center gap-1.5 rounded-md border border-border px-2 py-0.5 text-xs text-foreground">
                      <span className="h-1.5 w-1.5 rounded-full" style={{ backgroundColor: tag.color || 'var(--color-primary)' }} />
                      {tag.name}
                    </span>
                  ))}
                </div>
              )}
            </section>

            {refundOf && (
              <section className="rounded-2xl border border-border bg-card p-5">
                <h2 className="text-base font-medium text-foreground">Refund of</h2>
                <Link
                  href={`/transactions/${refundOf.id}`}
                  className="mt-3 flex items-center gap-3 rounded-xl border border-border p-3 text-sm hover:bg-muted/40"
                >
                  <span className="min-w-0 flex-1">
                    <span className="block truncate font-medium text-foreground">{refundOf.description}</span>
                    <span className="block text-xs text-muted-foreground">{longDate(refundOf.date)}</span>
                  </span>
                  <span className="font-medium text-foreground tabular-nums">{formatCurrency(refundOf.amount, refundOf.currency)}</span>
                </Link>
              </section>
            )}

            {transaction.type === 'expense' && refunds.length > 0 && (
              <section className="overflow-hidden rounded-2xl border border-border bg-card">
                <div className="px-5 pt-4 pb-3">
                  <div className="flex items-baseline justify-between gap-3">
                    <h2 className="text-base font-medium text-foreground">Refunds</h2>
                    <p className="text-sm text-muted-foreground tabular-nums">
                      {leftToRefund === 0
                        ? 'Refunded in full'
                        : `${formatCurrency(refunded ?? 0, currency)} of ${formatCurrency(transaction.amount, currency)} refunded`}
                    </p>
                  </div>
                  <div
                    className="mt-3 h-2 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    aria-label="Share refunded"
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={Math.round(((refunded ?? 0) / transaction.amount) * 100)}
                  >
                    <span className="block h-full rounded-full bg-emerald-500" style={{ width: `${Math.min(100, ((refunded ?? 0) / transaction.amount) * 100)}%` }} />
                  </div>
                </div>
                <ul className="divide-y divide-border border-t border-border">
                  {refunds.map((refund) => (
                    <li key={refund.id}>
                      <Link href={`/transactions/${refund.id}`} className="flex items-center gap-3 px-5 py-3 text-sm hover:bg-muted/40">
                        <span className="min-w-0 flex-1">
                          <span className="block truncate font-medium text-foreground">{refund.description}</span>
                          <span className="block text-xs text-muted-foreground">{longDate(refund.transaction_date)}</span>
                        </span>
                        <span className="font-medium text-emerald-600 tabular-nums dark:text-emerald-400">+{formatCurrency(refund.amount, currency)}</span>
                      </Link>
                    </li>
                  ))}
                </ul>
              </section>
            )}

            {splits.length > 0 && (
              <section className="overflow-hidden rounded-2xl border border-border bg-card">
                <div className="px-5 pt-4 pb-3">
                  <h2 className="text-base font-medium text-foreground">Split</h2>
                  {/* Proportion bar */}
                  <div className="mt-3 flex h-2 gap-0.5 overflow-hidden rounded-full">
                    {splits.map((split, i) => (
                      <span
                        key={split.id}
                        style={{
                          width: `${(split.amount / transaction.amount) * 100}%`,
                          backgroundColor: split.category.color || SPLIT_COLORS[i % SPLIT_COLORS.length],
                        }}
                        title={`${split.category.name}: ${formatCurrency(split.amount, currency)}`}
                      />
                    ))}
                  </div>
                </div>
                <ul className="divide-y divide-border border-t border-border">
                  {splits.map((split, i) => (
                    <li key={split.id} className="flex items-center gap-3 px-5 py-3 text-sm">
                      <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ backgroundColor: split.category.color || SPLIT_COLORS[i % SPLIT_COLORS.length] }} />
                      <span className="min-w-0 flex-1">
                        <span className="block truncate font-medium text-foreground">{split.category.name}</span>
                        {split.description && <span className="block truncate text-xs text-muted-foreground">{split.description}</span>}
                      </span>
                      <span className="text-xs text-muted-foreground tabular-nums">{Math.round((split.amount / transaction.amount) * 100)}%</span>
                      <span className="w-28 text-right font-medium text-foreground tabular-nums">{formatCurrency(split.amount, currency)}</span>
                    </li>
                  ))}
                </ul>
              </section>
            )}

            {transaction.notes && (
              <section className="rounded-2xl border border-border bg-card p-5">
                <h2 className="text-base font-medium text-foreground">Notes</h2>
                <p className="mt-2 text-sm whitespace-pre-wrap text-muted-foreground">{transaction.notes}</p>
              </section>
            )}

            {(transaction.media?.length ?? 0) > 0 && (
              <section className="rounded-2xl border border-border bg-card p-5">
                <h2 className="text-base font-medium text-foreground">Attachments</h2>
                <ul className="mt-3 grid gap-3 sm:grid-cols-2">
                  {transaction.media!.map((file) => {
                    const isImage = file.mime_type.startsWith('image/');
                    return (
                      <li key={file.id} className="flex items-center gap-3 rounded-xl border border-border p-2.5">
                        <button
                          type="button"
                          className="flex min-w-0 flex-1 items-center gap-3 text-left"
                          onClick={() => (isImage ? setPreview(file) : window.open(file.original_url, '_blank', 'noopener'))}
                        >
                          {isImage ? (
                            <img src={file.original_url} alt="" className="h-11 w-11 shrink-0 rounded-lg border border-border object-cover" />
                          ) : (
                            <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                              <FileText className="h-5 w-5" />
                            </span>
                          )}
                          <span className="min-w-0">
                            <span className="block truncate text-sm font-medium text-foreground">{file.file_name}</span>
                            <span className="block text-xs text-muted-foreground">{formatFileSize(file.size)}</span>
                          </span>
                        </button>
                        <a
                          href={file.original_url}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="rounded-lg p-2 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                          aria-label={`Open ${file.file_name}`}
                        >
                          <Download className="h-4 w-4" />
                        </a>
                      </li>
                    );
                  })}
                </ul>
              </section>
            )}
          </div>

          {/* ── Details ──────────────────────────────────────────────── */}
          <aside className="self-start overflow-hidden rounded-2xl border border-border bg-card lg:sticky lg:top-20">
            <div className="flex items-center gap-2 px-4 pt-4 pb-3 text-base font-medium text-foreground">
              <Receipt className="h-[18px] w-[18px] text-muted-foreground" />
              Details
            </div>
            <div className="bg-muted px-4 py-1.5 text-[11px] font-medium tracking-[0.06em] text-muted-foreground uppercase">Transaction</div>
            <dl className="divide-y divide-border text-sm">
              {rows.map((row) => (
                <div key={row.label} className="flex items-start justify-between gap-4 px-4 py-2.5">
                  <dt className="shrink-0 text-muted-foreground">{row.label}</dt>
                  <dd className="min-w-0 text-right font-medium text-foreground">{row.value}</dd>
                </div>
              ))}
            </dl>
          </aside>
        </div>
      </div>

      <Dialog open={!!preview} onOpenChange={(open) => !open && setPreview(null)}>
        <DialogContent className="max-w-3xl p-2">
          <DialogTitle className="sr-only">{preview?.file_name}</DialogTitle>
          {preview && <img src={preview.original_url} alt={preview.file_name} className="max-h-[80vh] w-full rounded-xl object-contain" />}
        </DialogContent>
      </Dialog>
      {dialog}
    </AppLayout>
  );
}
