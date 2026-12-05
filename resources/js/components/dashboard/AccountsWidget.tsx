import { Link } from '@inertiajs/react';
import {
    ArrowLeftRight,
    ChevronLeft,
    ChevronRight,
    CreditCard,
    History,
    Landmark,
    LineChart,
    type LucideIcon,
    PiggyBank,
    Plus,
    Wallet,
} from 'lucide-react';
import { type ReactNode, useState } from 'react';

import { formatCurrency } from '@/lib/formatCurrency';
import { cn } from '@/lib/utils';

import {
    type DashboardAccount,
    type DashboardTransaction,
    shortDate,
    signedAmount,
} from './types';
import {
    EmptyState,
    RowIcon,
    Segmented,
    StatusBadge,
    Widget,
    WidgetAction,
} from './widget';

const ACCOUNT_META: Record<string, { label: string; icon: LucideIcon }> = {
    checking: { label: 'Checking', icon: Landmark },
    savings: { label: 'Savings', icon: PiggyBank },
    credit_card: { label: 'Credit card', icon: CreditCard },
    investment: { label: 'Investment', icon: LineChart },
    cash: { label: 'Cash', icon: Wallet },
};

const meta = (type: string) =>
    ACCOUNT_META[type] ?? { label: type, icon: Wallet };

type Group = 'spending' | 'saving';
const groupOf = (type: string): Group =>
    type === 'savings' || type === 'investment' ? 'saving' : 'spending';

export function AccountsWidget({
    accounts,
    transactions,
}: {
    accounts: DashboardAccount[];
    transactions: DashboardTransaction[];
}) {
    const spending = accounts.filter((a) => groupOf(a.type) === 'spending');
    const saving = accounts.filter((a) => groupOf(a.type) === 'saving');
    const [group, setGroup] = useState<Group>(
        spending.length > 0 || saving.length === 0 ? 'spending' : 'saving',
    );
    const [index, setIndex] = useState(0);

    const list = group === 'spending' ? spending : saving;
    const account = list[Math.min(index, list.length - 1)];
    const accountTx = account
        ? transactions.filter((t) => t.account_id === account.id).slice(0, 3)
        : [];

    const switchGroup = (next: Group) => {
        setGroup(next);
        setIndex(0);
    };

    return (
        <Widget
            icon={Wallet}
            title="My Accounts"
            action={
                <WidgetAction href="/accounts/create" icon={Plus}>
                    Add Account
                </WidgetAction>
            }
        >
            {accounts.length === 0 ? (
                <EmptyState
                    action={
                        <WidgetAction href="/accounts/create" icon={Plus}>
                            Add your first account
                        </WidgetAction>
                    }
                >
                    Add a checking, savings or cash account to start tracking
                    balances.
                </EmptyState>
            ) : (
                <>
                    <Segmented
                        value={group}
                        onChange={switchGroup}
                        options={[
                            {
                                value: 'spending',
                                label: (
                                    <>
                                        Spending{' '}
                                        <span className="text-muted-foreground">
                                            ({spending.length})
                                        </span>
                                    </>
                                ),
                            },
                            {
                                value: 'saving',
                                label: (
                                    <>
                                        Saving{' '}
                                        <span className="text-muted-foreground">
                                            ({saving.length})
                                        </span>
                                    </>
                                ),
                            },
                        ]}
                    />

                    {account ? (
                        <>
                            <AccountCard
                                account={account}
                                position={`${index + 1}/${list.length}`}
                                canPrev={index > 0}
                                canNext={index < list.length - 1}
                                onPrev={() =>
                                    setIndex((i) => Math.max(0, i - 1))
                                }
                                onNext={() =>
                                    setIndex((i) =>
                                        Math.min(list.length - 1, i + 1),
                                    )
                                }
                            />

                            <dl className="mt-4 space-y-2.5 text-sm">
                                <Row
                                    label="Account type"
                                    value={meta(account.type).label}
                                />
                                <Row
                                    label="Currency"
                                    value={account.currency}
                                />
                                <Row
                                    label="Last activity"
                                    value={
                                        accountTx[0]
                                            ? shortDate(
                                                  accountTx[0].transaction_date,
                                              )
                                            : '—'
                                    }
                                />
                            </dl>

                            <div className="mt-4 grid grid-cols-3 gap-2">
                                <SmallButton href={`/accounts/${account.id}`}>
                                    Details
                                </SmallButton>
                                <SmallButton
                                    href={`/transactions?account_id=${account.id}`}
                                >
                                    History
                                </SmallButton>
                                <SmallButton href="/transfers/create">
                                    Transfer
                                </SmallButton>
                            </div>

                            <div className="mt-4 h-px bg-border" />
                            <p className="mt-4 text-[11px] font-medium tracking-[0.06em] text-muted-foreground/80 uppercase">
                                Recent transactions
                            </p>
                            {accountTx.length === 0 ? (
                                <p className="py-4 text-sm text-muted-foreground">
                                    No recent activity on this account.
                                </p>
                            ) : (
                                <ul className="mt-2 space-y-1">
                                    {accountTx.map((tx, i) => (
                                        <li
                                            key={tx.id}
                                            className={cn(
                                                i === 2 &&
                                                    accountTx.length === 3 &&
                                                    'opacity-50',
                                            )}
                                        >
                                            <Link
                                                href={`/transactions/${tx.id}`}
                                                className="flex items-center gap-3 rounded-lg py-2 transition-colors hover:bg-muted/60"
                                            >
                                                <RowIcon
                                                    icon={
                                                        tx.type === 'transfer'
                                                            ? ArrowLeftRight
                                                            : History
                                                    }
                                                    color={tx.category?.color}
                                                />
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate text-sm font-medium">
                                                        {tx.description}
                                                    </p>
                                                    <p className="truncate text-xs text-muted-foreground">
                                                        {tx.category?.name ??
                                                            (tx.type ===
                                                            'transfer'
                                                                ? 'Transfer'
                                                                : 'Uncategorized')}
                                                    </p>
                                                </div>
                                                <div className="text-right">
                                                    <p
                                                        className={cn(
                                                            'text-sm font-medium tabular-nums',
                                                            signedAmount(tx) >
                                                                0 &&
                                                                'text-emerald-600 dark:text-emerald-400',
                                                        )}
                                                    >
                                                        {signedAmount(tx) > 0
                                                            ? '+'
                                                            : '-'}
                                                        {formatCurrency(
                                                            Math.abs(tx.amount),
                                                            tx.account.currency,
                                                        )}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {shortDate(
                                                            tx.transaction_date,
                                                        )}
                                                    </p>
                                                </div>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}

                            <Link
                                href={`/transactions?account_id=${account.id}`}
                                className="mt-auto flex h-9 items-center justify-center gap-1.5 rounded-lg border border-border text-sm font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                            >
                                <History className="h-4 w-4" />
                                See All Transactions
                            </Link>
                        </>
                    ) : (
                        <EmptyState
                            action={
                                <WidgetAction
                                    href="/accounts/create"
                                    icon={Plus}
                                >
                                    Add account
                                </WidgetAction>
                            }
                        >
                            No{' '}
                            {group === 'saving'
                                ? 'savings or investment'
                                : 'spending'}{' '}
                            accounts yet.
                        </EmptyState>
                    )}
                </>
            )}
        </Widget>
    );
}

function AccountCard({
    account,
    position,
    canPrev,
    canNext,
    onPrev,
    onNext,
}: {
    account: DashboardAccount;
    position: string;
    canPrev: boolean;
    canNext: boolean;
    onPrev: () => void;
    onNext: () => void;
}) {
    const { icon: Icon, label } = meta(account.type);

    return (
        <div className="relative mt-4 overflow-hidden rounded-2xl border border-border bg-card p-4 shadow-[0_16px_32px_-12px_rgba(14,18,27,0.10)]">
            {/* Faint diagonal panel, echoing a card's printed chip area */}
            <div
                aria-hidden
                className="pointer-events-none absolute -top-6 right-6 h-40 w-24 rotate-[25deg] rounded-2xl border border-border bg-muted/50"
            />
            <div className="relative flex items-center justify-between">
                <div className="flex items-center gap-2">
                    <span className="flex h-8 w-8 items-center justify-center rounded-full bg-primary text-primary-foreground">
                        <Icon className="h-4 w-4" />
                    </span>
                    <StatusBadge tone="green">{label}</StatusBadge>
                </div>
                <span className="font-mono text-xs text-muted-foreground">
                    {account.currency}
                </span>
            </div>

            <p className="relative mt-8 truncate text-sm text-muted-foreground">
                {account.name}
            </p>
            <div className="relative mt-1 flex items-end justify-between gap-2">
                <p
                    className={cn(
                        'truncate text-2xl font-semibold tracking-tight tabular-nums sm:text-[28px]',
                        account.balance < 0 &&
                            'text-rose-600 dark:text-rose-400',
                    )}
                >
                    {formatCurrency(account.balance, account.currency)}
                </p>
                <div className="flex shrink-0 items-center gap-1">
                    <span className="mr-1 text-[11px] text-muted-foreground tabular-nums">
                        {position}
                    </span>
                    <ArrowButton
                        label="Previous account"
                        disabled={!canPrev}
                        onClick={onPrev}
                    >
                        <ChevronLeft className="h-3.5 w-3.5" />
                    </ArrowButton>
                    <ArrowButton
                        label="Next account"
                        disabled={!canNext}
                        onClick={onNext}
                    >
                        <ChevronRight className="h-3.5 w-3.5" />
                    </ArrowButton>
                </div>
            </div>
        </div>
    );
}

function ArrowButton({
    label,
    disabled,
    onClick,
    children,
}: {
    label: string;
    disabled: boolean;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            aria-label={label}
            disabled={disabled}
            onClick={onClick}
            className="flex h-6 w-6 items-center justify-center rounded-md border border-border text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:opacity-40 disabled:hover:bg-transparent"
        >
            {children}
        </button>
    );
}

function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex items-center justify-between gap-3">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium">{value}</dd>
        </div>
    );
}

function SmallButton({
    href,
    children,
}: {
    href: string;
    children: ReactNode;
}) {
    return (
        <Link
            href={href}
            className="flex h-8 items-center justify-center rounded-lg border border-border text-sm font-medium text-muted-foreground shadow-[0_1px_2px_0_rgba(10,13,20,0.03)] transition-colors hover:bg-muted hover:text-foreground"
        >
            {children}
        </Link>
    );
}
