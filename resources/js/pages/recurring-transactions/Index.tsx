import { Head, Link, router } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight, CalendarClock, MoreVertical, Pencil, Plus, Repeat, Search, Trash2 } from 'lucide-react';
import { useState } from 'react';

import { PageTitle } from '@/components/page-title';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/formatCurrency';

interface RecurringTransaction {
  id: string;
  type: 'income' | 'expense';
  amount: number;
  monthly_equivalent: number;
  description: string;
  frequency: string;
  next_due_date: string;
  is_active: boolean;
  account: { name: string; currency: string };
  category?: { name: string; color?: string } | null;
}

interface Props {
  recurringTransactions: RecurringTransaction[];
}

type Tab = 'all' | 'expense' | 'income' | 'paused';

const TABS: Array<{ value: Tab; label: string }> = [
  { value: 'all', label: 'All' },
  { value: 'expense', label: 'Bills' },
  { value: 'income', label: 'Income' },
  { value: 'paused', label: 'Paused' },
];

function parseDate(value: string) {
  return new Date(value.slice(0, 10) + 'T00:00:00');
}

function daysUntil(value: string) {
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  return Math.round((parseDate(value).getTime() - today.getTime()) / 86_400_000);
}

function dueLabel(value: string) {
  const d = daysUntil(value);
  if (d < 0) return { text: `${-d} day${d === -1 ? '' : 's'} overdue`, tone: 'text-rose-600' };
  if (d === 0) return { text: 'Due today', tone: 'text-amber-600' };
  if (d === 1) return { text: 'Tomorrow', tone: 'text-amber-600' };
  if (d <= 7) return { text: `In ${d} days`, tone: 'text-foreground' };
  return { text: `In ${d} days`, tone: 'text-muted-foreground' };
}

/** Sum per currency, biggest first: "$1,234.00 · €50.00". */
function totalsLine(rows: RecurringTransaction[]) {
  const byCurrency = rows.reduce<Record<string, number>>((acc, r) => {
    const c = r.account?.currency ?? 'USD';
    acc[c] = (acc[c] ?? 0) + r.monthly_equivalent;
    return acc;
  }, {});
  const entries = Object.entries(byCurrency).sort((a, b) => b[1] - a[1]);
  return entries.length ? entries.map(([c, v]) => formatCurrency(v, c)).join(' · ') : formatCurrency(0);
}

export default function Index({ recurringTransactions }: Props) {
  const [tab, setTab] = useState<Tab>('all');
  const [query, setQuery] = useState('');
  const [toDelete, setToDelete] = useState<RecurringTransaction | null>(null);

  const active = recurringTransactions.filter((r) => r.is_active);
  const bills = active.filter((r) => r.type === 'expense');
  const income = active.filter((r) => r.type === 'income');
  const dueThisWeek = active.filter((r) => daysUntil(r.next_due_date) <= 7);

  const q = query.trim().toLowerCase();
  const rows = recurringTransactions.filter((r) => {
    if (tab === 'paused' && r.is_active) return false;
    if ((tab === 'expense' || tab === 'income') && (r.type !== tab || !r.is_active)) return false;
    if (!q) return true;
    return [r.description, r.category?.name, r.account?.name].some((v) => v?.toLowerCase().includes(q));
  });

  const toggle = (r: RecurringTransaction) =>
    router.patch(`/recurring-transactions/${r.id}/toggle`, {}, { preserveScroll: true, preserveState: true });

  const tiles = [
    { label: 'Bills per month', value: totalsLine(bills), sub: `${bills.length} active`, icon: ArrowUpRight },
    { label: 'Income per month', value: totalsLine(income), sub: `${income.length} active`, icon: ArrowDownLeft },
    {
      label: 'Due in the next 7 days',
      value: String(dueThisWeek.length),
      sub: dueThisWeek[0] ? `Next: ${dueThisWeek[0].description}` : 'Nothing due',
      icon: CalendarClock,
    },
  ];

  return (
    <AppLayout>
      <Head title="Recurring Transactions" />

      <div className="mx-auto w-full max-w-[1360px] flex-1 space-y-6 p-4 sm:p-6 lg:px-8">
        <div className="flex flex-col justify-between gap-4 border-b border-border pb-5 sm:flex-row sm:items-center">
          <PageTitle icon={Repeat} title="Recurring">
            Subscriptions, bills and paychecks that repeat on a schedule.
          </PageTitle>
          <Button asChild className="h-9 gap-1.5 rounded-[10px]">
            <Link href="/recurring-transactions/create">
              <Plus className="h-4 w-4" />
              New recurring
            </Link>
          </Button>
        </div>

        {recurringTransactions.length === 0 ? (
          <div className="flex flex-col items-center rounded-2xl border border-dashed border-border px-6 py-16 text-center">
            <span className="flex h-12 w-12 items-center justify-center rounded-full border border-border text-muted-foreground">
              <Repeat className="h-6 w-6" />
            </span>
            <h3 className="mt-3 text-sm font-medium text-foreground">No recurring schedules yet</h3>
            <p className="mt-1 max-w-sm text-sm text-muted-foreground">
              Add rent, subscriptions or your paycheck once and Penniepal records them on time.
            </p>
            <Button asChild className="mt-4 h-9 rounded-[10px]">
              <Link href="/recurring-transactions/create">
                <Plus className="h-4 w-4" />
                Add your first
              </Link>
            </Button>
          </div>
        ) : (
          <>
            <div className="grid gap-3 sm:grid-cols-3">
              {tiles.map(({ label, value, sub, icon: Icon }) => (
                <div key={label} className="rounded-2xl border border-border bg-card p-4">
                  <div className="flex items-center gap-2 text-sm text-muted-foreground">
                    <Icon className="h-4 w-4" />
                    {label}
                  </div>
                  <div className="mt-2 truncate text-2xl font-medium tracking-tight text-foreground tabular-nums">{value}</div>
                  <div className="mt-1 truncate text-xs text-muted-foreground">{sub}</div>
                </div>
              ))}
            </div>

            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <div className="inline-flex rounded-[10px] bg-muted p-1" role="tablist">
                {TABS.map((t) => (
                  <button
                    key={t.value}
                    type="button"
                    role="tab"
                    aria-selected={tab === t.value}
                    onClick={() => setTab(t.value)}
                    className={`h-7 rounded-md px-3 text-sm font-medium transition-colors ${
                      tab === t.value ? 'bg-card text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground'
                    }`}
                  >
                    {t.label}
                  </button>
                ))}
              </div>
              <div className="relative sm:w-64">
                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                  value={query}
                  onChange={(e) => setQuery(e.target.value)}
                  placeholder="Search…"
                  className="h-9 rounded-[10px] pl-9"
                  aria-label="Search recurring"
                />
              </div>
            </div>

            <div className="overflow-x-auto">
              <table className="w-full min-w-[760px] text-sm">
                <thead>
                  <tr className="text-left text-xs text-muted-foreground [&>th]:bg-muted [&>th]:px-3 [&>th]:py-2 [&>th]:font-normal [&>th:first-child]:rounded-l-lg [&>th:last-child]:rounded-r-lg">
                    <th>Name</th>
                    <th>Amount</th>
                    <th>Frequency</th>
                    <th>Next date</th>
                    <th>Account</th>
                    <th className="w-24">Active</th>
                    <th className="w-10" />
                  </tr>
                </thead>
                <tbody>
                  {rows.map((r) => {
                    const due = dueLabel(r.next_due_date);
                    const isIncome = r.type === 'income';
                    return (
                      <tr key={r.id} className={`border-b border-border last:border-b-0 ${r.is_active ? '' : 'text-muted-foreground'}`}>
                        <td className="px-3 py-3">
                          <div className="flex items-center gap-3">
                            <span
                              className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-border bg-card"
                              aria-hidden
                            >
                              <span className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: r.category?.color || 'var(--color-muted-foreground)' }} />
                            </span>
                            <div className="min-w-0">
                              <div className={`truncate font-medium ${r.is_active ? 'text-foreground' : ''}`}>{r.description}</div>
                              <div className="truncate text-xs text-muted-foreground">{r.category?.name ?? 'Uncategorized'}</div>
                            </div>
                          </div>
                        </td>
                        <td className={`px-3 py-3 font-medium tabular-nums ${isIncome && r.is_active ? 'text-emerald-600 dark:text-emerald-400' : ''}`}>
                          {isIncome ? '+' : '-'}
                          {formatCurrency(r.amount, r.account?.currency)}
                        </td>
                        <td className="px-3 py-3 capitalize">{r.frequency}</td>
                        <td className="px-3 py-3">
                          <div className={r.is_active ? 'text-foreground' : ''}>
                            {parseDate(r.next_due_date).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' })}
                          </div>
                          {r.is_active && <div className={`text-xs ${due.tone}`}>{due.text}</div>}
                        </td>
                        <td className="max-w-[160px] truncate px-3 py-3">{r.account?.name}</td>
                        <td className="px-3 py-3">
                          <Switch checked={r.is_active} onCheckedChange={() => toggle(r)} aria-label={`${r.is_active ? 'Pause' : 'Resume'} ${r.description}`} />
                        </td>
                        <td className="px-1 py-3">
                          <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                              <Button variant="ghost" size="icon" className="h-8 w-8" aria-label={`Actions for ${r.description}`}>
                                <MoreVertical className="h-4 w-4" />
                              </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                              <DropdownMenuItem asChild>
                                <Link href={`/recurring-transactions/${r.id}/edit`}>
                                  <Pencil className="h-4 w-4" />
                                  Edit
                                </Link>
                              </DropdownMenuItem>
                              <DropdownMenuSeparator />
                              <DropdownMenuItem className="text-destructive focus:text-destructive" onSelect={() => setToDelete(r)}>
                                <Trash2 className="h-4 w-4" />
                                Delete
                              </DropdownMenuItem>
                            </DropdownMenuContent>
                          </DropdownMenu>
                        </td>
                      </tr>
                    );
                  })}
                  {rows.length === 0 && (
                    <tr>
                      <td colSpan={7} className="px-3 py-12 text-center text-sm text-muted-foreground">
                        Nothing matches.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </>
        )}
      </div>

      <AlertDialog open={!!toDelete} onOpenChange={(open) => !open && setToDelete(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Delete “{toDelete?.description}”?</AlertDialogTitle>
            <AlertDialogDescription>
              No more transactions will be created from it. Ones already recorded stay. To stop it for a while instead, switch it off.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancel</AlertDialogCancel>
            <AlertDialogAction
              className="bg-destructive hover:bg-destructive/90"
              onClick={() => toDelete && router.delete(`/recurring-transactions/${toDelete.id}`, { preserveScroll: true })}
            >
              Delete
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </AppLayout>
  );
}
