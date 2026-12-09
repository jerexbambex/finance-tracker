import { Link } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowLeftRight,
    ArrowUpRight,
    CalendarClock,
    ChevronRight,
    History,
    Plus,
    Receipt,
    Repeat,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';

import { formatCurrency } from '@/lib/formatCurrency';
import { cn } from '@/lib/utils';

import {
    type DashboardReminder,
    type DashboardTransaction,
    type SafeToSpend,
    type Subscription,
    longDate,
    shortDate,
    signedAmount,
} from './types';
import {
    type BadgeTone,
    EmptyState,
    RowIcon,
    Segmented,
    StatusBadge,
    Widget,
    WidgetAction,
} from './widget';

/* ── Recent transactions: Income / Expenses / Upcoming ───────────────── */

type ActivityTab = 'income' | 'expense' | 'upcoming';

export function RecentActivityWidget({
    transactions,
    reminders,
    currency,
}: {
    transactions: DashboardTransaction[];
    reminders: DashboardReminder[];
    currency: string;
}) {
    const [tab, setTab] = useState<ActivityTab>('income');
    // A refund is listed with spending, the activity it takes back from.
    const rows = transactions
        .filter((t) => t.type === tab || (tab === 'expense' && t.type === 'refund'))
        .slice(0, 4);

    return (
        <Widget
            icon={History}
            title="Recent Transactions"
            action={<WidgetAction href="/transactions">See All</WidgetAction>}
        >
            <Segmented
                value={tab}
                onChange={setTab}
                options={[
                    { value: 'income', label: 'Income' },
                    { value: 'expense', label: 'Expenses' },
                    { value: 'upcoming', label: 'Upcoming' },
                ]}
            />
            <ul className="mt-3 flex flex-1 flex-col gap-1">
                {tab === 'upcoming' ? (
                    reminders.length === 0 ? (
                        <EmptyState>
                            No bills due in the next 7 days.
                        </EmptyState>
                    ) : (
                        reminders
                            .slice(0, 4)
                            .map((r) => (
                                <ListRow
                                    key={r.id}
                                    href={`/reminders/${r.id}/edit`}
                                    icon={CalendarClock}
                                    color={r.category?.color}
                                    title={r.title}
                                    subtitle={
                                        r.category?.name ?? 'Bill reminder'
                                    }
                                    amount={
                                        r.amount != null
                                            ? formatCurrency(r.amount, currency)
                                            : '—'
                                    }
                                    meta={longDate(r.due_date)}
                                />
                            ))
                    )
                ) : rows.length === 0 ? (
                    <EmptyState>
                        No recent {tab === 'income' ? 'income' : 'expenses'}.
                    </EmptyState>
                ) : (
                    rows.map((tx) => (
                        <ListRow
                            key={tx.id}
                            href={`/transactions/${tx.id}`}
                            icon={
                                signedAmount(tx) > 0
                                    ? ArrowDownLeft
                                    : ArrowUpRight
                            }
                            color={tx.category?.color}
                            title={tx.description}
                            subtitle={tx.category?.name ?? tx.account.name}
                            amount={`${signedAmount(tx) > 0 ? '+' : '-'}${formatCurrency(tx.amount, tx.account.currency)}`}
                            positive={signedAmount(tx) > 0}
                            meta={longDate(tx.transaction_date)}
                        />
                    ))
                )}
            </ul>
        </Widget>
    );
}

function ListRow({
    href,
    icon,
    color,
    title,
    subtitle,
    amount,
    meta,
    positive,
}: {
    href: string;
    icon: typeof History;
    color?: string | null;
    title: string;
    subtitle: string;
    amount: string;
    meta: string;
    positive?: boolean;
}) {
    return (
        <li>
            <Link
                href={href}
                className="group flex items-center gap-3 rounded-lg py-2 transition-colors hover:bg-muted/60"
            >
                <RowIcon icon={icon} color={color} />
                <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-medium">{title}</p>
                    <p className="truncate text-xs text-muted-foreground">
                        {subtitle}
                    </p>
                </div>
                <div className="shrink-0 text-right">
                    <p
                        className={cn(
                            'text-sm font-medium tabular-nums',
                            positive &&
                                'text-emerald-600 dark:text-emerald-400',
                        )}
                    >
                        {amount}
                    </p>
                    <p className="text-xs text-muted-foreground">{meta}</p>
                </div>
                <ChevronRight className="h-4 w-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5" />
            </Link>
        </li>
    );
}

/* ── Subscriptions (recurring expenses) ──────────────────────────────── */

const SUB_STATUS: Record<
    Subscription['status'],
    { label: string; tone: BadgeTone }
> = {
    active: { label: 'Active', tone: 'green' },
    due_soon: { label: 'Due soon', tone: 'orange' },
    overdue: { label: 'Overdue', tone: 'red' },
    paused: { label: 'Paused', tone: 'gray' },
};

const PER: Record<string, string> = {
    daily: 'day',
    weekly: 'week',
    biweekly: '2 weeks',
    monthly: 'month',
    quarterly: 'quarter',
    yearly: 'year',
};

export function SubscriptionsWidget({
    subscriptions,
    monthly,
    currency,
}: {
    subscriptions: Subscription[];
    monthly: Record<string, number>;
    currency: string;
}) {
    const monthlyTotal = monthly[currency] ?? 0;
    const otherCurrencies = Object.keys(monthly).filter((c) => c !== currency);

    return (
        <Widget
            icon={Repeat}
            title="My Subscriptions"
            action={
                <WidgetAction href="/recurring-transactions">
                    See All
                </WidgetAction>
            }
        >
            {subscriptions.length === 0 ? (
                <EmptyState
                    action={
                        <WidgetAction
                            href="/recurring-transactions/create"
                            icon={Plus}
                        >
                            Add recurring
                        </WidgetAction>
                    }
                >
                    Track rent, streaming and other repeat payments here.
                </EmptyState>
            ) : (
                <>
                    <div className="relative overflow-hidden rounded-xl bg-muted p-4">
                        <Repeat
                            aria-hidden
                            className="absolute -top-3 -right-3 h-20 w-20 text-primary/15"
                        />
                        <p className="text-xs text-muted-foreground">
                            Recurring spend
                        </p>
                        <p className="mt-0.5 text-xl font-semibold tracking-tight tabular-nums">
                            {formatCurrency(monthlyTotal, currency)}
                            <span className="text-sm font-normal text-muted-foreground">
                                {' '}
                                / month
                            </span>
                        </p>
                        {otherCurrencies.length > 0 && (
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                +{' '}
                                {otherCurrencies
                                    .map((c) => formatCurrency(monthly[c], c))
                                    .join(', ')}
                            </p>
                        )}
                    </div>
                    <ul className="mt-2 divide-y divide-border">
                        {subscriptions.map((s) => (
                            <li key={s.id}>
                                <Link
                                    href={`/recurring-transactions/${s.id}/edit`}
                                    className="flex items-center gap-3 py-2.5 transition-colors hover:bg-muted/40"
                                >
                                    <span
                                        className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border text-sm font-semibold"
                                        style={
                                            s.category?.color
                                                ? { color: s.category.color }
                                                : undefined
                                        }
                                    >
                                        {s.description
                                            .slice(0, 1)
                                            .toUpperCase()}
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-sm font-medium">
                                            {s.description}
                                        </p>
                                        <p className="text-xs text-muted-foreground tabular-nums">
                                            <span className="font-medium text-foreground">
                                                {formatCurrency(
                                                    s.amount,
                                                    s.currency ?? currency,
                                                )}
                                            </span>{' '}
                                            / {PER[s.frequency] ?? s.frequency}{' '}
                                            · next {shortDate(s.next_due_date)}
                                        </p>
                                    </div>
                                    <StatusBadge
                                        tone={SUB_STATUS[s.status].tone}
                                    >
                                        {SUB_STATUS[s.status].label}
                                    </StatusBadge>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </Widget>
    );
}

/* ── Bills before month end (Safe-to-spend breakdown) ────────────────── */

export function BillsWidget({
    data,
    reminders,
    currency,
}: {
    data: SafeToSpend | null;
    reminders: DashboardReminder[];
    currency: string;
}) {
    const bills = data?.bills ?? [];

    return (
        <Widget
            icon={Receipt}
            title="Bills This Month"
            action={<WidgetAction href="/reminders">See All</WidgetAction>}
        >
            {data && (
                <div className="mb-3 flex items-center justify-between rounded-xl bg-muted px-3 py-2.5 text-sm">
                    <span className="text-muted-foreground">
                        Due before month end
                    </span>
                    <span className="font-semibold tabular-nums">
                        {formatCurrency(data.bills_total, data.currency)}
                    </span>
                </div>
            )}
            {bills.length === 0 && reminders.length === 0 ? (
                <EmptyState
                    action={
                        <WidgetAction href="/reminders/create" icon={Plus}>
                            Add bill reminder
                        </WidgetAction>
                    }
                >
                    No bills due before the month ends.
                </EmptyState>
            ) : (
                <ul className="flex flex-col gap-1">
                    {(bills.length > 0
                        ? bills.slice(0, 5).map((b, i) => ({
                              key: `${b.name}-${b.due_date}-${i}`,
                              name: b.name,
                              amount: formatCurrency(b.amount, data!.currency),
                              due: b.due_date,
                              overdue: b.overdue,
                          }))
                        : reminders.slice(0, 5).map((r) => ({
                              key: r.id,
                              name: r.title,
                              amount:
                                  r.amount != null
                                      ? formatCurrency(r.amount, currency)
                                      : '—',
                              due: r.due_date,
                              overdue: false,
                          }))
                    ).map((bill) => (
                        <li
                            key={bill.key}
                            className="flex items-center gap-3 rounded-lg py-2"
                        >
                            <span
                                className={cn(
                                    'flex h-10 w-10 shrink-0 items-center justify-center rounded-full',
                                    bill.overdue
                                        ? 'bg-rose-50 text-rose-600 dark:bg-rose-500/15 dark:text-rose-400'
                                        : 'bg-muted text-muted-foreground',
                                )}
                            >
                                {bill.overdue ? (
                                    <TriangleAlert className="h-5 w-5" />
                                ) : (
                                    <ArrowLeftRight className="h-5 w-5" />
                                )}
                            </span>
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-sm font-medium">
                                    {bill.name}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {bill.overdue ? 'Overdue · ' : 'Due '}
                                    {shortDate(bill.due)}
                                </p>
                            </div>
                            <StatusBadge
                                tone={bill.overdue ? 'red' : 'gray'}
                                className="tabular-nums"
                            >
                                {bill.amount}
                            </StatusBadge>
                        </li>
                    ))}
                </ul>
            )}
        </Widget>
    );
}
