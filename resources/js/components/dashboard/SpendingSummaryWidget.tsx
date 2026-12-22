import { Link } from '@inertiajs/react';
import {
    Info,
    PieChart as PieIcon,
    ShieldCheck,
    TriangleAlert,
} from 'lucide-react';
import { type ReactNode } from 'react';
import { Cell, Pie, PieChart } from 'recharts';

import { formatCurrency } from '@/lib/formatCurrency';
import { cn } from '@/lib/utils';

import { type CategorySpending, type SafeToSpend } from './types';
import { EmptyState, Widget } from './widget';

// Fixed palette rather than category colors: user-picked colors often
// cluster (several reds), which turns the arc into one undivided block.
const PALETTE = [
    'var(--color-primary)',
    '#47c2ff',
    '#7d52f4',
    '#fb923c',
    '#f43f5e',
];
const OTHERS_COLOR = 'var(--color-border)';

export function SpendingSummaryWidget({
    categories,
    totalSpend,
    currency,
    periodLabel,
    safeToSpend,
    rangePicker,
}: {
    categories: CategorySpending[];
    totalSpend: number;
    currency: string;
    periodLabel: string;
    safeToSpend: SafeToSpend | null;
    rangePicker?: ReactNode;
}) {
    const inCurrency = categories.filter((c) => c.currency === currency);
    const top = inCurrency
        .slice(0, 2)
        .map((c, i) => ({ ...c, color: PALETTE[i] }));
    const others = Math.max(
        0,
        totalSpend - top.reduce((s, c) => s + c.amount, 0),
    );
    const slices = [
        ...top.map((c) => ({ name: c.name, value: c.amount, color: c.color })),
        ...(others > 0.005
            ? [{ name: 'Others', value: others, color: OTHERS_COLOR }]
            : []),
    ];

    return (
        <Widget icon={PieIcon} title="Spending Summary" action={rangePicker}>
            {totalSpend <= 0 ? (
                <EmptyState>No spending recorded {periodLabel}.</EmptyState>
            ) : (
                <>
                    <div className="relative mx-auto h-[120px] w-full max-w-[260px]">
                        <PieChart width={260} height={130} className="mx-auto">
                            <Pie
                                data={slices}
                                dataKey="value"
                                cx="50%"
                                cy={124}
                                startAngle={180}
                                endAngle={0}
                                innerRadius={92}
                                outerRadius={116}
                                paddingAngle={2}
                                cornerRadius={6}
                                stroke="none"
                                isAnimationActive={false}
                            >
                                {slices.map((s) => (
                                    <Cell key={s.name} fill={s.color} />
                                ))}
                            </Pie>
                        </PieChart>
                        <div className="absolute inset-x-0 bottom-0 text-center">
                            <p className="text-[11px] font-medium tracking-[0.06em] text-muted-foreground uppercase">
                                Spend
                            </p>
                            <p className="text-xl font-semibold tracking-tight tabular-nums">
                                {formatCurrency(totalSpend, currency)}
                            </p>
                        </div>
                    </div>

                    <div className="mt-4 h-px bg-border" />

                    <div className="mt-4 grid grid-cols-3 divide-x divide-border text-center">
                        {top.map((c) => (
                            <Breakdown
                                key={c.name}
                                label={c.name}
                                color={c.color}
                                value={formatCurrency(c.amount, currency)}
                            />
                        ))}
                        {Array.from({
                            length: Math.max(0, 2 - top.length),
                        }).map((_, i) => (
                            <Breakdown
                                key={`empty-${i}`}
                                label="—"
                                color="var(--color-muted)"
                                value="—"
                            />
                        ))}
                        <Breakdown
                            label="Others"
                            color={OTHERS_COLOR}
                            value={formatCurrency(others, currency)}
                        />
                    </div>
                </>
            )}

            {safeToSpend && <SafeToSpendNote data={safeToSpend} />}
        </Widget>
    );
}

function Breakdown({
    label,
    color,
    value,
}: {
    label: string;
    color: string;
    value: string;
}) {
    return (
        <div className="min-w-0 px-2">
            <span
                className="mx-auto mb-1.5 block h-1.5 w-6 rounded-full"
                style={{ background: color }}
            />
            <p className="truncate text-xs text-muted-foreground" title={label}>
                {label}
            </p>
            <p className="truncate text-sm font-semibold tabular-nums">
                {value}
            </p>
        </div>
    );
}

function SafeToSpendNote({ data }: { data: SafeToSpend }) {
    const available = data.available;
    const short = available !== null && available < 0;
    const Icon = short ? TriangleAlert : ShieldCheck;

    return (
        <Link
            href="/budgets"
            className={cn(
                'mt-4 flex items-center gap-2 rounded-lg border px-3 py-2 text-xs transition-colors hover:bg-muted/60',
                short
                    ? 'border-rose-200 text-rose-700 dark:border-rose-500/30 dark:text-rose-400'
                    : 'border-border text-muted-foreground',
            )}
        >
            <Icon className="h-3.5 w-3.5 shrink-0" />
            <span className="flex-1">
                {available === null ? (
                    <>Set a budget for the month to see what's safe to spend.</>
                ) : short ? (
                    <>
                        {data.set_aside > 0
                            ? 'Counting the bills still due, you are over budget by '
                            : 'You are over budget by '}
                        <strong className="font-semibold">
                            {formatCurrency(Math.abs(available), data.currency)}
                        </strong>
                        .
                    </>
                ) : (
                    <>
                        Safe to spend{' '}
                        <strong className="font-semibold text-foreground">
                            {formatCurrency(available, data.currency)}
                        </strong>{' '}
                        until month end, about{' '}
                        {formatCurrency(data.per_day ?? 0, data.currency)} a
                        day.{' '}
                        {data.set_aside > 0
                            ? "It's your budget left, less what the bills still due need."
                            : "It's your budget left."}
                    </>
                )}
            </span>
            <Info className="h-3.5 w-3.5 shrink-0 opacity-60" />
        </Link>
    );
}
