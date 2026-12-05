import { Head, Link, router } from '@inertiajs/react';
import { Folder, MoreVertical, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { useState } from 'react';

import { PageTitle } from '@/components/page-title';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useConfirm } from '@/hooks/use-confirm';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/formatCurrency';

interface Category {
  id: string;
  name: string;
  type: 'income' | 'expense';
  color?: string | null;
  user_id?: string | null;
  transactions_count?: number;
  month_totals?: Array<{ currency: string; amount: number }>;
}

interface Props {
  incomeCategories: Category[];
  expenseCategories: Category[];
  monthLabel?: string;
}

type Tab = 'expense' | 'income';

export default function Index({ incomeCategories, expenseCategories, monthLabel = 'This month' }: Props) {
  const { confirm, dialog } = useConfirm();
  const [tab, setTab] = useState<Tab>('expense');
  const [query, setQuery] = useState('');

  const handleDelete = async (category: Category) => {
    const ok = await confirm({
      title: `Delete “${category.name}”?`,
      description: 'It will no longer be offered for new transactions. Existing transactions keep their category.',
    });
    if (ok) router.delete(`/categories/${category.id}`, { preserveScroll: true });
  };

  const list = tab === 'expense' ? expenseCategories : incomeCategories;
  const q = query.trim().toLowerCase();
  // Busiest first this month, then by name.
  const rows = list
    .filter((c) => !q || c.name.toLowerCase().includes(q))
    .sort((a, b) => (b.month_totals?.[0]?.amount ?? 0) - (a.month_totals?.[0]?.amount ?? 0) || a.name.localeCompare(b.name));
  const maxMonth = Math.max(0, ...list.map((c) => c.month_totals?.[0]?.amount ?? 0));
  const usedThisMonth = list.filter((c) => (c.month_totals?.length ?? 0) > 0).length;
  const custom = list.filter((c) => c.user_id).length;

  const tabs: Array<{ value: Tab; label: string; count: number }> = [
    { value: 'expense', label: 'Expenses', count: expenseCategories.length },
    { value: 'income', label: 'Income', count: incomeCategories.length },
  ];

  return (
    <AppLayout>
      <Head title="Categories" />

      <div className="mx-auto w-full max-w-[1360px] flex-1 space-y-6 p-4 sm:p-6 lg:px-8">
        <div className="flex flex-col justify-between gap-4 border-b border-border pb-5 sm:flex-row sm:items-center">
          <PageTitle icon={Folder} title="Categories">
            Labels for sorting income and spending, used by budgets and reports.
          </PageTitle>
          <Button asChild className="h-9 gap-1.5 rounded-[10px]">
            <Link href="/categories/create">
              <Plus className="h-4 w-4" />
              New category
            </Link>
          </Button>
        </div>

        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div className="inline-flex rounded-[10px] bg-muted p-1" role="tablist">
            {tabs.map((t) => (
              <button
                key={t.value}
                type="button"
                role="tab"
                aria-selected={tab === t.value}
                onClick={() => setTab(t.value)}
                className={`flex h-7 items-center gap-1.5 rounded-md px-3 text-sm font-medium transition-colors ${
                  tab === t.value ? 'bg-card text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground'
                }`}
              >
                {t.label}
                <span className="text-xs text-muted-foreground tabular-nums">{t.count}</span>
              </button>
            ))}
          </div>
          <div className="flex items-center gap-3">
            <span className="hidden text-xs text-muted-foreground md:inline">
              {usedThisMonth} used in {monthLabel} · {custom} custom
            </span>
            <div className="relative sm:w-64">
              <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
              <Input
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                placeholder="Search categories…"
                className="h-9 rounded-[10px] pl-9"
                aria-label="Search categories"
              />
            </div>
          </div>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-sm sm:min-w-[640px]">
            <thead>
              <tr className="text-left text-xs text-muted-foreground [&>th]:bg-muted [&>th]:px-3 [&>th]:py-2 [&>th]:font-normal [&>th:first-child]:rounded-l-lg [&>th:last-child]:rounded-r-lg">
                <th>Category</th>
                <th className="text-right sm:w-[38%] sm:text-left">{monthLabel}</th>
                <th className="hidden sm:table-cell">Transactions</th>
                <th className="w-10" />
              </tr>
            </thead>
            <tbody>
              {rows.map((c) => {
                const main = c.month_totals?.[0];
                const extra = (c.month_totals?.length ?? 0) - 1;
                const share = main && maxMonth > 0 ? main.amount / maxMonth : 0;
                const color = c.color || (c.type === 'income' ? '#10b981' : '#94a3b8');
                return (
                  <tr key={c.id} className="border-b border-border last:border-b-0">
                    <td className="px-3 py-3">
                      <div className="flex items-center gap-3">
                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-border bg-card" aria-hidden>
                          <span className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: color }} />
                        </span>
                        <span className="truncate font-medium text-foreground">{c.name}</span>
                        {!c.user_id && (
                          <span className="hidden shrink-0 rounded-md border border-border px-1.5 py-0.5 text-[11px] text-muted-foreground sm:inline">Built-in</span>
                        )}
                      </div>
                    </td>
                    <td className="px-3 py-3">
                      {main ? (
                        <div className="flex items-center justify-end gap-3 sm:justify-start">
                          <span className="shrink-0 whitespace-nowrap sm:w-28 font-medium text-foreground tabular-nums" title={c.month_totals?.map((m) => formatCurrency(m.amount, m.currency)).join(' · ')}>
                            {formatCurrency(main.amount, main.currency)}
                            {extra > 0 && <span className="ml-1 text-xs font-normal text-muted-foreground">+{extra}</span>}
                          </span>
                          <span className="hidden h-1.5 flex-1 overflow-hidden rounded-full bg-muted sm:block">
                            <span className="block h-full rounded-full" style={{ width: `${Math.max(share * 100, 2)}%`, backgroundColor: color }} />
                          </span>
                        </div>
                      ) : (
                        <span className="block text-right text-muted-foreground sm:text-left">—</span>
                      )}
                    </td>
                    <td className="hidden px-3 py-3 sm:table-cell">
                      {c.transactions_count ? (
                        <Link href={`/transactions?category_id=${c.id}`} className="text-foreground tabular-nums hover:text-primary hover:underline">
                          {c.transactions_count}
                        </Link>
                      ) : (
                        <span className="text-muted-foreground">0</span>
                      )}
                    </td>
                    <td className="px-1 py-3">
                      {c.user_id ? (
                        <DropdownMenu>
                          <DropdownMenuTrigger asChild>
                            <Button variant="ghost" size="icon" className="h-8 w-8" aria-label={`Actions for ${c.name}`}>
                              <MoreVertical className="h-4 w-4" />
                            </Button>
                          </DropdownMenuTrigger>
                          <DropdownMenuContent align="end">
                            <DropdownMenuItem asChild>
                              <Link href={`/categories/${c.id}/edit`}>
                                <Pencil className="h-4 w-4" />
                                Edit
                              </Link>
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem className="text-destructive focus:text-destructive" onSelect={() => handleDelete(c)}>
                              <Trash2 className="h-4 w-4" />
                              Delete
                            </DropdownMenuItem>
                          </DropdownMenuContent>
                        </DropdownMenu>
                      ) : null}
                    </td>
                  </tr>
                );
              })}
              {rows.length === 0 && (
                <tr>
                  <td colSpan={4} className="px-3 py-12 text-center text-sm text-muted-foreground">
                    {q ? 'No categories match.' : `No ${tab} categories yet.`}
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>
      {dialog}
    </AppLayout>
  );
}
