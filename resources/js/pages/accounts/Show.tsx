import { Head, Link } from '@inertiajs/react';
import {
  ArrowDownLeft,
  ArrowLeft,
  ArrowLeftRight,
  ArrowUpRight,
  Building2,
  ChevronRight,
  CreditCard,
  History,
  Landmark,
  Pencil,
  Plus,
  Wallet,
  type LucideIcon,
} from 'lucide-react';

import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/formatCurrency';

interface Transaction {
  id: string;
  type: string;
  transfer_direction?: string | null;
  amount: number;
  description: string;
  transaction_date: string;
  category: { name: string; color?: string | null } | null;
}

interface Account {
  id: string;
  name: string;
  type: string;
  balance: number;
  currency: string;
  is_active?: boolean;
  description: string | null;
  transactions_count?: number;
  created_at?: string;
  transactions: Transaction[];
}

interface Props {
  account: Account;
  monthStats?: { in: number; out: number; label: string };
}

const TYPE_LABELS: Record<string, string> = {
  checking: 'Checking account',
  savings: 'Savings account',
  credit_card: 'Credit card',
  investment: 'Investment account',
  cash: 'Cash',
};

const TYPE_ICONS: Record<string, LucideIcon> = {
  credit_card: CreditCard,
  credit: CreditCard,
  checking: Landmark,
  savings: Landmark,
  bank: Landmark,
  investment: Building2,
};

/** Matches Transaction::signedBalanceDelta: what the row did to this balance. */
function isOutgoing(t: Transaction) {
  return (
    t.type === 'expense' ||
    (t.type === 'transfer' && t.transfer_direction !== 'in') ||
    ((t.type === 'opening' || t.type === 'adjustment' || t.type === 'neutral') && t.transfer_direction === 'out')
  );
}

/** What the row is, under its description: its category, or what kind of row it is. */
function rowLabel(t: Transaction) {
  if (t.type === 'transfer') return 'Transfer';
  if (t.type === 'opening') return 'Opening balance';
  if (t.type === 'adjustment') return 'Balance adjustment';
  if (t.type === 'neutral') return 'Not income or spending';
  return t.category?.name || 'Uncategorized';
}

function formatDate(value: string) {
  return new Date(value.slice(0, 10) + 'T00:00:00').toLocaleDateString(undefined, {
    month: 'long',
    day: 'numeric',
    year: 'numeric',
  });
}

export default function Show({ account, monthStats }: Props) {
  const Icon = TYPE_ICONS[account.type] ?? Wallet;
  const isCard = account.type === 'credit_card' || account.type === 'credit';
  const active = account.is_active ?? true;
  const total = account.transactions_count ?? account.transactions.length;
  const net = monthStats ? monthStats.in - monthStats.out : 0;
  const outShare = monthStats && monthStats.in + monthStats.out > 0 ? monthStats.out / (monthStats.in + monthStats.out) : 0;

  return (
    <AppLayout breadcrumbs={[{ title: 'Accounts', href: '/accounts' }, { title: account.name, href: `/accounts/${account.id}` }]}>
      <Head title={account.name} />

      <div className="mx-auto w-full max-w-[1360px] flex-1 p-4 sm:p-6 lg:px-8">
        <Link
          href="/accounts"
          className="inline-flex items-center gap-1.5 py-1 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground"
        >
          <ArrowLeft className="h-4 w-4" />
          Back to Accounts
        </Link>

        <div className="mt-4 grid gap-6 lg:grid-cols-[360px_minmax(0,1fr)]">
          {/* ── Details panel ─────────────────────────────────────────── */}
          <aside className="self-start rounded-2xl border border-border bg-card p-4 shadow-[0_1px_2px_0_rgba(10,13,20,0.03)] lg:sticky lg:top-20">
            <div className="flex items-center gap-2 text-sm font-medium text-foreground">
              <Icon className="h-[18px] w-[18px] text-muted-foreground" />
              {TYPE_LABELS[account.type] ?? account.type.replace('_', ' ')}
            </div>

            <div
              className={`relative mt-3 overflow-hidden rounded-xl border p-4 ${
                isCard ? 'border-transparent bg-[#0e121b] text-white' : 'border-border bg-card text-foreground'
              }`}
            >
              <span
                aria-hidden
                className={`absolute -top-6 right-6 h-24 w-14 skew-x-[-24deg] rounded-xl border ${isCard ? 'border-white/10' : 'border-border'}`}
              />
              <span
                aria-hidden
                className={`absolute top-12 -right-4 h-24 w-14 skew-x-[-24deg] rounded-xl border ${isCard ? 'border-white/10' : 'border-border'}`}
              />
              <div className="relative flex items-center gap-2">
                <span
                  className={`flex h-7 w-7 items-center justify-center rounded-full ${
                    isCard ? 'bg-white/10 text-white' : 'bg-primary text-primary-foreground'
                  }`}
                >
                  <Icon className="h-3.5 w-3.5" />
                </span>
                <span
                  className={`inline-flex items-center gap-1 rounded-md border px-1.5 py-0.5 text-[11px] font-medium ${
                    isCard ? 'border-white/15 text-white/80' : 'border-border text-muted-foreground'
                  }`}
                >
                  <span className={`h-1.5 w-1.5 rounded-full ${active ? 'bg-emerald-500' : 'bg-muted-foreground/60'}`} />
                  {active ? 'Active' : 'Inactive'}
                </span>
              </div>
              <div className="relative mt-8">
                <h1 className={`truncate text-sm ${isCard ? 'text-white/60' : 'text-muted-foreground'}`}>{account.name}</h1>
                <div
                  className={`mt-0.5 truncate text-[28px] leading-9 font-medium tracking-tight tabular-nums ${
                    account.balance < 0 ? (isCard ? 'text-rose-300' : 'text-rose-600') : ''
                  }`}
                >
                  {formatCurrency(account.balance, account.currency)}
                </div>
              </div>
            </div>

            <dl className="mt-4 space-y-2.5 text-sm">
              <div className="flex justify-between gap-3">
                <dt className="text-muted-foreground">Currency</dt>
                <dd className="font-medium text-foreground">{account.currency}</dd>
              </div>
              <div className="flex justify-between gap-3">
                <dt className="text-muted-foreground">Transactions</dt>
                <dd className="font-medium text-foreground tabular-nums">{total}</dd>
              </div>
              {account.created_at && (
                <div className="flex justify-between gap-3">
                  <dt className="text-muted-foreground">Added</dt>
                  <dd className="font-medium text-foreground">{formatDate(account.created_at)}</dd>
                </div>
              )}
              {account.description && (
                <div className="flex justify-between gap-3">
                  <dt className="shrink-0 text-muted-foreground">Note</dt>
                  <dd className="text-right font-medium text-foreground">{account.description}</dd>
                </div>
              )}
            </dl>

            <div className="mt-4 grid grid-cols-3 gap-2">
              <Button asChild variant="outline" size="sm" className="h-8 rounded-lg text-xs">
                <Link href={`/accounts/${account.id}/edit`}>
                  <Pencil className="h-3.5 w-3.5" />
                  Edit
                </Link>
              </Button>
              <Button asChild variant="outline" size="sm" className="h-8 rounded-lg text-xs">
                <Link href={`/transfers/create?from_account_id=${account.id}`}>
                  <ArrowLeftRight className="h-3.5 w-3.5" />
                  Transfer
                </Link>
              </Button>
              <Button asChild variant="outline" size="sm" className="h-8 rounded-lg text-xs">
                <Link href={`/transactions/create?account_id=${account.id}`}>
                  <Plus className="h-3.5 w-3.5" />
                  Add
                </Link>
              </Button>
            </div>
          </aside>

          {/* ── This month + activity ─────────────────────────────────── */}
          <div className="min-w-0 space-y-6">
            {monthStats && (
              <section className="rounded-2xl border border-border bg-card p-4 shadow-[0_1px_2px_0_rgba(10,13,20,0.03)] sm:p-5">
                <div className="flex items-center justify-between gap-3">
                  <h2 className="text-base font-medium text-foreground">{monthStats.label}</h2>
                  <span
                    className={`rounded-md px-1.5 py-0.5 text-xs font-medium tabular-nums ${
                      net >= 0 ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' : 'bg-rose-500/10 text-rose-700 dark:text-rose-400'
                    }`}
                  >
                    {net >= 0 ? '+' : '-'}
                    {formatCurrency(Math.abs(net), account.currency)} net
                  </span>
                </div>

                <div className="mt-4 grid grid-cols-2 gap-4">
                  <div>
                    <div className="flex items-center gap-1.5 text-xs text-muted-foreground">
                      <ArrowDownLeft className="h-3.5 w-3.5 text-emerald-600" />
                      Money in
                    </div>
                    <div className="mt-1 text-2xl font-medium tracking-tight text-foreground tabular-nums">
                      {formatCurrency(monthStats.in, account.currency)}
                    </div>
                  </div>
                  <div>
                    <div className="flex items-center gap-1.5 text-xs text-muted-foreground">
                      <ArrowUpRight className="h-3.5 w-3.5 text-rose-600" />
                      Money out
                    </div>
                    <div className="mt-1 text-2xl font-medium tracking-tight text-foreground tabular-nums">
                      {formatCurrency(monthStats.out, account.currency)}
                    </div>
                  </div>
                </div>

                {/* In vs out split */}
                <div className="mt-4 flex h-2 gap-1 overflow-hidden rounded-full" aria-hidden>
                  {monthStats.in + monthStats.out > 0 ? (
                    <>
                      <span className="rounded-full bg-emerald-500" style={{ width: `${(1 - outShare) * 100}%` }} />
                      <span className="rounded-full bg-rose-500" style={{ width: `${outShare * 100}%` }} />
                    </>
                  ) : (
                    <span className="w-full rounded-full bg-muted" />
                  )}
                </div>
              </section>
            )}

            <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-[0_1px_2px_0_rgba(10,13,20,0.03)]">
              <div className="flex items-center justify-between gap-3 px-4 pt-4 pb-3 sm:px-5">
                <h2 className="flex items-center gap-2 text-base font-medium text-foreground">
                  <History className="h-[18px] w-[18px] text-muted-foreground" />
                  Recent transactions
                </h2>
                {total > account.transactions.length && (
                  <span className="text-xs text-muted-foreground">
                    Latest {account.transactions.length} of {total}
                  </span>
                )}
              </div>

              <div className="bg-muted px-4 py-1.5 text-[11px] font-medium tracking-[0.06em] text-muted-foreground uppercase sm:px-5">
                Activity
              </div>

              {account.transactions.length > 0 ? (
                <ul className="divide-y divide-border">
                  {account.transactions.map((t) => {
                    const out = isOutgoing(t);
                    const RowIcon = t.type === 'transfer' ? ArrowLeftRight : out ? ArrowUpRight : ArrowDownLeft;
                    return (
                      <li key={t.id}>
                        <Link
                          href={`/transactions/${t.id}/edit`}
                          className="group flex items-center gap-3 px-4 py-3 transition-colors hover:bg-muted/50 sm:px-5"
                        >
                          <span
                            className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-full border ${
                              out ? 'border-border bg-card text-muted-foreground' : 'border-transparent bg-emerald-500/10 text-emerald-600'
                            }`}
                          >
                            <RowIcon className="h-4 w-4" />
                          </span>
                          <span className="min-w-0 flex-1">
                            <span className="block truncate text-sm font-medium text-foreground">{t.description}</span>
                            <span className="block truncate text-xs text-muted-foreground">
                              {rowLabel(t)}
                            </span>
                          </span>
                          <span className="shrink-0 text-right">
                            <span
                              className={`block text-sm font-medium tabular-nums ${out ? 'text-foreground' : 'text-emerald-600 dark:text-emerald-400'}`}
                            >
                              {out ? '-' : '+'}
                              {formatCurrency(Math.abs(t.amount), account.currency)}
                            </span>
                            <span className="block text-xs text-muted-foreground">{formatDate(t.transaction_date)}</span>
                          </span>
                          <ChevronRight className="h-4 w-4 shrink-0 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100" />
                        </Link>
                      </li>
                    );
                  })}
                </ul>
              ) : (
                <div className="px-5 py-12 text-center">
                  <p className="text-sm font-medium text-foreground">No transactions yet</p>
                  <p className="mt-1 text-xs text-muted-foreground">
                    Add one, or{' '}
                    <Link href={`/import/transactions?account_id=${account.id}`} className="font-medium text-primary hover:underline">
                      upload a statement
                    </Link>{' '}
                    from your bank (PDF, Excel or CSV).
                  </p>
                </div>
              )}

              <div className="border-t border-border p-3">
                <Button asChild variant="outline" className="h-9 w-full rounded-[10px] text-sm">
                  <Link href={`/transactions?account_id=${account.id}`}>
                    <History className="h-4 w-4" />
                    See all transactions
                  </Link>
                </Button>
              </div>
            </section>
          </div>
        </div>
      </div>
    </AppLayout>
  );
}
