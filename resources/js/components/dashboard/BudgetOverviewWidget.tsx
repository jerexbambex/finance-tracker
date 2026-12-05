import {
    ArrowDownLeft,
    ArrowUpRight,
    BarChart3,
    CalendarClock,
    type LucideIcon,
} from 'lucide-react';
import { type ReactNode } from 'react';
import { Bar, BarChart, CartesianGrid, XAxis, YAxis } from 'recharts';

import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
    type ChartConfig,
} from '@/components/ui/chart';
import { formatCompactCurrency, formatCurrency } from '@/lib/formatCurrency';
import { cn } from '@/lib/utils';

import { type MonthlyTrend } from './types';
import { StatusBadge, Widget } from './widget';

const COLORS = {
    income: 'var(--color-primary)',
    expense: '#47c2ff',
    scheduled: '#7d52f4',
};

const chartConfig = {
    income: { label: 'Income', color: COLORS.income },
    expense: { label: 'Expenses', color: COLORS.expense },
    scheduled: { label: 'Scheduled', color: COLORS.scheduled },
} satisfies ChartConfig;

export interface Delta {
    value: string;
    isPositive: boolean;
}

export function BudgetOverviewWidget({
    trend,
    currency,
    income,
    expenses,
    incomeDelta,
    expenseDelta,
    periodLabel,
    currencyPicker,
}: {
    trend: MonthlyTrend[];
    currency: string;
    income: number;
    expenses: number;
    incomeDelta: Delta | null;
    expenseDelta: Delta | null;
    periodLabel: string;
    currencyPicker?: ReactNode;
}) {
    const data = trend.map((m) => ({
        month: m.month,
        future: m.future,
        income: m.future ? null : (m.income[currency] ?? 0),
        expense: m.future ? null : (m.expense[currency] ?? 0),
        scheduled: m.scheduled[currency] ?? 0,
    }));
    const scheduledTotal = data.reduce((sum, d) => sum + d.scheduled, 0);
    const lastMonth = trend[trend.length - 1]?.month;
    const hasData = data.some(
        (d) => (d.income ?? 0) > 0 || (d.expense ?? 0) > 0 || d.scheduled > 0,
    );

    return (
        <Widget
            icon={BarChart3}
            title="Budget Overview"
            action={
                <div className="flex items-center gap-3">
                    <div className="hidden items-center gap-3 text-xs text-muted-foreground sm:flex">
                        {(
                            Object.keys(
                                chartConfig,
                            ) as (keyof typeof chartConfig)[]
                        ).map((key) => (
                            <span
                                key={key}
                                className="flex items-center gap-1.5"
                            >
                                <span
                                    className="h-2 w-2 rounded-full"
                                    style={{ background: COLORS[key] }}
                                />
                                {chartConfig[key].label}
                            </span>
                        ))}
                    </div>
                    {currencyPicker}
                </div>
            }
        >
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:gap-0 sm:divide-x sm:divide-border">
                <Stat
                    icon={ArrowDownLeft}
                    label="Income"
                    hint={periodLabel}
                    value={formatCurrency(income, currency)}
                    delta={incomeDelta}
                />
                <Stat
                    icon={ArrowUpRight}
                    label="Expenses"
                    hint={periodLabel}
                    value={formatCurrency(expenses, currency)}
                    delta={expenseDelta}
                    className="sm:pl-4"
                />
                <Stat
                    icon={CalendarClock}
                    label="Scheduled"
                    hint={lastMonth ? `through ${lastMonth}` : undefined}
                    value={formatCurrency(scheduledTotal, currency)}
                    className="sm:pl-4"
                />
            </div>

            <div className="mt-4 h-px bg-border" />

            {hasData ? (
                <ChartContainer
                    config={chartConfig}
                    className="mt-4 aspect-auto h-[220px] w-full"
                >
                    <BarChart
                        data={data}
                        barGap={3}
                        margin={{ top: 4, right: 0, left: 0, bottom: 0 }}
                    >
                        <CartesianGrid
                            vertical={false}
                            strokeDasharray="4 4"
                            className="stroke-border"
                        />
                        <XAxis
                            dataKey="month"
                            tickLine={false}
                            axisLine={false}
                            tickMargin={8}
                            tick={({ x, y, payload, index }) => (
                                <text
                                    x={x}
                                    y={(y as number) + 4}
                                    textAnchor="middle"
                                    className={cn(
                                        'fill-muted-foreground text-xs',
                                        data[index]?.future && 'opacity-60',
                                    )}
                                >
                                    {payload.value}
                                    {data[index]?.future ? '*' : ''}
                                </text>
                            )}
                        />
                        <YAxis
                            tickLine={false}
                            axisLine={false}
                            width={44}
                            tickFormatter={(v) =>
                                formatCompactCurrency(v, currency)
                            }
                            className="text-xs"
                        />
                        <ChartTooltip
                            cursor={{ fill: 'var(--color-muted)', radius: 6 }}
                            content={
                                <ChartTooltipContent
                                    formatter={(value, name) => (
                                        <div className="flex w-full items-center justify-between gap-4">
                                            <span className="flex items-center gap-1.5 text-muted-foreground">
                                                <span
                                                    className="h-2 w-2 rounded-full"
                                                    style={{
                                                        background:
                                                            COLORS[
                                                                name as keyof typeof COLORS
                                                            ],
                                                    }}
                                                />
                                                {
                                                    chartConfig[
                                                        name as keyof typeof chartConfig
                                                    ]?.label
                                                }
                                            </span>
                                            <span className="font-medium tabular-nums">
                                                {formatCurrency(
                                                    Number(value),
                                                    currency,
                                                )}
                                            </span>
                                        </div>
                                    )}
                                />
                            }
                        />
                        <Bar
                            dataKey="income"
                            fill={COLORS.income}
                            radius={4}
                            maxBarSize={10}
                        />
                        <Bar
                            dataKey="expense"
                            fill={COLORS.expense}
                            radius={4}
                            maxBarSize={10}
                        />
                        <Bar
                            dataKey="scheduled"
                            fill={COLORS.scheduled}
                            radius={4}
                            maxBarSize={10}
                        />
                    </BarChart>
                </ChartContainer>
            ) : (
                <div className="flex h-[220px] items-center justify-center text-sm text-muted-foreground">
                    No income, spending or scheduled payments yet.
                </div>
            )}
            <p className="mt-2 text-[11px] text-muted-foreground">
                * Forecast months show recurring expenses only.
            </p>
        </Widget>
    );
}

function Stat({
    icon: Icon,
    label,
    hint,
    value,
    delta,
    className,
}: {
    icon: LucideIcon;
    label: string;
    hint?: string;
    value: string;
    delta?: Delta | null;
    className?: string;
}) {
    return (
        <div className={cn('flex min-w-0 items-center gap-3', className)}>
            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-border text-muted-foreground">
                <Icon className="h-5 w-5" />
            </span>
            <div className="min-w-0">
                <p
                    className="truncate text-[11px] font-medium tracking-[0.04em] text-muted-foreground uppercase"
                    title={hint}
                >
                    {label}
                </p>
                <div className="flex items-center gap-1.5">
                    <span className="truncate text-base font-semibold tabular-nums">
                        {value}
                    </span>
                    {delta && (
                        <StatusBadge tone={delta.isPositive ? 'green' : 'red'}>
                            {delta.value}
                        </StatusBadge>
                    )}
                </div>
            </div>
        </div>
    );
}
