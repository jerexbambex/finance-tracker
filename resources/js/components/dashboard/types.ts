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
 * opening balance, adjustment or neutral row adds unless its direction is 'out'.
 */
export function signedAmount(
    tx: Pick<DashboardTransaction, 'type' | 'amount' | 'transfer_direction'>,
): number {
    if (tx.type === 'income' || tx.type === 'refund') return tx.amount;
    if (['opening', 'adjustment', 'neutral'].includes(tx.type))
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
    /** This month's budgets added together; null without a budget for the month. */
    budget: number | null;
    /** Everything spent this month (expenses less refunds). */
    spent: number;
    /** Budget less spent; null without a budget. */
    left: number | null;
    /** The bills due by month end, overdue ones too. */
    bills_total: number;
    /** The part of `left` held back for those bills (no more than each category has left); 0 without a budget. */
    set_aside: number;
    /** Safe to spend: `left` less `set_aside`; null without a budget. */
    available: number | null;
    per_day: number | null;
    days_left: number;
    period_end: string;
    bills: {
        name: string;
        amount: number;
        set_aside: number;
        due_date: string;
        overdue: boolean;
    }[];
}
