import { Head, Link } from '@inertiajs/react';
import { TrendingUp, TrendingDown, Wallet, AlertTriangle, LineChart } from 'lucide-react';
import { useMemo, useState } from 'react';
import { AreaChart, Area, XAxis, YAxis, CartesianGrid, ReferenceLine, ResponsiveContainer, Tooltip } from 'recharts';

import { KravioCard } from '@/components/dashboard/KravioCard';
import { KravioKPICard } from '@/components/dashboard/KravioKPICard';
import { PageTitle } from '@/components/page-title';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency, formatCompactCurrency } from '@/lib/formatCurrency';

interface Point {
  date: string;
  label: string;
  balance: number;
}

interface Milestone {
  start: number;
  day30: number;
  day60: number;
  day90: number;
}

interface ScheduledEvent {
  date: string;
  description: string;
  account: string;
  amount: number;
  /** Projected balance right after this payment. */
  balance: number;
}

interface Props {
  timelines: Record<string, Point[]>;
  upcoming?: Record<string, ScheduledEvent[]>;
  milestones: Record<string, Milestone>;
  horizon: number;
  currencies: Record<string, { symbol: string; label: string }>;
}

export default function Index({ timelines, milestones, upcoming = {} }: Props) {
  const available = Object.keys(timelines);
  const [currency, setCurrency] = useState(available[0] ?? 'USD');

  const points = useMemo(() => timelines[currency] ?? [], [timelines, currency]);
  const milestone = milestones[currency];
  const events = upcoming[currency] ?? [];
  const balances = points.map((p) => p.balance);
  const yPad = balances.length ? (Math.max(...balances) - Math.min(...balances)) * 0.15 : 0;
  // Compact labels ($1.8M) collapse to one value when the balance only
  // moves a little; switch to whole amounts then.
  const spread = balances.length ? Math.max(...balances) - Math.min(...balances) : 0;
  const peak = balances.length ? Math.max(...balances.map(Math.abs)) : 0;
  const axisLabel = (v: number) =>
    peak > 0 && spread / peak < 0.05
      ? formatCurrency(Math.round(v), currency).replace(/\.00$/, '')
      : formatCompactCurrency(v, currency);
  const chartPoints = points.map((p) => ({ ...p, ts: new Date(p.date + 'T00:00:00').getTime() }));

  const lowestPoint = useMemo(
    () => (points.length ? Math.min(...points.map((p) => p.balance)) : 0),
    [points],
  );
  const goesNegative = lowestPoint < 0;

  if (available.length === 0) {
    return (
      <AppLayout>
        <Head title="Cash Flow Projection" />
        <div className="mx-auto w-full max-w-[1360px] flex-1 space-y-6 p-4 sm:p-6 lg:px-8">
          <PageTitle icon={LineChart} title="Cash Flow Projection" />
          <KravioCard pattern innerClassName="items-center text-center py-12">
            <Wallet className="h-12 w-12 mx-auto text-muted-foreground/60 mb-3" />
            <h3 className="text-sm font-semibold text-foreground">No projection available yet</h3>
            <p className="text-xs text-muted-foreground mt-1 max-w-sm mx-auto">
              Add active accounts and recurring income/expenses to forecast your 90-day balance.
            </p>
          </KravioCard>
        </div>
      </AppLayout>
    );
  }

  return (
    <AppLayout>
      <Head title="Cash Flow Projection" />

      <div className="mx-auto w-full max-w-[1360px] flex-1 space-y-6 p-4 sm:p-6 lg:px-8">
        {/* ── Kravio Header ────────────────────────────────────────────── */}
        <div className="flex flex-col sm:flex-row justify-between sm:items-center gap-4 animate-rise">
          <div>
            <PageTitle icon={LineChart} title="Cash Flow Projection">
              90-day balance forecast driven by recurring bills, income schedules, and account balances.
            </PageTitle>
          </div>

          {available.length > 1 && (
            <Select value={currency} onValueChange={setCurrency}>
              <SelectTrigger className="h-8 w-28 text-xs font-medium">
                <SelectValue />
              </SelectTrigger>
              <SelectContent align="end">
                {available.map((c) => (
                  <SelectItem key={c} value={c} className="text-xs font-medium">{c}</SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
        </div>

        {/* ── Kravio Milestone KPI Cards ───────────────────────────────── */}
        {milestone && (
          <div className="grid gap-3 grid-cols-1 sm:grid-cols-2 lg:grid-cols-4">
            <KravioKPICard
              index={0}
              title="Current Balance"
              value={formatCurrency(milestone.start, currency)}
              icon={Wallet}
              iconColorClass="bg-primary/10 text-primary"
              subtitle="Starting runway"
            />
            <KravioKPICard
              index={1}
              title="30-Day Outlook"
              value={formatCurrency(milestone.day30, currency)}
              icon={milestone.day30 >= milestone.start ? TrendingUp : TrendingDown}
              iconColorClass={milestone.day30 >= milestone.start ? 'bg-emerald-500/10 text-emerald-600' : 'bg-rose-500/10 text-rose-600'}
              delta={{
                value: `${milestone.day30 >= milestone.start ? '+' : ''}${formatCurrency(milestone.day30 - milestone.start, currency)}`,
                isPositive: milestone.day30 >= milestone.start,
                label: 'vs. today',
              }}
            />
            <KravioKPICard
              index={2}
              title="60-Day Outlook"
              value={formatCurrency(milestone.day60, currency)}
              icon={milestone.day60 >= milestone.start ? TrendingUp : TrendingDown}
              iconColorClass={milestone.day60 >= milestone.start ? 'bg-emerald-500/10 text-emerald-600' : 'bg-rose-500/10 text-rose-600'}
              delta={{
                value: `${milestone.day60 >= milestone.start ? '+' : ''}${formatCurrency(milestone.day60 - milestone.start, currency)}`,
                isPositive: milestone.day60 >= milestone.start,
                label: 'vs. today',
              }}
            />
            <KravioKPICard
              index={3}
              title="90-Day Outlook"
              value={formatCurrency(milestone.day90, currency)}
              icon={milestone.day90 >= milestone.start ? TrendingUp : TrendingDown}
              iconColorClass={milestone.day90 >= milestone.start ? 'bg-emerald-500/10 text-emerald-600' : 'bg-rose-500/10 text-rose-600'}
              delta={{
                value: `${milestone.day90 >= milestone.start ? '+' : ''}${formatCurrency(milestone.day90 - milestone.start, currency)}`,
                isPositive: milestone.day90 >= milestone.start,
                label: 'vs. today',
              }}
            />
          </div>
        )}

        {/* ── Warning Banner if cash flow goes negative ────────────────── */}
        {goesNegative && (
          <div className="animate-rise rounded-xl bg-rose-500/10 border border-rose-500/20 p-3.5 flex items-center gap-3 text-xs text-rose-700 dark:text-rose-300">
            <AlertTriangle className="h-4 w-4 shrink-0 text-rose-600" />
            <p className="font-medium">
              Warning: Projected cash flow dips below zero to{' '}
              <span className="font-mono font-bold">{formatCurrency(lowestPoint, currency)}</span> during this period.
            </p>
          </div>
        )}

        <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
          <section className="rounded-2xl border border-border bg-card p-4 sm:p-5">
            <div className="flex items-start justify-between gap-3">
              <div>
                <h3 className="text-base font-medium text-foreground">Projected balance</h3>
                <p className="text-xs text-muted-foreground">Steps on each scheduled payment over the next 90 days</p>
              </div>
            </div>

            <div className="mt-4 h-[320px] w-full">
              <ResponsiveContainer width="100%" height="100%">
                <AreaChart data={chartPoints} margin={{ top: 12, right: 10, left: 0, bottom: 0 }}>
                  <defs>
                    <linearGradient id="cashFlowGrad" x1="0" y1="0" x2="0" y2="1">
                      <stop offset="5%" stopColor="var(--color-primary)" stopOpacity={0.22} />
                      <stop offset="95%" stopColor="var(--color-primary)" stopOpacity={0} />
                    </linearGradient>
                  </defs>
                  <CartesianGrid vertical={false} strokeDasharray="3 3" className="stroke-border/60" />
                  <XAxis
                    dataKey="ts"
                    type="number"
                    scale="time"
                    domain={['dataMin', 'dataMax']}
                    tickFormatter={(ts) => new Date(ts).toLocaleDateString(undefined, { month: 'short', day: 'numeric' })}
                    tickLine={false}
                    axisLine={false}
                    tickMargin={10}
                    minTickGap={24}
                    className="text-xs fill-muted-foreground"
                  />
                  <YAxis
                    tickLine={false}
                    axisLine={false}
                    width={peak > 0 && spread / peak < 0.05 ? 96 : 72}
                    // Zoom to the range the balance actually moves in; from $0
                    // small bills vanish against a large balance.
                    domain={goesNegative ? ['auto', 'auto'] : [(min: number) => Math.max(0, min - (yPad || Math.abs(min) * 0.01)), (max: number) => max + (yPad || Math.abs(max) * 0.01)]}
                    tickFormatter={axisLabel}
                    className="text-xs fill-muted-foreground"
                  />
                  {goesNegative && <ReferenceLine y={0} stroke="#ef4444" strokeDasharray="3 3" strokeWidth={1} />}
                  <Tooltip
                    content={({ active, payload }) => {
                      if (active && payload && payload.length) {
                        const point = payload[0].payload as Point & { ts: number };
                        return (
                          <div className="rounded-lg border border-border bg-card p-2.5 text-xs shadow-md">
                            <p className="text-muted-foreground">
                              {new Date(point.ts).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric' })}
                            </p>
                            <p className="mt-0.5 font-medium text-foreground tabular-nums">{formatCurrency(point.balance, currency)}</p>
                          </div>
                        );
                      }
                      return null;
                    }}
                  />
                  <Area
                    type="stepAfter"
                    dataKey="balance"
                    stroke="var(--color-primary)"
                    strokeWidth={2}
                    fill="url(#cashFlowGrad)"
                    baseValue="dataMin"
                    dot={false}
                    activeDot={{ r: 4, strokeWidth: 2, stroke: '#ffffff' }}
                  />
                </AreaChart>
              </ResponsiveContainer>
            </div>
          </section>

          <section className="self-start overflow-hidden rounded-2xl border border-border bg-card">
            <div className="flex items-center justify-between gap-3 px-4 pt-4 pb-3">
              <h3 className="text-base font-medium text-foreground">Scheduled</h3>
              <Link href="/recurring-transactions" className="text-xs font-medium text-primary hover:underline">
                Manage
              </Link>
            </div>
            <div className="bg-muted px-4 py-1.5 text-[11px] font-medium tracking-[0.06em] text-muted-foreground uppercase">Next payments</div>
            {events.length === 0 ? (
              <p className="px-4 py-10 text-center text-sm text-muted-foreground">Nothing scheduled. Add recurring bills or income to see them here.</p>
            ) : (
              <ul className="max-h-[360px] divide-y divide-border overflow-y-auto">
                {events.map((e, i) => {
                  const d = new Date(e.date + 'T00:00:00');
                  const isIn = e.amount > 0;
                  return (
                    <li key={`${e.date}-${i}`} className="flex items-center gap-3 px-4 py-2.5">
                      <span className="flex h-10 w-10 shrink-0 flex-col items-center justify-center rounded-[10px] border border-border leading-none">
                        <span className="text-[10px] font-medium text-muted-foreground uppercase">{d.toLocaleDateString(undefined, { month: 'short' })}</span>
                        <span className="mt-0.5 text-sm font-medium text-foreground tabular-nums">{d.getDate()}</span>
                      </span>
                      <span className="min-w-0 flex-1">
                        <span className="block truncate text-sm font-medium text-foreground">{e.description}</span>
                        <span className="block truncate text-xs text-muted-foreground">{e.account}</span>
                      </span>
                      <span className="shrink-0 text-right tabular-nums">
                        <span className={`block text-sm font-medium ${isIn ? 'text-emerald-600 dark:text-emerald-400' : 'text-foreground'}`}>
                          {isIn ? '+' : '-'}
                          {formatCurrency(Math.abs(e.amount), currency)}
                        </span>
                        <span className={`block text-xs ${e.balance < 0 ? 'text-rose-600' : 'text-muted-foreground'}`}>{formatCurrency(e.balance, currency)}</span>
                      </span>
                    </li>
                  );
                })}
              </ul>
            )}
          </section>
        </div>
      </div>
    </AppLayout>
  );
}
