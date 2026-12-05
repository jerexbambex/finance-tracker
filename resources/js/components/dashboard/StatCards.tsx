import { Link } from '@inertiajs/react';
import { ArrowUpRight, Wallet } from 'lucide-react';
import { type ReactNode } from 'react';
import { Area, AreaChart } from 'recharts';

import { cn } from '@/lib/utils';

import { type Delta } from './BudgetOverviewWidget';
import { StatusBadge } from './widget';

const cardClass =
    'flex min-w-0 flex-col rounded-2xl border border-border bg-card p-4 shadow-[0_1px_2px_0_rgba(10,13,20,0.03)] sm:p-5';

/** "Total Expenses" tile: a sparkline of monthly spend top-right, the figure below. */
export function SpendStatCard({
    title,
    value,
    delta,
    series,
    color = '#47c2ff',
}: {
    title: string;
    value: string;
    delta: Delta | null;
    series: number[];
    color?: string;
}) {
    const data = series.map((v, i) => ({ i, v }));
    const hasSeries = series.some((v) => v > 0);

    return (
        <div className={cardClass}>
            <div className="flex items-start justify-between gap-3">
                <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-border text-muted-foreground">
                    <ArrowUpRight className="h-5 w-5" />
                </span>
                {hasSeries && (
                    <AreaChart
                        width={88}
                        height={36}
                        data={data}
                        margin={{ top: 2, right: 2, bottom: 2, left: 2 }}
                    >
                        <defs>
                            <linearGradient
                                id="spend-spark"
                                x1="0"
                                y1="0"
                                x2="0"
                                y2="1"
                            >
                                <stop
                                    offset="0%"
                                    stopColor={color}
                                    stopOpacity={0.25}
                                />
                                <stop
                                    offset="100%"
                                    stopColor={color}
                                    stopOpacity={0}
                                />
                            </linearGradient>
                        </defs>
                        <Area
                            type="monotone"
                            dataKey="v"
                            stroke={color}
                            strokeWidth={1.5}
                            fill="url(#spend-spark)"
                            isAnimationActive={false}
                        />
                    </AreaChart>
                )}
            </div>
            <p className="mt-4 text-sm text-muted-foreground">{title}</p>
            <div className="mt-1 flex items-center gap-2">
                <span className="truncate text-2xl font-semibold tracking-tight tabular-nums">
                    {value}
                </span>
                {delta && (
                    <StatusBadge tone={delta.isPositive ? 'green' : 'red'}>
                        {delta.value}
                    </StatusBadge>
                )}
            </div>
        </div>
    );
}

/** "Total Balance" tile with the currency switcher and a per-currency breakdown. */
export function BalanceStatCard({
    title,
    value,
    negative,
    subtitle,
    picker,
    children,
}: {
    title: string;
    value: string;
    negative: boolean;
    subtitle: string;
    picker?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <div className={cardClass}>
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="flex items-center gap-1.5 text-sm text-muted-foreground">
                        <Wallet className="h-4 w-4" />
                        {title}
                    </p>
                    <p
                        className={cn(
                            'mt-1 truncate text-2xl font-semibold tracking-tight tabular-nums',
                            negative && 'text-rose-600 dark:text-rose-400',
                        )}
                    >
                        {value}
                    </p>
                </div>
                {picker}
            </div>
            {children}
            <div className="mt-auto flex items-center justify-between gap-2 pt-3 text-xs text-muted-foreground">
                <span className="truncate">{subtitle}</span>
                <Link
                    href="/net-worth"
                    className="shrink-0 font-medium text-primary hover:underline"
                >
                    Net worth →
                </Link>
            </div>
        </div>
    );
}
