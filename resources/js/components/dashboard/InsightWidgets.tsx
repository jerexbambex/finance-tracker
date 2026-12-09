import { Link, router } from '@inertiajs/react';
import { BarChart3, Gauge, History, Plus, Target } from 'lucide-react';

import { formatCompactCurrency, formatCurrency } from '@/lib/formatCurrency';
import { cn } from '@/lib/utils';

import {
    type CategorySpending,
    type DashboardBudget,
    type DashboardGoal,
    type DashboardTransaction,
    longDate,
    signedAmount,
} from './types';
import {
    EmptyState,
    RowIcon,
    StatusBadge,
    Widget,
    WidgetAction,
} from './widget';

/* ── Budget health (AlignUI "credit score" tile) ─────────────────────── */

const TICKS = 32;

export function BudgetHealthWidget({
    budgets,
}: {
    budgets: DashboardBudget[];
}) {
    const onTrack = budgets.filter((b) => b.status === 'ok').length;
    const exceeded = budgets.filter((b) => b.status === 'exceeded').length;
    const score =
        budgets.length > 0 ? Math.round((onTrack / budgets.length) * 100) : 0;
    const filled = Math.round((score / 100) * TICKS);
    const verdict =
        score >= 80
            ? 'healthy'
            : score >= 50
              ? 'under some pressure'
              : 'stretched';
    const tickColor =
        score >= 80
            ? 'bg-emerald-500'
            : score >= 50
              ? 'bg-orange-400'
              : 'bg-rose-500';

    return (
        <Widget
            icon={Gauge}
            title="Budget Health"
            action={<WidgetAction href="/budgets">Details</WidgetAction>}
        >
            {budgets.length === 0 ? (
                <EmptyState
                    action={
                        <WidgetAction href="/budgets/create" icon={Plus}>
                            Create a budget
                        </WidgetAction>
                    }
                >
                    Set monthly limits to get a health score.
                </EmptyState>
            ) : (
                <>
                    <div className="flex items-start justify-between gap-3">
                        <div>
                            <p className="text-lg tracking-tight">
                                Your budgets are{' '}
                                <span className="font-semibold">{score}%</span>{' '}
                                on track
                            </p>
                            <p className="mt-0.5 text-sm text-muted-foreground">
                                {onTrack} of {budgets.length} under 80% this
                                month — looking {verdict}.
                            </p>
                        </div>
                        {exceeded > 0 && (
                            <StatusBadge tone="red">
                                {exceeded} over
                            </StatusBadge>
                        )}
                    </div>
                    <div
                        className="mt-5 flex h-6 gap-[3px]"
                        role="img"
                        aria-label={`${score}% of budgets on track`}
                    >
                        {Array.from({ length: TICKS }).map((_, i) => (
                            <span
                                key={i}
                                className={cn(
                                    'flex-1 rounded-[2px]',
                                    i < filled ? tickColor : 'bg-muted',
                                )}
                            />
                        ))}
                    </div>
                </>
            )}
        </Widget>
    );
}

/* ── Major expenses: horizontal category bars ────────────────────────── */

const BAR_COLORS = [
    'var(--color-primary)',
    '#47c2ff',
    '#7d52f4',
    '#fb923c',
    '#f43f5e',
];

export function TopCategoriesWidget({
    categories,
    currency,
    periodLabel,
}: {
    categories: CategorySpending[];
    currency: string;
    periodLabel: string;
}) {
    const rows = categories.filter((c) => c.currency === currency).slice(0, 5);
    const max = Math.max(...rows.map((r) => r.amount), 0);
    const ticks = [0, 0.25, 0.5, 0.75, 1].map((f) => f * max);

    return (
        <Widget
            icon={BarChart3}
            title="Major Expenses"
            action={<WidgetAction href="/insights">Insights</WidgetAction>}
        >
            {rows.length === 0 ? (
                <EmptyState>No categorized spending {periodLabel}.</EmptyState>
            ) : (
                <div className="flex flex-col gap-2">
                    {rows.map((row, i) => (
                        <div
                            key={row.name}
                            className="grid grid-cols-[72px_1fr] items-center gap-2"
                        >
                            <span
                                className="truncate text-xs text-muted-foreground"
                                title={row.name}
                            >
                                {row.name}
                            </span>
                            <div className="group relative h-4">
                                <div
                                    className="h-full rounded-[4px] transition-opacity group-hover:opacity-80"
                                    style={{
                                        width: `${max > 0 ? Math.max(2, (row.amount / max) * 100) : 0}%`,
                                        background:
                                            BAR_COLORS[i % BAR_COLORS.length],
                                    }}
                                    title={formatCurrency(row.amount, currency)}
                                />
                            </div>
                        </div>
                    ))}
                    <div className="grid grid-cols-[72px_1fr] gap-2">
                        <span />
                        <div className="flex justify-between text-[10px] text-muted-foreground tabular-nums">
                            {ticks.map((t, i) => (
                                <span key={i}>
                                    {formatCompactCurrency(t, currency)}
                                </span>
                            ))}
                        </div>
                    </div>
                </div>
            )}
        </Widget>
    );
}

/* ── Goals ───────────────────────────────────────────────────────────── */

export function GoalsWidget({ goals }: { goals: DashboardGoal[] }) {
    return (
        <Widget
            icon={Target}
            title="Savings Goals"
            action={<WidgetAction href="/goals">See All</WidgetAction>}
        >
            {goals.length === 0 ? (
                <EmptyState
                    action={
                        <WidgetAction href="/goals/create" icon={Plus}>
                            Create a goal
                        </WidgetAction>
                    }
                >
                    Save toward something specific and track progress here.
                </EmptyState>
            ) : (
                <ul className="flex flex-col gap-4">
                    {goals.slice(0, 4).map((g) => {
                        const pct = Math.min(100, Math.max(0, g.percentage));
                        return (
                            <li key={g.name}>
                                <div className="flex items-baseline justify-between gap-2 text-sm">
                                    <span className="truncate font-medium">
                                        {g.name}
                                    </span>
                                    <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                        {Math.round(pct)}%
                                    </span>
                                </div>
                                <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted">
                                    <div
                                        className="h-full rounded-full bg-primary"
                                        style={{ width: `${pct}%` }}
                                    />
                                </div>
                                <p className="mt-1 text-xs text-muted-foreground tabular-nums">
                                    {formatCurrency(
                                        g.current_amount,
                                        g.currency,
                                    )}{' '}
                                    of{' '}
                                    {formatCurrency(
                                        g.target_amount,
                                        g.currency,
                                    )}
                                </p>
                            </li>
                        );
                    })}
                </ul>
            )}
        </Widget>
    );
}

/* ── Bottom table ────────────────────────────────────────────────────── */

const TYPE_LABEL: Record<string, string> = {
    income: 'Income',
    expense: 'Expense',
    refund: 'Refund',
    transfer: 'Transfer',
    opening: 'Opening balance',
    adjustment: 'Balance adjustment',
};

export function TransactionsTableWidget({
    transactions,
}: {
    transactions: DashboardTransaction[];
}) {
    return (
        <section className="min-w-0">
            <div className="flex items-center justify-between gap-3">
                <div className="flex items-center gap-3">
                    <span className="flex h-10 w-10 items-center justify-center rounded-full border border-border text-muted-foreground">
                        <History className="h-5 w-5" />
                    </span>
                    <div>
                        <h2 className="text-base font-medium tracking-tight">
                            Recent Transactions
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Your latest activity across all accounts.
                        </p>
                    </div>
                </div>
                <WidgetAction href="/transactions">See All</WidgetAction>
            </div>

            {transactions.length === 0 ? (
                <div className="mt-4">
                    <EmptyState
                        action={
                            <WidgetAction
                                href="/transactions/create"
                                icon={Plus}
                            >
                                Add transaction
                            </WidgetAction>
                        }
                    >
                        Nothing recorded yet.
                    </EmptyState>
                </div>
            ) : (
                <div className="mt-4 overflow-x-auto">
                    <table className="w-full min-w-[640px] text-left text-sm">
                        <thead>
                            <tr className="text-xs text-muted-foreground">
                                <th className="rounded-l-lg bg-muted px-3 py-2 font-normal">
                                    Description
                                </th>
                                <th className="bg-muted px-3 py-2 font-normal">
                                    Amount
                                </th>
                                <th className="bg-muted px-3 py-2 font-normal">
                                    Account
                                </th>
                                <th className="bg-muted px-3 py-2 font-normal">
                                    Date
                                </th>
                                <th className="rounded-r-lg bg-muted px-3 py-2 font-normal">
                                    Category
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {transactions.map((tx) => {
                                const signed = signedAmount(tx);
                                return (
                                    <tr
                                        key={tx.id}
                                        onClick={() =>
                                            router.visit(
                                                `/transactions/${tx.id}`,
                                            )
                                        }
                                        className="cursor-pointer transition-colors hover:bg-muted/50"
                                    >
                                        <td className="px-3 py-3">
                                            <Link
                                                href={`/transactions/${tx.id}`}
                                                className="flex items-center gap-3"
                                                onClick={(e) =>
                                                    e.stopPropagation()
                                                }
                                            >
                                                <RowIcon
                                                    icon={History}
                                                    color={tx.category?.color}
                                                />
                                                <span className="truncate font-medium">
                                                    {tx.description}
                                                </span>
                                            </Link>
                                        </td>
                                        <td
                                            className={cn(
                                                'px-3 py-3 whitespace-nowrap tabular-nums',
                                                signed > 0 &&
                                                    'text-emerald-600 dark:text-emerald-400',
                                            )}
                                        >
                                            {signed < 0 ? '-' : ''}
                                            {formatCurrency(
                                                tx.amount,
                                                tx.account.currency,
                                            )}
                                        </td>
                                        <td className="px-3 py-3 whitespace-nowrap text-muted-foreground">
                                            {tx.account.name}
                                        </td>
                                        <td className="px-3 py-3 whitespace-nowrap text-muted-foreground">
                                            {longDate(tx.transaction_date)}
                                        </td>
                                        <td className="px-3 py-3 whitespace-nowrap">
                                            <span className="inline-flex items-center gap-1.5 text-muted-foreground">
                                                <span
                                                    className="h-2 w-2 rounded-full bg-border"
                                                    style={
                                                        tx.category?.color
                                                            ? {
                                                                  background:
                                                                      tx
                                                                          .category
                                                                          .color,
                                                              }
                                                            : undefined
                                                    }
                                                />
                                                {tx.category?.name ??
                                                    TYPE_LABEL[tx.type] ??
                                                    tx.type}
                                            </span>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}
