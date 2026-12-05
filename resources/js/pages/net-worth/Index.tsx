import { Head, Link, router } from '@inertiajs/react';
import { Landmark } from 'lucide-react';
import { AreaChart, Area, XAxis, YAxis, CartesianGrid, ResponsiveContainer, Tooltip } from 'recharts';

import { KravioCard } from '@/components/dashboard/KravioCard';
import { KravioKPICard } from '@/components/dashboard/KravioKPICard';
import { PageTitle } from '@/components/page-title';
import { Badge } from '@/components/ui/badge';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency, formatCompactCurrency } from '@/lib/formatCurrency';

interface TrendPoint {
  date: string;
  netWorth: number;
}

interface AccountRow {
  id: string;
  name: string;
  type: string;
  currency: string;
  balance: number;
  /** Balance in the base currency; null when there's no exchange rate. */
  converted: number | null;
}

interface Props {
  accounts?: AccountRow[];
  trend: TrendPoint[];
  currentTotal: number;
  currentByCurrency: Record<string, number>;
  baseCurrency: string;
  excludedCurrencies: string[];
  range: 30 | 90 | 365;
}

const RANGE_LABELS: Record<number, string> = { 30: '30 days', 90: '90 days', 365: '1 year' };

export default function Index({ accounts = [], trend, currentTotal, currentByCurrency, baseCurrency, excludedCurrencies, range }: Props) {
  const chartData = trend.map((point) => ({
    ...point,
    label: new Date(point.date).toLocaleDateString('en-US', { month: 'short', day: 'numeric' }),
  }));

  const first = trend[0];
  const changeAmount = first ? currentTotal - first.netWorth : 0;
  const changePercent = first && first.netWorth !== 0 ? (changeAmount / Math.abs(first.netWorth)) * 100 : null;
  const isUp = changeAmount >= 0;

  const formatAxis = (value: number) => formatCompactCurrency(value, baseCurrency);

  const setRange = (value: string) => {
    router.get('/net-worth', { range: value }, { preserveScroll: true, preserveState: true });
  };

  const currencyEntries = Object.entries(currentByCurrency);
  // Every held currency lacks a rate to the base: the total is a meaningless 0.
  const noneConverted = currencyEntries.length > 0 && currencyEntries.every(([c]) => excludedCurrencies.includes(c));

  const assets = accounts.filter((a) => a.balance >= 0).sort((a, b) => (b.converted ?? 0) - (a.converted ?? 0));
  const liabilities = accounts.filter((a) => a.balance < 0).sort((a, b) => (a.converted ?? 0) - (b.converted ?? 0));
  // Totals in the base currency. If some accounts have no rate, fall back
  // to native totals when they share one currency, rather than showing 0.
  const panelTotal = (rows: AccountRow[]) => {
    const converted = rows.filter((a) => a.converted !== null);
    if (converted.length === rows.length) {
      return { amount: Math.abs(converted.reduce((s, a) => s + (a.converted ?? 0), 0)), currency: baseCurrency, partial: false };
    }
    const currencies = new Set(rows.map((a) => a.currency));
    if (currencies.size === 1) {
      return { amount: Math.abs(rows.reduce((s, a) => s + a.balance, 0)), currency: rows[0].currency, partial: false };
    }
    return { amount: Math.abs(converted.reduce((s, a) => s + (a.converted ?? 0), 0)), currency: baseCurrency, partial: true };
  };
  const shareOf = (a: AccountRow, rows: AccountRow[], total: { amount: number; currency: string }) => {
    if (total.amount <= 0) return null;
    const value = total.currency === baseCurrency ? a.converted : a.currency === total.currency ? a.balance : null;
    return value === null ? null : Math.abs(value) / total.amount;
  };
  const assetTotal = panelTotal(assets);
  const liabilityTotal = panelTotal(liabilities);

  return (
    <AppLayout>
      <Head title="Net Worth" />

      <div className="mx-auto w-full max-w-[1360px] flex-1 space-y-6 p-4 sm:p-6 lg:px-8">
        {/* ── Kravio Header ────────────────────────────────────────────── */}
        <div className="flex flex-col sm:flex-row justify-between sm:items-center gap-4 animate-rise">
          <div>
            <PageTitle icon={Landmark} title="Net Worth Valuation">
              Historical valuation and aggregate net worth across all your holdings.
            </PageTitle>
          </div>

          <div className="flex items-center gap-2">
            <Select value={String(range)} onValueChange={setRange}>
              <SelectTrigger className="h-8 w-32 text-xs font-medium">
                <SelectValue />
              </SelectTrigger>
              <SelectContent align="end">
                {Object.entries(RANGE_LABELS).map(([value, label]) => (
                  <SelectItem key={value} value={value} className="text-xs">{label}</SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        </div>

        {/* ── Kravio Top Cards ─────────────────────────────────────────── */}
        <div className="grid gap-4 grid-cols-1 md:grid-cols-3">
          <KravioKPICard
            index={0}
            title="Total Net Worth"
            value={formatCurrency(currentTotal, baseCurrency)}
            icon={Landmark}
            iconColorClass="bg-primary/10 text-primary"
            delta={first ? {
              value: `${isUp ? '+' : ''}${formatCurrency(changeAmount, baseCurrency)} (${isUp ? '+' : ''}${changePercent?.toFixed(1) ?? '0'}%)`,
              isPositive: isUp,
              label: `over ${RANGE_LABELS[range]}`,
            } : undefined}
            className="md:col-span-2"
          />

          <KravioCard pattern className="animate-rise [animation-delay:120ms]" innerClassName="p-4 sm:p-5 flex flex-col justify-between h-full">
            <div>
              <div className="flex items-center justify-between pb-2 border-b border-border/40">
                <span className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Currency Breakdown</span>
                <Badge variant="outline" className="text-[10px]">{baseCurrency} Base</Badge>
              </div>

              <div className="mt-3 space-y-2">
                {currencyEntries.map(([curr, total]) => (
                  <div key={curr} className="flex items-center justify-between text-xs">
                    <span className="font-medium text-foreground">{curr}</span>
                    <span className="font-mono font-semibold tabular-nums text-foreground">{formatCurrency(total, curr)}</span>
                  </div>
                ))}
              </div>
            </div>

            {excludedCurrencies.length > 0 && (
              <p className="mt-3 pt-2 border-t border-border/40 text-[10px] text-muted-foreground">
                * Excludes {excludedCurrencies.join(', ')} (no active exchange rate).
              </p>
            )}
          </KravioCard>
        </div>

        {/* ── Kravio Valuation Trend Area Chart ────────────────────────── */}
        <KravioCard pattern className="animate-rise [animation-delay:180ms]" innerClassName="p-4 sm:p-6">
          <div className="flex items-center justify-between pb-3 border-b border-border/40">
            <div>
              <h3 className="text-sm font-semibold text-foreground">Net Worth Trajectory</h3>
              <p className="text-xs text-muted-foreground">Historical portfolio valuation in {baseCurrency}</p>
            </div>
            <div className="flex items-center gap-2">
              <span className="h-2 w-2 rounded-full bg-primary" />
              <span className="text-xs font-medium text-foreground">Valuation</span>
            </div>
          </div>

          <div className="relative mt-4 h-[300px] w-full">
            {noneConverted && (
              <div className="absolute inset-0 z-10 flex items-center justify-center p-6">
                <p className="max-w-sm rounded-xl border border-border bg-card px-4 py-3 text-center text-sm text-muted-foreground shadow-sm">
                  No exchange rate for {excludedCurrencies.join(', ')} to {baseCurrency} yet, so there&rsquo;s nothing to chart. Rates update daily, or change your
                  net worth currency in <Link href="/settings/profile" className="font-medium text-primary hover:underline">Settings</Link>.
                </p>
              </div>
            )}
            <ResponsiveContainer width="100%" height="100%">
              <AreaChart data={chartData} margin={{ top: 12, right: 10, left: 0, bottom: 0 }}>
                <defs>
                  <linearGradient id="kravioNetWorth" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="5%" stopColor="var(--color-primary)" stopOpacity={0.25} />
                    <stop offset="95%" stopColor="var(--color-primary)" stopOpacity={0.0} />
                  </linearGradient>
                </defs>
                <CartesianGrid vertical={false} strokeDasharray="3 3" className="stroke-border/40" />
                <XAxis dataKey="label" tickLine={false} axisLine={false} tickMargin={10} className="text-xs font-medium fill-muted-foreground" />
                <YAxis tickLine={false} axisLine={false} width={65} tickFormatter={formatAxis} className="text-xs font-mono fill-muted-foreground" />
                <Tooltip
                  content={({ active, payload }) => {
                    if (active && payload && payload.length) {
                      const point = payload[0].payload;
                      return (
                        <div className="rounded-lg border border-border/70 bg-card p-2.5 shadow-md text-xs">
                          <p className="font-semibold text-foreground">{point.label}</p>
                          <p className="font-mono font-bold text-primary mt-0.5">
                            {formatCurrency(point.netWorth, baseCurrency)}
                          </p>
                        </div>
                      );
                    }
                    return null;
                  }}
                />
                <Area
                  type="monotone"
                  dataKey="netWorth"
                  stroke="var(--color-primary)"
                  strokeWidth={2.5}
                  fill="url(#kravioNetWorth)"
                  dot={false}
                  activeDot={{ r: 5, strokeWidth: 2, stroke: '#ffffff' }}
                />
              </AreaChart>
            </ResponsiveContainer>
          </div>
        </KravioCard>

        {/* ── Assets & liabilities by account ─────────────────────────── */}
        {accounts.length > 0 && (
          <section className="grid gap-4 lg:grid-cols-2">
            {(
              [
                ['Assets', assets, assetTotal, 'bg-primary'],
                ['Liabilities', liabilities, liabilityTotal, 'bg-rose-500'],
              ] as const
            ).map(([label, rows, total, bar]) => (
              <div key={label} className="overflow-hidden rounded-2xl border border-border bg-card">
                <div className="flex items-baseline justify-between gap-3 px-4 pt-4 pb-3 sm:px-5">
                  <h3 className="text-base font-medium text-foreground">{label}</h3>
                  <span className="text-right">
                    <span className="block text-lg font-medium tracking-tight text-foreground tabular-nums">{formatCurrency(total.amount, total.currency)}</span>
                    {total.partial && <span className="block text-xs text-muted-foreground">excludes accounts without a rate</span>}
                  </span>
                </div>
                <div className="bg-muted px-4 py-1.5 text-[11px] font-medium tracking-[0.06em] text-muted-foreground uppercase sm:px-5">
                  {rows.length} {rows.length === 1 ? 'account' : 'accounts'}
                </div>
                {rows.length === 0 ? (
                  <p className="px-5 py-8 text-center text-sm text-muted-foreground">
                    {label === 'Liabilities' ? 'No negative balances. Nice.' : 'No accounts with a positive balance.'}
                  </p>
                ) : (
                  <ul className="divide-y divide-border">
                    {rows.map((a) => {
                      const share = shareOf(a, rows, total);
                      return (
                        <li key={a.id} className="px-4 py-3 sm:px-5">
                          <div className="flex items-center justify-between gap-3 text-sm">
                            <Link href={`/accounts/${a.id}`} className="min-w-0 truncate font-medium text-foreground hover:text-primary">
                              {a.name}
                              <span className="ml-1.5 text-xs font-normal text-muted-foreground capitalize">{a.type.replace('_', ' ')}</span>
                            </Link>
                            <span className="shrink-0 text-right tabular-nums">
                              <span className="block font-medium text-foreground">{formatCurrency(Math.abs(a.balance), a.currency)}</span>
                              {a.currency !== baseCurrency && (
                                <span className="block text-xs text-muted-foreground">
                                  {a.converted === null ? 'no rate' : `≈ ${formatCurrency(Math.abs(a.converted), baseCurrency)}`}
                                </span>
                              )}
                            </span>
                          </div>
                          <div className="mt-2 flex items-center gap-2">
                            <span className="h-1.5 flex-1 overflow-hidden rounded-full bg-muted">
                              <span className={`block h-full rounded-full ${bar}`} style={{ width: `${(share ?? 0) * 100}%` }} />
                            </span>
                            <span className="w-10 text-right text-xs text-muted-foreground tabular-nums">{share === null ? '—' : `${Math.round(share * 100)}%`}</span>
                          </div>
                        </li>
                      );
                    })}
                  </ul>
                )}
              </div>
            ))}
          </section>
        )}
      </div>
    </AppLayout>
  );
}
