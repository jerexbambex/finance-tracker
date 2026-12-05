import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Lightbulb } from 'lucide-react';
import { useState } from 'react';

import { PageTitle } from '@/components/page-title';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/formatCurrency';

interface Recommendation {
  category_id: string;
  category_name: string;
  category_color?: string | null;
  avg_spending: number;
  recommended_amount: number;
  currency: string;
  monthly?: Array<{ month: string; amount: number }>;
  has_budget: boolean;
}

interface Props {
  recommendations: Recommendation[];
}

export default function Recommendations({ recommendations }: Props) {
  const [applying, setApplying] = useState<string | null>(null);

  const handleApply = (rec: Recommendation) => {
    setApplying(rec.category_id);
    router.post(
      '/budgets/recommendations/apply',
      { category_id: rec.category_id, amount: rec.recommended_amount, currency: rec.currency },
      { preserveScroll: true, onFinish: () => setApplying(null) },
    );
  };

  return (
    <AppLayout breadcrumbs={[{ title: 'Budgets', href: '/budgets' }, { title: 'Suggestions', href: '/budgets/recommendations' }]}>
      <Head title="Budget suggestions" />

      <div className="mx-auto w-full max-w-[1360px] flex-1 space-y-6 p-4 sm:p-6 lg:px-8">
        <div>
          <Link
            href="/budgets"
            className="inline-flex items-center gap-1.5 py-1 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground"
          >
            <ArrowLeft className="h-4 w-4" />
            Back to Budgets
          </Link>
          <div className="mt-3 border-b border-border pb-5">
            <PageTitle icon={Lightbulb} title="Budget suggestions">
              For categories without a budget this month: your average over the last three full months, plus 10% headroom.
            </PageTitle>
          </div>
        </div>

        {recommendations.length === 0 ? (
          <div className="flex flex-col items-center rounded-2xl border border-dashed border-border px-6 py-16 text-center">
            <span className="flex h-12 w-12 items-center justify-center rounded-full border border-border text-muted-foreground">
              <Lightbulb className="h-6 w-6" />
            </span>
            <h3 className="mt-3 text-sm font-medium text-foreground">Nothing to suggest right now</h3>
            <p className="mt-1 max-w-sm text-sm text-muted-foreground">
              Either every category you spend in already has a budget this month, or there isn&rsquo;t a full month of spending yet.
            </p>
            <Button asChild variant="outline" className="mt-4 h-9 rounded-[10px]">
              <Link href="/budgets">See your budgets</Link>
            </Button>
          </div>
        ) : (
          <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            {recommendations.map((rec) => {
              const months = rec.monthly ?? [];
              const peak = Math.max(rec.recommended_amount, ...months.map((m) => m.amount));
              const color = rec.category_color || 'var(--color-primary)';
              return (
                <div key={rec.category_id} className="flex flex-col rounded-2xl border border-border bg-card p-4 sm:p-5">
                  <div className="flex items-center gap-2.5">
                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border" aria-hidden>
                      <span className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: color }} />
                    </span>
                    <h3 className="truncate text-sm font-medium text-foreground">{rec.category_name}</h3>
                  </div>

                  <div className="mt-5">
                    <div className="text-xs text-muted-foreground">Suggested monthly budget</div>
                    <div className="mt-0.5 text-2xl font-medium tracking-tight text-foreground tabular-nums">
                      {formatCurrency(rec.recommended_amount, rec.currency)}
                    </div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                      Average {formatCurrency(rec.avg_spending, rec.currency)} + 10%
                    </div>
                  </div>

                  {months.length > 0 && (
                    <div className="mt-4">
                      {/* Last three months against the suggestion line */}
                      <div className="relative flex h-20 items-end gap-3 border-b border-border">
                        <span
                          className="absolute inset-x-0 border-t border-dashed border-primary"
                          style={{ bottom: `${(rec.recommended_amount / peak) * 100}%` }}
                          aria-hidden
                        />
                        {months.map((m) => (
                          <div key={m.month} className="flex h-full flex-1 items-end" title={`${m.month}: ${formatCurrency(m.amount, rec.currency)}`}>
                            <span
                              className={`w-full rounded-t-md ${m.amount > rec.recommended_amount ? 'bg-rose-400/70' : 'bg-muted-foreground/25'}`}
                              style={{ height: `${Math.max((m.amount / peak) * 100, 2)}%` }}
                            />
                          </div>
                        ))}
                      </div>
                      <div className="mt-1.5 flex gap-3 text-center text-[11px] text-muted-foreground">
                        {months.map((m) => (
                          <span key={m.month} className="flex-1">
                            {m.month}
                          </span>
                        ))}
                      </div>
                    </div>
                  )}

                  <Button className="mt-4 h-9 w-full gap-1.5 rounded-[10px]" disabled={applying !== null} onClick={() => handleApply(rec)}>
                    <Check className="h-4 w-4" />
                    {applying === rec.category_id ? 'Creating…' : 'Create this budget'}
                  </Button>
                </div>
              );
            })}
          </div>
        )}
      </div>
    </AppLayout>
  );
}
