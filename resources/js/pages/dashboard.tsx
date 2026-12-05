import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ExternalLink,
    Layers,
    MoreHorizontal,
    Printer,
    RotateCw,
} from 'lucide-react';
import { useState } from 'react';

import { AccountsWidget } from '@/components/dashboard/AccountsWidget';
import { BudgetOverviewWidget } from '@/components/dashboard/BudgetOverviewWidget';
import {
    BudgetHealthWidget,
    GoalsWidget,
    TopCategoriesWidget,
    TransactionsTableWidget,
} from '@/components/dashboard/InsightWidgets';
import {
    BillsWidget,
    RecentActivityWidget,
    SubscriptionsWidget,
} from '@/components/dashboard/ListWidgets';
import {
    type Onboarding,
    OnboardingChecklist,
} from '@/components/dashboard/OnboardingChecklist';
import { QuickTransferWidget } from '@/components/dashboard/QuickTransferWidget';
import { SpendingSummaryWidget } from '@/components/dashboard/SpendingSummaryWidget';
import {
    BalanceStatCard,
    SpendStatCard,
} from '@/components/dashboard/StatCards';
import {
    type DashboardAccount as Account,
    type DashboardBudget as Budget,
    type CategorySpending,
    type DashboardGoal as Goal,
    type MonthlyTrend,
    type DashboardReminder as Reminder,
    type SafeToSpend,
    type Subscription,
    type DashboardTransaction as Transaction,
} from '@/components/dashboard/types';
import QuickAddTransaction from '@/components/QuickAddTransaction';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency as baseFmt } from '@/lib/formatCurrency';
import { dashboard } from '@/routes';
import { type BreadcrumbItem, type SharedData } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: dashboard().url,
    },
];

interface Category {
    id: string;
    name: string;
    type: string;
    color?: string;
    is_active: boolean;
}

interface NetWorth {
    total: number;
    baseCurrency: string;
    excludedCurrencies: string[];
    showConverted: boolean;
}

type DashboardRange = 'this-month' | 'last-30' | '6-months';

const RANGE_OPTIONS: {
    id: DashboardRange;
    label: string;
    period: string;
    comparison: string;
}[] = [
    {
        id: 'this-month',
        label: 'This Month',
        period: 'this month',
        comparison: 'vs. same days last month',
    },
    {
        id: 'last-30',
        label: 'Last 30D',
        period: 'in the last 30 days',
        comparison: 'vs. prior 30 days',
    },
    {
        id: '6-months',
        label: '6 Months',
        period: 'in the last 6 months',
        comparison: 'vs. prior 6 months',
    },
];

/**
 * Percentage change between two period totals. Returns null when there is no
 * baseline to compare against, so the card falls back to its subtitle instead
 * of showing a meaningless "+∞%".
 */
function percentChange(
    current: number,
    previous: number,
    higherIsGood: boolean,
) {
    if (previous === 0) return null;
    const change = ((current - previous) / Math.abs(previous)) * 100;
    const rounded = Math.round(change * 10) / 10;
    return {
        value: `${rounded > 0 ? '+' : ''}${rounded.toFixed(1)}%`,
        isPositive: higherIsGood ? rounded >= 0 : rounded <= 0,
    };
}

interface Props {
    accounts: Account[];
    balancesByCurrency: Record<string, number>;
    netWorth: NetWorth;
    recentTransactions: Transaction[];
    onboarding: Onboarding | null;
    safeToSpend: SafeToSpend | null;
    range: DashboardRange;
    incomeByCurrency: Record<string, number>;
    expensesByCurrency: Record<string, number>;
    previousIncomeByCurrency: Record<string, number>;
    previousExpensesByCurrency: Record<string, number>;
    categorySpending: CategorySpending[];
    monthlyTrend: MonthlyTrend[];
    budgets: Budget[];
    goals: Goal[];
    categories: Category[];
    upcomingReminders: Reminder[];
    subscriptions: Subscription[];
    subscriptionsMonthly: Record<string, number>;
    currencies: Record<string, { symbol: string; label: string }>;
}

export default function Dashboard({
    accounts,
    balancesByCurrency,
    netWorth,
    recentTransactions,
    onboarding,
    safeToSpend,
    range,
    incomeByCurrency,
    expensesByCurrency,
    previousIncomeByCurrency,
    previousExpensesByCurrency,
    categorySpending,
    monthlyTrend,
    budgets,
    goals,
    categories,
    upcomingReminders,
    subscriptions,
    subscriptionsMonthly,
    currencies,
}: Props) {
    const { auth } = usePage<SharedData>().props;
    const user = auth?.user;
    const userName = user?.name ? user.name.split(' ')[0] : 'there';
    const getInitials = useInitials();

    const baseCurrency = netWorth?.baseCurrency ?? user?.base_currency ?? 'USD';
    const hasMultipleCurrencies = Object.keys(balancesByCurrency).length > 1;
    const [activeKpiCurrency, setActiveKpiCurrency] = useState<string>('all');
    const activeRange =
        RANGE_OPTIONS.find((r) => r.id === range) ?? RANGE_OPTIONS[0];
    const [loadingRange, setLoadingRange] = useState<DashboardRange | null>(
        null,
    );

    const changeRange = (next: DashboardRange) => {
        if (next === range) return;
        router.get(
            dashboard().url,
            next === 'this-month' ? {} : { range: next },
            {
                only: [
                    'range',
                    'incomeByCurrency',
                    'expensesByCurrency',
                    'previousIncomeByCurrency',
                    'previousExpensesByCurrency',
                    'categorySpending',
                ],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoadingRange(next),
                onFinish: () => setLoadingRange(null),
            },
        );
    };

    const formatCurrency = (amount: number, currency: string = baseCurrency) =>
        baseFmt(amount, currency);

    // Active KPI calculations based on selected currency
    // With a single account currency, show that one even if it differs from
    // the main currency: otherwise a USD-only user whose main currency is CAD
    // sees their USD balance labelled C$ and every other figure at C$0.
    const soleCurrency = Object.keys(balancesByCurrency).length === 1 ? Object.keys(balancesByCurrency)[0] : null;
    const activeCurrency =
        activeKpiCurrency === 'all' ? (soleCurrency ?? baseCurrency) : activeKpiCurrency;

    // Total Balance
    const displayBalance =
        activeKpiCurrency === 'all'
            ? hasMultipleCurrencies
                ? (netWorth?.total ?? 0)
                : (balancesByCurrency[activeCurrency] ?? 0)
            : (balancesByCurrency[activeKpiCurrency] ?? 0);
    const displayBalanceFormatted = formatCurrency(
        displayBalance,
        activeCurrency,
    );

    // Monthly Income
    const displayIncome = incomeByCurrency[activeCurrency] ?? 0;

    // Monthly Expenses
    const displayExpense = expensesByCurrency[activeCurrency] ?? 0;
    const incomeDelta = percentChange(
        displayIncome,
        previousIncomeByCurrency?.[activeCurrency] ?? 0,
        true,
    );
    const expenseDelta = percentChange(
        displayExpense,
        previousExpensesByCurrency?.[activeCurrency] ?? 0,
        false,
    );

    const spendSeries = monthlyTrend
        .filter((m) => !m.future)
        .map((m) => m.expense[activeCurrency] ?? 0);
    const accountsInView =
        activeKpiCurrency === 'all'
            ? accounts.length
            : accounts.filter((a) => a.currency === activeCurrency).length;

    const currencyPicker = hasMultipleCurrencies ? (
        <Select value={activeKpiCurrency} onValueChange={setActiveKpiCurrency}>
            <SelectTrigger
                aria-label="Dashboard currency"
                className="h-8 w-auto min-w-[76px] gap-1 rounded-lg border-border px-2 font-mono text-xs whitespace-nowrap"
            >
                <SelectValue />
            </SelectTrigger>
            <SelectContent align="end" className="text-xs">
                <SelectItem value="all" className="font-mono text-xs">
                    All ({baseCurrency})
                </SelectItem>
                {Object.keys(balancesByCurrency).map((c) => (
                    <SelectItem key={c} value={c} className="font-mono text-xs">
                        {c}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    ) : undefined;

    const rangePicker = (
        <Select
            value={range}
            onValueChange={(v) => changeRange(v as DashboardRange)}
            disabled={loadingRange !== null}
        >
            <SelectTrigger
                aria-label="Period"
                className="h-8 w-auto gap-1 rounded-lg border-border px-2.5 text-sm whitespace-nowrap"
            >
                <SelectValue />
            </SelectTrigger>
            <SelectContent align="end">
                {RANGE_OPTIONS.map((r) => (
                    <SelectItem key={r.id} value={r.id}>
                        {r.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />

            <div className="mx-auto w-full max-w-[1360px] flex-1 space-y-6 p-4 sm:p-6 lg:px-8">
                {/* Greeting header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-center gap-3.5">
                        <Avatar className="h-12 w-12 rounded-full">
                            <AvatarImage src={user?.avatar} alt={user?.name} />
                            <AvatarFallback className="rounded-full bg-primary/10 font-semibold text-primary">
                                {getInitials(user?.name ?? '')}
                            </AvatarFallback>
                        </Avatar>
                        <div>
                            <h1 className="text-lg font-medium tracking-tight">
                                {user?.name ?? userName}
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                Welcome back to Penniepal 👋
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <QuickAddTransaction
                            accounts={accounts}
                            categories={categories}
                        />
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    className="h-9 w-9 rounded-lg"
                                    aria-label="Dashboard options"
                                >
                                    <MoreHorizontal className="h-4 w-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-48">
                                <DropdownMenuItem
                                    onClick={() => router.reload()}
                                >
                                    <RotateCw className="mr-2 h-3.5 w-3.5" />
                                    Refresh data
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    onClick={() => window.print()}
                                >
                                    <Printer className="mr-2 h-3.5 w-3.5" />
                                    Print dashboard
                                </DropdownMenuItem>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem asChild>
                                    <Link href="/net-worth">
                                        <Layers className="mr-2 h-3.5 w-3.5" />
                                        Net worth report
                                    </Link>
                                </DropdownMenuItem>
                                <DropdownMenuItem asChild>
                                    <Link href="/reports">
                                        <ExternalLink className="mr-2 h-3.5 w-3.5" />
                                        Reports
                                    </Link>
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>

                {onboarding && (
                    <OnboardingChecklist
                        onboarding={onboarding}
                        baseCurrency={baseCurrency}
                        currencies={currencies}
                    />
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2 xl:grid-cols-3">
                    <AccountsWidget
                        accounts={accounts}
                        transactions={recentTransactions}
                    />

                    <div className="flex min-w-0 flex-col gap-6 xl:col-span-2">
                        <BudgetOverviewWidget
                            trend={monthlyTrend}
                            currency={activeCurrency}
                            income={displayIncome}
                            expenses={displayExpense}
                            incomeDelta={incomeDelta}
                            expenseDelta={expenseDelta}
                            periodLabel={activeRange.period}
                            currencyPicker={currencyPicker}
                        />
                        <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
                            <SpendingSummaryWidget
                                categories={categorySpending}
                                totalSpend={displayExpense}
                                currency={activeCurrency}
                                periodLabel={activeRange.period}
                                safeToSpend={safeToSpend}
                                rangePicker={rangePicker}
                            />
                            <QuickTransferWidget accounts={accounts} />
                        </div>
                    </div>

                    <div className="flex min-w-0 flex-col gap-6">
                        <BalanceStatCard
                            title={
                                activeKpiCurrency === 'all' &&
                                hasMultipleCurrencies
                                    ? 'Total Net Worth'
                                    : 'Total Balance'
                            }
                            value={displayBalanceFormatted}
                            negative={displayBalance < 0}
                            subtitle={`${accountsInView} account${accountsInView === 1 ? '' : 's'}${
                                activeKpiCurrency === 'all' &&
                                hasMultipleCurrencies
                                    ? ` · ${Object.keys(balancesByCurrency).length} currencies`
                                    : ''
                            }`}
                            picker={currencyPicker}
                        >
                            {activeKpiCurrency === 'all' &&
                                hasMultipleCurrencies && (
                                    <div className="mt-3 flex flex-wrap gap-1.5">
                                        {Object.entries(balancesByCurrency).map(
                                            ([curr, bal]) => (
                                                <button
                                                    key={curr}
                                                    type="button"
                                                    onClick={() =>
                                                        setActiveKpiCurrency(
                                                            curr,
                                                        )
                                                    }
                                                    className="inline-flex items-center gap-1 rounded-md border border-border px-1.5 py-0.5 font-mono text-[11px] text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                                    title={`Show the dashboard in ${curr}`}
                                                >
                                                    <span className="font-medium text-foreground">
                                                        {curr}
                                                    </span>
                                                    <span className="tabular-nums">
                                                        {formatCurrency(
                                                            bal,
                                                            curr,
                                                        )}
                                                    </span>
                                                </button>
                                            ),
                                        )}
                                    </div>
                                )}
                        </BalanceStatCard>
                        <SpendStatCard
                            title={`Total Expenses · ${activeRange.label}`}
                            value={formatCurrency(
                                displayExpense,
                                activeCurrency,
                            )}
                            delta={expenseDelta}
                            series={spendSeries}
                        />
                    </div>
                    <RecentActivityWidget
                        transactions={recentTransactions}
                        reminders={upcomingReminders}
                        currency={baseCurrency}
                    />
                    <BillsWidget
                        data={safeToSpend}
                        reminders={upcomingReminders}
                        currency={baseCurrency}
                    />

                    <SubscriptionsWidget
                        subscriptions={subscriptions}
                        monthly={subscriptionsMonthly}
                        currency={activeCurrency}
                    />
                    <div className="flex min-w-0 flex-col gap-6">
                        <BudgetHealthWidget budgets={budgets} />
                        <TopCategoriesWidget
                            categories={categorySpending}
                            currency={activeCurrency}
                            periodLabel={activeRange.period}
                        />
                    </div>
                    <GoalsWidget goals={goals} />
                </div>

                <TransactionsTableWidget transactions={recentTransactions} />
            </div>
        </AppLayout>
    );
}
