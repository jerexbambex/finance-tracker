export interface DashboardAccount {
    id: string;
    name: string;
    type: string;
    balance: number;
    currency: string;
}

export interface DashboardTransaction {
    id: string;
    account_id: string;
    type: string;
    transfer_direction?: 'in' | 'out' | null;
    amount: number;
    description: string;
    transaction_date: string;
    account: { name: string; currency: string };
    category?: { name: string; color?: string } | null;
}

export interface DashboardBudget {
    id: string;
    category: string;
    percentage: number;
    amount: number;
    spent: number;
    status: 'ok' | 'warning' | 'exceeded';
    currency: string;
}

export interface DashboardGoal {
    name: string;
    percentage: number;
    current_amount: number;
    target_amount: number;
    currency: string;
}

export interface CategorySpending {
    name: string;
    amount: number;
    currency: string;
    color: string;
}

export interface MonthlyTrend {
    month: string;
    income: Record<string, number>;
    expense: Record<string, number>;
    scheduled: Record<string, number>;
    future: boolean;
}

export interface DashboardReminder {
    id: string;
    title: string;
    amount?: number;
    due_date: string;
    category?: { name: string; color?: string } | null;
}

export interface Subscription {
    id: string;
    description: string;
    amount: number;
    currency: string | null;
    frequency: string;
    next_due_date: string;
    category: { name: string; color?: string | null } | null;
    status: 'active' | 'due_soon' | 'overdue' | 'paused';
}

/**
 * Signed amount as it affects the account, the same rule as the server's
 * Transaction::signedBalanceDelta: income and inbound transfers add; an
 * opening balance or adjustment adds unless its direction is 'out'.
 */
export function signedAmount(
    tx: Pick<DashboardTransaction, 'type' | 'amount' | 'transfer_direction'>,
): number {
    if (tx.type === 'income' || tx.type === 'refund') return tx.amount;
    if (tx.type === 'opening' || tx.type === 'adjustment')
        return tx.transfer_direction === 'out' ? -tx.amount : tx.amount;
    if (tx.type === 'transfer')
        return tx.transfer_direction === 'in' ? tx.amount : -tx.amount;
    return -tx.amount;
}

export const shortDate = (iso: string) =>
    new Date(`${iso.slice(0, 10)}T00:00:00`).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });

export const longDate = (iso: string) =>
    new Date(`${iso.slice(0, 10)}T00:00:00`).toLocaleDateString(undefined, {
        month: 'long',
        day: 'numeric',
        year: 'numeric',
    });

export interface SafeToSpend {
    currency: string;
    /** This month's recorded income and spending (expenses less refunds), and income less spending. */
    income: number;
    spent: number;
    left: number;
    bills_total: number;
    /** This month's budgets, spending and what's left after the bills; null without a budget. */
    budget: { total: number; spent: number; left: number } | null;
    /** Which of the two answers `available` is: the month's income less spending and bills, or the budget left. */
    limited_by: 'month' | 'budget';
    available: number;
    per_day: number;
    days_left: number;
    period_end: string;
    bills: {
        name: string;
        amount: number;
        due_date: string;
        overdue: boolean;
    }[];
}
